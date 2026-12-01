<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Branch;
use App\Models\BranchSetting;
use App\Models\DoctorSchedule;
use App\Models\Room;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\WaitlistEntry;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentController extends ApiController
{
    private const TRANSITIONS = [
        'requested' => ['booked', 'confirmed', 'cancelled'],
        'booked' => ['confirmed', 'checked_in', 'cancelled', 'no_show'],
        'confirmed' => ['checked_in', 'cancelled', 'no_show'],
        'checked_in' => ['waiting', 'in_progress', 'cancelled', 'no_show'],
        'waiting' => ['in_progress', 'cancelled', 'no_show'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Appointment::query()->with(['patient:id,first_name,middle_name,last_name,medical_record_no,phone', 'doctor:id,name', 'service:id,name,default_duration_minutes', 'room:id,name']);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        } else {
            $query->whereIn('branch_id', $this->ctx()->branchIds() ?: ['00000000-0000-0000-0000-000000000000']);
        }

        if ($request->filled('date_from')) {
            $query->where('starts_at', '>=', CarbonImmutable::parse($request->string('date_from'))->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('starts_at', '<=', CarbonImmutable::parse($request->string('date_to'))->endOfDay());
        }
        if ($request->filled('date')) {
            $day = CarbonImmutable::parse($request->string('date'));
            $query->whereBetween('starts_at', [$day->startOfDay(), $day->endOfDay()]);
        }
        if ($request->filled('doctor_user_id')) {
            $query->where('doctor_user_id', $request->string('doctor_user_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }

        $query->orderBy('starts_at');

        if ($request->boolean('paginate')) {
            return $this->paginate($query->paginate($this->perPage($request, 50)));
        }

        return $this->ok($query->limit(500)->get());
    }

    public function show(Appointment $appointment): JsonResponse
    {
        $this->ctx()->assertBranch($appointment->branch_id);

        return $this->ok($appointment->load([
            'patient', 'doctor:id,name', 'service', 'room', 'statusHistory.changedBy:id,name',
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'doctor_user_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'room_id' => ['nullable', 'uuid'],
            'service_id' => ['nullable', 'uuid'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:480'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'in:booked,confirmed'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        $this->ctx()->assertBranch($data['branch_id']);

        $start = CarbonImmutable::parse($data['starts_at'])->utc();
        $duration = $data['duration_minutes']
            ?? ($data['service_id'] ? (int) Service::query()->whereKey($data['service_id'])->value('default_duration_minutes') : 30);
        $end = ! empty($data['ends_at']) ? CarbonImmutable::parse($data['ends_at'])->utc() : $start->addMinutes($duration);

        $this->assertDoctorInBranch($data['doctor_user_id'], $data['branch_id']);
        $this->assertRoomInBranch($data['room_id'] ?? null, $data['branch_id']);
        $this->assertWithinSchedule($data['doctor_user_id'], $data['branch_id'], $start, $end);

        $override = $this->resolveOverride($data['override_reason'] ?? null);
        $this->assertNoConflict($data['doctor_user_id'], $data['room_id'] ?? null, $start, $end, null, $override);

        $appointment = DB::transaction(function () use ($data, $start, $end, $override) {
            $appointment = Appointment::query()->create([
                'tenant_id' => $this->tenantId(),
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'doctor_user_id' => $data['doctor_user_id'],
                'room_id' => $data['room_id'] ?? null,
                'service_id' => $data['service_id'] ?? null,
                'appointment_number' => NumberSequence::next($this->tenantId(), 'APT', 'appointments', 'appointment_number'),
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => $data['status'] ?? 'booked',
                'source' => 'reception',
                'reason' => $data['reason'] ?? null,
                'is_override' => $override,
                'override_reason' => $override ? ($data['override_reason'] ?? null) : null,
                'created_by' => $this->ctx()->userId(),
            ]);

            $this->recordStatus($appointment, null, $appointment->status, null);

            return $appointment;
        });

        AuditLogger::log('appointment.created', $appointment, [
            'starts_at' => $appointment->starts_at->toIso8601String(),
            'override' => $override,
        ], $appointment->branch_id);

        return $this->created($appointment->load(['patient', 'doctor:id,name', 'service']));
    }

    public function update(Request $request, Appointment $appointment): JsonResponse
    {
        $this->ctx()->assertBranch($appointment->branch_id);

        abort_if(in_array($appointment->status, ['completed', 'cancelled'], true), 422, 'INVALID_STATE_TRANSITION');

        $data = $request->validate([
            'doctor_user_id' => ['sometimes', 'uuid'],
            'branch_id' => ['sometimes', 'uuid'],
            'room_id' => ['sometimes', 'nullable', 'uuid'],
            'service_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['sometimes', 'date'],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'ends_at' => ['sometimes', 'date'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'override_reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $branchId = $data['branch_id'] ?? $appointment->branch_id;
        $this->ctx()->assertBranch($branchId);

        $doctorId = $data['doctor_user_id'] ?? $appointment->doctor_user_id;
        $roomId = array_key_exists('room_id', $data) ? $data['room_id'] : $appointment->room_id;
        $start = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'])->utc() : CarbonImmutable::from($appointment->starts_at);
        $end = isset($data['ends_at'])
            ? CarbonImmutable::parse($data['ends_at'])->utc()
            : (isset($data['duration_minutes']) ? $start->addMinutes((int) $data['duration_minutes']) : CarbonImmutable::from($appointment->ends_at));

        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_at' => ['وقت النهاية يجب أن يكون بعد وقت البداية']]);
        }

        $this->assertDoctorInBranch($doctorId, $branchId);
        $this->assertRoomInBranch($roomId, $branchId);
        $this->assertWithinSchedule($doctorId, $branchId, $start, $end);

        $override = $this->resolveOverride($data['override_reason'] ?? null);
        $this->assertNoConflict($doctorId, $roomId, $start, $end, $appointment->id, $override);

        $appointment->update([
            'doctor_user_id' => $doctorId,
            'branch_id' => $branchId,
            'room_id' => $roomId,
            'service_id' => $data['service_id'] ?? $appointment->service_id,
            'starts_at' => $start,
            'ends_at' => $end,
            'reason' => $data['reason'] ?? $appointment->reason,
            'is_override' => $override || $appointment->is_override,
            'override_reason' => $override ? ($data['override_reason'] ?? null) : $appointment->override_reason,
        ]);

        AuditLogger::log('appointment.rescheduled', $appointment, [
            'starts_at' => $start->toIso8601String(),
            'doctor_user_id' => $doctorId,
        ], $branchId);

        return $this->ok($appointment->fresh()->load(['patient', 'doctor:id,name', 'service']));
    }

    public function confirm(Appointment $appointment): JsonResponse
    {
        return $this->transition($appointment, 'confirmed');
    }

    public function checkIn(Appointment $appointment): JsonResponse
    {
        return $this->transition($appointment, 'checked_in');
    }

    public function complete(Appointment $appointment): JsonResponse
    {
        return $this->transition($appointment, 'completed');
    }

    public function noShow(Appointment $appointment): JsonResponse
    {
        return $this->transition($appointment, 'no_show');
    }

    public function cancel(Request $request, Appointment $appointment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->transition($appointment, 'cancelled', $data['reason']);
    }

    public function start(Appointment $appointment): JsonResponse
    {
        $this->ctx()->assertBranch($appointment->branch_id);
        abort_if($appointment->status === 'completed', 422, 'INVALID_STATE_TRANSITION');

        $visit = DB::transaction(function () use ($appointment) {
            $visit = Visit::query()
                ->where('appointment_id', $appointment->id)
                ->where('status', '!=', 'cancelled')
                ->first();

            if (! $visit) {
                $visit = Visit::query()->create([
                    'tenant_id' => $this->tenantId(),
                    'branch_id' => $appointment->branch_id,
                    'patient_id' => $appointment->patient_id,
                    'appointment_id' => $appointment->id,
                    'doctor_user_id' => $appointment->doctor_user_id,
                    'room_id' => $appointment->room_id,
                    'visit_number' => NumberSequence::next($this->tenantId(), 'VIS', 'visits', 'visit_number'),
                    'status' => 'draft',
                    'started_at' => now(),
                    'created_by' => $this->ctx()->userId(),
                ]);
            }

            $this->transitionInternal($appointment, 'in_progress', null);

            return $visit;
        });

        AuditLogger::log('appointment.started', $appointment, ['visit_id' => $visit->id], $appointment->branch_id);

        return $this->ok($visit->load(['patient', 'doctor:id,name']));
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'doctor_user_id' => ['required', 'uuid'],
            'date' => ['required', 'date'],
            'service_id' => ['nullable', 'uuid'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);

        $duration = $data['service_id']
            ? (int) (Service::query()->whereKey($data['service_id'])->value('default_duration_minutes') ?? 30)
            : 30;

        $tenant = $this->ctx()->tenant;
        $day = CarbonImmutable::parse($data['date'], $tenant->timezone)->startOfDay();
        $weekday = (int) $day->dayOfWeek;

        $branchSetting = BranchSetting::query()->where('branch_id', $data['branch_id'])->first();
        $workingHours = $branchSetting?->working_hours ?? [];
        $holidays = (array) ($branchSetting?->holiday_settings['holidays'] ?? []);

        if (in_array($day->toDateString(), $holidays, true)) {
            return $this->ok(['date' => $day->toDateString(), 'slots' => [], 'reason' => 'HOLIDAY']);
        }

        $schedules = DoctorSchedule::query()
            ->where('doctor_user_id', $data['doctor_user_id'])
            ->where('branch_id', $data['branch_id'])
            ->where('weekday', $weekday)
            ->get();

        $windows = [];
        if ($schedules->isNotEmpty()) {
            foreach ($schedules as $schedule) {
                $windows[] = [(string) $schedule->start_time, (string) $schedule->end_time];
            }
        } elseif (! empty($workingHours[(string) $weekday])) {
            $windows[] = $workingHours[(string) $weekday];
        }

        if ($windows === []) {
            return $this->ok(['date' => $day->toDateString(), 'slots' => [], 'reason' => 'CLOSED']);
        }

        $dayStart = $day->setTimezone('UTC');
        $dayEnd = $day->endOfDay()->setTimezone('UTC');
        $booked = Appointment::query()
            ->where('doctor_user_id', $data['doctor_user_id'])
            ->where('status', 'not in', ['cancelled', 'no_show'])
            ->where('starts_at', '<', $dayEnd)
            ->where('ends_at', '>', $dayStart)
            ->get(['starts_at', 'ends_at']);

        $slots = [];
        foreach ($windows as [$from, $to]) {
            $cursor = $day->setTime((int) substr($from, 0, 2), (int) substr($from, 3, 2))->setTimezone('UTC');
            $windowEnd = $day->setTime((int) substr($to, 0, 2), (int) substr($to, 3, 2))->setTimezone('UTC');

            while ($cursor->addMinutes($duration) <= $windowEnd) {
                $slotEnd = $cursor->addMinutes($duration);
                $isFree = $booked->every(fn ($appointment) => $slotEnd <= CarbonImmutable::from($appointment->starts_at) || $cursor >= CarbonImmutable::from($appointment->ends_at));
                $slots[] = [
                    'start' => $cursor->toIso8601String(),
                    'end' => $slotEnd->toIso8601String(),
                    'available' => $isFree && $cursor->isFuture(),
                ];
                $cursor = $slotEnd;
            }
        }

        return $this->ok(['date' => $day->toDateString(), 'duration_minutes' => $duration, 'slots' => $slots]);
    }

    public function waitlist(Request $request): JsonResponse
    {
        $query = WaitlistEntry::query()->with(['patient:id,first_name,middle_name,last_name,phone', 'preferredDoctor:id,name']);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }

        return $this->ok($query->orderBy('created_at')->get());
    }

    public function storeWaitlist(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'branch_id' => ['required', 'uuid'],
            'preferred_doctor_id' => ['nullable', 'uuid'],
            'preferred_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);
        $this->ctx()->assertBranch($data['branch_id']);

        $entry = WaitlistEntry::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'status' => 'waiting',
        ]);

        AuditLogger::log('appointment.waitlist_added', $entry, [], $entry->branch_id);

        return $this->created($entry->load('patient:id,first_name,middle_name,last_name,phone'));
    }

    public function updateWaitlist(Request $request, WaitlistEntry $waitlistEntry): JsonResponse
    {
        $this->ctx()->assertBranch($waitlistEntry->branch_id);

        $data = $request->validate(['status' => ['required', 'in:waiting,contacted,scheduled,cancelled']]);
        $waitlistEntry->update($data);

        return $this->ok($waitlistEntry->fresh());
    }

    private function transition(Appointment $appointment, string $to, ?string $reason = null): JsonResponse
    {
        $this->ctx()->assertBranch($appointment->branch_id);
        $this->transitionInternal($appointment, $to, $reason);

        return $this->ok($appointment->fresh()->load(['patient', 'doctor:id,name']));
    }

    private function transitionInternal(Appointment $appointment, string $to, ?string $reason): void
    {
        $from = $appointment->status;
        $allowed = self::TRANSITIONS[$from] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw ValidationException::withMessages(['status' => ["لا يمكن الانتقال من {$from} إلى {$to}"]]);
        }

        DB::transaction(function () use ($appointment, $from, $to, $reason) {
            $appointment->update([
                'status' => $to,
                'cancel_reason' => $to === 'cancelled' ? $reason : $appointment->cancel_reason,
            ]);
            $this->recordStatus($appointment, $from, $to, $reason);
        });

        AuditLogger::log("appointment.{$to}", $appointment, ['from' => $from, 'reason' => $reason], $appointment->branch_id);
    }

    private function recordStatus(Appointment $appointment, ?string $from, string $to, ?string $reason): void
    {
        AppointmentStatusHistory::query()->create([
            'tenant_id' => $appointment->tenant_id,
            'appointment_id' => $appointment->id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'changed_by' => $this->ctx()->userId(),
            'changed_at' => now(),
        ]);
    }

    private function assertDoctorInBranch(string $doctorId, string $branchId): void
    {
        $isStaff = DB::table('memberships')
            ->join('membership_branches', 'membership_branches.membership_id', '=', 'memberships.id')
            ->where('memberships.tenant_id', $this->tenantId())
            ->where('memberships.user_id', $doctorId)
            ->where('memberships.status', 'active')
            ->where('membership_branches.branch_id', $branchId)
            ->exists();

        $hasSchedule = DoctorSchedule::query()
            ->where('doctor_user_id', $doctorId)
            ->where('branch_id', $branchId)
            ->exists();

        abort_unless($isStaff || $hasSchedule, 422, 'DOCTOR_NOT_IN_BRANCH');
    }

    private function assertRoomInBranch(?string $roomId, string $branchId): void
    {
        if ($roomId === null) {
            return;
        }

        $room = Room::query()->findOrFail($roomId);
        abort_unless($room->branch_id === $branchId && $room->status === 'active', 422, 'ROOM_NOT_IN_BRANCH');
    }

    private function assertWithinSchedule(string $doctorId, string $branchId, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $tenant = $this->ctx()->tenant;
        $localStart = $start->setTimezone($tenant->timezone);
        $localEnd = $end->setTimezone($tenant->timezone);

        abort_unless($localStart->toDateString() === $localEnd->toDateString(), 422, 'APPOINTMENT_SPANS_DAYS');

        $setting = BranchSetting::query()->where('branch_id', $branchId)->first();
        $holidays = (array) ($setting?->holiday_settings['holidays'] ?? []);
        abort_if(in_array($localStart->toDateString(), $holidays, true), 422, 'BRANCH_HOLIDAY');

        $weekday = (int) $localStart->dayOfWeek;
        $schedules = DoctorSchedule::query()
            ->where('doctor_user_id', $doctorId)
            ->where('branch_id', $branchId)
            ->where('weekday', $weekday)
            ->get();

        if ($schedules->isNotEmpty()) {
            $fits = $schedules->contains(function (DoctorSchedule $schedule) use ($localStart, $localEnd) {
                $from = $localStart->setTimeFromTimeString((string) $schedule->start_time);
                $to = $localStart->setTimeFromTimeString((string) $schedule->end_time);

                return $localStart >= $from && $localEnd <= $to;
            });
            abort_unless($fits, 422, 'OUTSIDE_DOCTOR_SCHEDULE');

            return;
        }

        $workingHours = $setting?->working_hours ?? [];
        $window = $workingHours[(string) $weekday] ?? null;
        abort_if($window === null, 422, 'BRANCH_CLOSED');

        $from = $localStart->setTimeFromTimeString($window[0]);
        $to = $localStart->setTimeFromTimeString($window[1]);
        abort_unless($localStart >= $from && $localEnd <= $to, 422, 'OUTSIDE_WORKING_HOURS');
    }

    private function resolveOverride(?string $reason): bool
    {
        if (! $reason) {
            return false;
        }

        abort_unless($this->ctx()->hasPermission('appointments.update'), 403, 'PERMISSION_DENIED');

        return true;
    }

    private function assertNoConflict(string $doctorId, ?string $roomId, CarbonImmutable $start, CarbonImmutable $end, ?string $excludeId, bool $override): void
    {
        if ($override) {
            return;
        }

        $doctorConflict = Appointment::query()
            ->where('doctor_user_id', $doctorId)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->where('is_override', false)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();

        abort_if($doctorConflict, 409, 'APPOINTMENT_CONFLICT');

        if ($roomId) {
            $roomConflict = Appointment::query()
                ->where('room_id', $roomId)
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->where('is_override', false)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            abort_if($roomConflict, 409, 'APPOINTMENT_CONFLICT');
        }
    }
}
