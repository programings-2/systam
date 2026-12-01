<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\FileObject;
use App\Models\Invoice;
use App\Models\PatientFile;
use App\Models\PatientPortalAccount;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use App\Support\Portal\PortalContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PortalController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();

        if (! $user || ! Hash::check($data['password'], $user->password) || $user->status !== 'active') {
            abort(401, 'INVALID_CREDENTIALS');
        }

        $account = PatientPortalAccount::query()->where('user_id', $user->id)->where('status', 'active')->first();
        abort_if($account === null, 403, 'PORTAL_ACCESS_DENIED');

        $tenant = Tenant::query()->find($account->tenant_id);
        abort_if($tenant === null || $tenant->status !== 'active', 403, 'TENANT_SUSPENDED');
        abort_unless($this->entitlements->allows($tenant->id, 'patient_portal'), 403, 'FEATURE_NOT_IN_PLAN');

        $patient = TenantScope::withBypass(fn () => \App\Models\Patient::query()->where('tenant_id', $tenant->id)->find($account->patient_id));
        abort_if($patient === null, 404);

        $token = $user->createToken('portal', ['portal'], now()->addDays(7));

        AuditLogger::log('portal.login', $patient, [], $patient->primary_branch_id, $tenant->id, $user->id);

        return $this->ok([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'patient' => $patient->only(['id', 'first_name', 'middle_name', 'last_name', 'medical_record_no']),
            'tenant' => $tenant->only(['id', 'name', 'slug', 'currency', 'timezone']),
        ]);
    }

    public function me(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $upcoming = Appointment::query()
            ->where('patient_id', $context->patient->id)
            ->where('starts_at', '>=', now())
            ->whereNotIn('status', ['cancelled', 'no_show', 'completed'])
            ->with(['doctor:id,name', 'service:id,name'])
            ->orderBy('starts_at')
            ->limit(5)
            ->get();

        return $this->ok([
            'patient' => $context->patient->only(['id', 'first_name', 'middle_name', 'last_name', 'medical_record_no', 'phone', 'email']),
            'tenant' => $context->tenant->only(['id', 'name', 'phone', 'currency', 'timezone']),
            'upcoming_appointments' => $upcoming,
            'features' => [
                'patient_portal' => true,
            ],
        ]);
    }

    public function appointments(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $appointments = Appointment::query()
            ->where('patient_id', $context->patient->id)
            ->with(['doctor:id,name', 'service:id,name', 'branch:id,name'])
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get()
            ->map(fn (Appointment $appointment) => $appointment->only([
                'id', 'appointment_number', 'starts_at', 'ends_at', 'status', 'reason',
            ]) + [
                'doctor' => $appointment->doctor?->only(['id', 'name']),
                'service' => $appointment->service?->only(['id', 'name']),
                'branch' => $appointment->branch?->only(['id', 'name']),
            ]);

        return $this->ok($appointments);
    }

    public function requestAppointment(Request $request): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $data = $request->validate([
            'doctor_user_id' => ['required', 'uuid'],
            'service_id' => ['nullable', 'uuid'],
            'starts_at' => ['required', 'date', 'after:now'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $branchId = $context->patient->primary_branch_id;
        abort_if($branchId === null, 422, 'VALIDATION_ERROR');

        $isDoctor = DB::table('memberships')
            ->join('membership_roles', 'membership_roles.membership_id', '=', 'memberships.id')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('memberships.tenant_id', $context->tenant->id)
            ->where('memberships.user_id', $data['doctor_user_id'])
            ->where('memberships.status', 'active')
            ->where('roles.slug', 'dentist')
            ->exists();

        abort_unless($isDoctor, 422, 'VALIDATION_ERROR');

        $duration = ! empty($data['service_id'])
            ? (int) (Service::withoutGlobalScopes()->where('tenant_id', $context->tenant->id)->whereKey($data['service_id'])->value('default_duration_minutes') ?? 30)
            : 30;

        $start = \Carbon\CarbonImmutable::parse($data['starts_at'])->utc();
        $end = $start->addMinutes($duration);

        $conflict = Appointment::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('doctor_user_id', $data['doctor_user_id'])
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->where('is_override', false)
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['starts_at' => ['الوقت المختار لم يعد متاحاً، اختر وقتاً آخر']]);
        }

        $appointment = Appointment::withoutGlobalScopes()->create([
            'tenant_id' => $context->tenant->id,
            'branch_id' => $branchId,
            'patient_id' => $context->patient->id,
            'doctor_user_id' => $data['doctor_user_id'],
            'service_id' => $data['service_id'] ?? null,
            'appointment_number' => NumberSequence::next($context->tenant->id, 'APT', 'appointments', 'appointment_number'),
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => 'requested',
            'source' => 'portal',
            'reason' => $data['reason'] ?? null,
        ]);

        $owners = DB::table('memberships')
            ->where('tenant_id', $context->tenant->id)
            ->where('is_owner', true)
            ->where('status', 'active')
            ->pluck('user_id');

        foreach ($owners as $ownerId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $context->tenant->id,
                'user_id' => $ownerId,
                'channel' => 'in_app',
                'template_key' => 'portal.appointment_requested',
                'payload' => json_encode([
                    'appointment_id' => $appointment->id,
                    'patient_name' => trim($context->patient->first_name.' '.$context->patient->last_name),
                    'starts_at' => $start->toIso8601String(),
                ], JSON_UNESCAPED_UNICODE),
                'status' => 'sent',
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        AuditLogger::log('portal.appointment_requested', $appointment, [], $branchId, $context->tenant->id, $context->user->id);

        return $this->created($appointment);
    }

    public function treatmentPlans(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $plans = TreatmentPlan::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('patient_id', $context->patient->id)
            ->whereIn('status', ['proposed', 'approved', 'partially_approved', 'in_progress', 'completed'])
            ->with(['items.service'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (TreatmentPlan $plan) => [
                'id' => $plan->id,
                'plan_number' => $plan->plan_number,
                'title' => $plan->title,
                'status' => $plan->status,
                'total' => $plan->total,
                'approved_at' => $plan->approved_at,
                'items' => $plan->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'service' => $item->service?->name,
                    'tooth_code' => $item->tooth_code,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                    'status' => $item->status,
                ]),
            ]);

        return $this->ok($plans);
    }

    public function decidePlan(Request $request, string $treatmentPlan): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'approved_by_name' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $plan = TreatmentPlan::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('patient_id', $context->patient->id)
            ->findOrFail($treatmentPlan);

        abort_unless(in_array($plan->status, ['approved', 'partially_approved', 'proposed', 'draft'], true), 422, 'PLAN_LOCKED');

        DB::transaction(function () use ($plan, $data, $context) {
            $plan->approvals()->create([
                'tenant_id' => $context->tenant->id,
                'decision' => $data['decision'],
                'approved_by_name' => $data['approved_by_name'],
                'approved_at' => now(),
                'method' => 'portal',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($plan->items as $item) {
                $item->update(['status' => $data['decision'] === 'approved' ? 'approved' : 'rejected']);
            }

            $plan->update([
                'status' => $data['decision'] === 'approved' ? 'approved' : 'rejected',
                'approved_at' => $data['decision'] === 'approved' ? now() : null,
            ]);
        });

        AuditLogger::log('portal.plan_decision', $plan, ['decision' => $data['decision']], null, $context->tenant->id, $context->user->id);

        return $this->ok($plan->fresh(['items']));
    }

    public function invoices(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $invoices = Invoice::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('patient_id', $context->patient->id)
            ->whereNotIn('status', ['draft', 'void'])
            ->with(['items', 'payments.receipt'])
            ->orderByDesc('created_at')
            ->get();

        return $this->ok($invoices);
    }

    public function documents(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $files = PatientFile::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('patient_id', $context->patient->id)
            ->where('visible_to_patient', true)
            ->with('fileObject')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PatientFile $file) => [
                'id' => $file->id,
                'category' => $file->category,
                'description' => $file->description,
                'created_at' => $file->created_at,
                'file' => [
                    'id' => $file->fileObject?->id,
                    'name' => $file->fileObject?->original_name,
                    'mime_type' => $file->fileObject?->mime_type,
                    'size_bytes' => $file->fileObject?->size_bytes,
                ],
            ]);

        return $this->ok($files);
    }

    public function download(FileObject $fileObject)
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $patientFile = PatientFile::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('patient_id', $context->patient->id)
            ->where('file_object_id', $fileObject->id)
            ->where('visible_to_patient', true)
            ->firstOrFail();

        $disk = Storage::disk($fileObject->storage_disk);
        abort_unless($disk->exists($fileObject->storage_key), 404);

        AuditLogger::log('portal.document_downloaded', $patientFile, ['file_id' => $fileObject->id], null, $context->tenant->id, $context->user->id);

        return $disk->download($fileObject->storage_key, $fileObject->original_name, [
            'Content-Type' => $fileObject->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }


    public function doctors(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $doctors = DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->join('membership_roles', 'membership_roles.membership_id', '=', 'memberships.id')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('memberships.tenant_id', $context->tenant->id)
            ->where('memberships.status', 'active')
            ->where('roles.slug', 'dentist')
            ->select('users.id', 'users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get();

        return $this->ok($doctors);
    }

    public function services(): JsonResponse
    {
        $context = $this->context();
        $this->assertPortalEnabled($context);

        $services = Service::query()
            ->where('tenant_id', $context->tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'default_duration_minutes', 'default_price']);

        return $this->ok($services);
    }

    private function context(): PortalContext
    {
        $context = PortalContext::current();
        abort_if($context === null, 403, 'PORTAL_ACCESS_DENIED');

        return $context;
    }

    private function assertPortalEnabled(PortalContext $context): void
    {
        abort_unless($this->entitlements->allows($context->tenant->id, 'patient_portal'), 403, 'FEATURE_NOT_IN_PLAN');
    }
}
