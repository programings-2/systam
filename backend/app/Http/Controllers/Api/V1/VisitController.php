<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Visit;
use App\Models\VisitAmendment;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisitController extends ApiController
{
    public function byPatient(Request $request, Patient $patient): JsonResponse
    {
        $visits = $patient->visits()
            ->with(['doctor:id,name', 'branch:id,name', 'room:id,name'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Visit $visit) => [
                ...$visit->only(['id', 'visit_number', 'status', 'started_at', 'ended_at', 'signed_at', 'created_at']),
                'doctor' => $visit->doctor?->only(['id', 'name']),
                'branch' => $visit->branch?->only(['id', 'name']),
                'room' => $visit->room?->only(['id', 'name']),
                'has_amendments' => $visit->amendments()->exists(),
            ]);

        return $this->ok($visits);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'branch_id' => ['required', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
            'doctor_user_id' => ['required', 'uuid'],
            'assistant_user_id' => ['nullable', 'uuid'],
            'room_id' => ['nullable', 'uuid'],
            'chief_complaint' => ['nullable', 'string', 'max:2000'],
            'clinical_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        $this->ctx()->assertBranch($data['branch_id']);

        if (! empty($data['appointment_id'])) {
            $appointment = Appointment::query()->findOrFail($data['appointment_id']);
            abort_unless($appointment->patient_id === $data['patient_id'], 422, 'VALIDATION_ERROR');
        }

        $visit = DB::transaction(function () use ($data) {
            $visit = Visit::query()->create([
                ...$data,
                'tenant_id' => $this->tenantId(),
                'visit_number' => NumberSequence::next($this->tenantId(), 'VIS', 'visits', 'visit_number'),
                'status' => 'draft',
                'started_at' => now(),
                'created_by' => $this->ctx()->userId(),
            ]);

            if (! empty($data['appointment_id'])) {
                Appointment::query()->whereKey($data['appointment_id'])->update(['status' => 'in_progress']);
            }

            return $visit;
        });

        AuditLogger::log('visit.created', $visit, ['patient_id' => $visit->patient_id], $visit->branch_id);

        return $this->created($visit->load(['patient', 'doctor:id,name', 'branch:id,name']));
    }

    public function show(Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        $canSeeSensitive = $this->ctx()->hasPermission('clinical_records.view');

        return $this->ok([
            ...$visit->load([
                'patient', 'doctor:id,name', 'assistant:id,name', 'branch:id,name', 'room:id,name',
                'visitDiagnoses.diagnosis', 'amendments.amendedBy:id,name',
                'prescriptions.items', 'treatmentPlans.items',
                'odontogramEvents.condition',
            ])->toArray(),
            'can_view_sensitive' => $canSeeSensitive,
        ]);
    }

    public function update(Request $request, Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_if($visit->status !== 'draft', 422, 'VISIT_SIGNED');

        $data = $request->validate([
            'chief_complaint' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'clinical_notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'assistant_user_id' => ['sometimes', 'nullable', 'uuid'],
            'room_id' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['sometimes', 'in:draft'],
        ]);

        $visit->update($data);

        return $this->ok($visit->fresh());
    }

    public function sign(Request $request, Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_unless($visit->status === 'draft', 422, 'VISIT_ALREADY_SIGNED');

        $visit->update([
            'status' => 'signed',
            'signed_at' => now(),
            'signed_by' => $this->ctx()->userId(),
        ]);

        if ($visit->appointment_id) {
            Appointment::query()->whereKey($visit->appointment_id)->where('status', 'in_progress')->update(['status' => 'completed']);
        }

        AuditLogger::log('visit.signed', $visit, ['visit_number' => $visit->visit_number], $visit->branch_id);

        return $this->ok($visit->fresh()->load(['patient', 'doctor:id,name']));
    }

    public function close(Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_if($visit->status === 'draft', 422, 'VISIT_NOT_SIGNED');
        abort_if($visit->status === 'closed', 422, 'VISIT_ALREADY_CLOSED');

        $visit->update(['status' => 'closed', 'ended_at' => $visit->ended_at ?? now()]);
        AuditLogger::log('visit.closed', $visit, [], $visit->branch_id);

        return $this->ok($visit->fresh());
    }

    public function amendments(Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);

        return $this->ok($visit->amendments()->with('amendedBy:id,name')->orderByDesc('amended_at')->get());
    }

    public function amend(Request $request, Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_if($visit->status === 'draft', 422, 'VISIT_NOT_SIGNED');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'amended_content' => ['required', 'array'],
            'amended_content.chief_complaint' => ['nullable', 'string', 'max:2000'],
            'amended_content.clinical_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $original = [
            'chief_complaint' => $visit->chief_complaint,
            'clinical_notes' => $visit->clinical_notes,
            'signed_at' => $visit->signed_at?->toIso8601String(),
            'signed_by' => $visit->signed_by,
        ];

        $amendment = VisitAmendment::query()->create([
            'tenant_id' => $visit->tenant_id,
            'visit_id' => $visit->id,
            'original_content' => $original,
            'amended_content' => $data['amended_content'],
            'reason' => $data['reason'],
            'amended_by' => $this->ctx()->userId(),
            'amended_at' => now(),
        ]);

        AuditLogger::log('visit.amended', $visit, ['amendment_id' => $amendment->id, 'reason' => $data['reason']], $visit->branch_id);

        return $this->created($amendment->load('amendedBy:id,name'));
    }
}
