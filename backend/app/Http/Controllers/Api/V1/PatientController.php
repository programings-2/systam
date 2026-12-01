<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientContact;
use App\Models\PatientMedicalHistory;
use App\Models\PatientMedication;
use App\Models\Consent;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    private function assertPatientBranch(Patient $patient): void
    {
        $this->ctx()->assertBranch($patient->primary_branch_id);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Patient::query();

        if ($request->filled('search')) {
            $search = '%'.mb_strtolower($request->string('search')).'%';
            $query->where(function ($q) use ($search) {
                $q->whereRaw("lower(first_name || ' ' || coalesce(middle_name, '') || ' ' || last_name) like ?", [$search])
                    ->orWhereRaw('lower(phone) like ?', [$search])
                    ->orWhereRaw('lower(medical_record_no) like ?', [$search])
                    ->orWhereRaw('lower(email) like ?', [$search]);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        } else {
            $query->where('status', '!=', 'archived');
        }

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('primary_branch_id', $branchId);
        }

        $query->orderBy('first_name')->orderBy('last_name');

        $paginator = $query->paginate($this->perPage($request));

        return $this->paginate($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'sex' => ['required', 'in:male,female,unknown'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'primary_branch_id' => ['nullable', 'uuid'],
            'emergency_contact' => ['nullable', 'array'],
            'emergency_contact.name' => ['nullable', 'string', 'max:120'],
            'emergency_contact.phone' => ['nullable', 'string', 'max:32'],
            'emergency_contact.relationship' => ['nullable', 'string', 'max:60'],
            'medical_record_no' => ['nullable', 'string', 'max:32'],
        ]);

        $tenantId = $this->tenantId();
        $this->entitlements->assertWithinLimit($tenantId, 'patients');

        $branchId = $data['primary_branch_id'] ?? $this->ctx()->activeBranchId;
        if ($branchId) {
            $this->ctx()->assertBranch($branchId);
        }

        $patient = DB::transaction(function () use ($data, $tenantId, $branchId) {
            return Patient::query()->create([
                ...$data,
                'tenant_id' => $tenantId,
                'primary_branch_id' => $branchId,
                'medical_record_no' => $data['medical_record_no'] ?? NumberSequence::patientRecord($tenantId),
                'status' => 'active',
                'created_by' => $this->ctx()->userId(),
            ]);
        });

        AuditLogger::log('patient.created', $patient, ['medical_record_no' => $patient->medical_record_no], $patient->primary_branch_id);

        return $this->created($patient);
    }

    public function show(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $canSeeSensitive = $this->ctx()->hasPermission('patients.sensitive.view');

        $visits = $patient->visits()->with(['doctor:id,name'])->orderByDesc('created_at')->limit(20)->get()
            ->map(fn ($visit) => [
                'id' => $visit->id,
                'visit_number' => $visit->visit_number,
                'status' => $visit->status,
                'doctor' => $visit->doctor?->only(['id', 'name']),
                'started_at' => $visit->started_at,
                'signed_at' => $visit->signed_at,
                'chief_complaint' => $canSeeSensitive ? $visit->chief_complaint : null,
                'clinical_notes' => $canSeeSensitive ? $visit->clinical_notes : null,
            ]);

        return $this->ok([
            'patient' => $patient,
            'contacts' => $patient->contacts()->get(),
            'medical_history' => $canSeeSensitive ? $patient->medicalHistories()->orderByDesc('recorded_at')->get() : [],
            'allergies' => $canSeeSensitive ? $patient->allergies()->get() : [],
            'medications' => $canSeeSensitive ? $patient->medications()->get() : [],
            'consents' => $patient->consents()->orderByDesc('signed_at')->get(),
            'visits' => $visits,
            'appointments' => $patient->appointments()->with(['doctor:id,name', 'service:id,name'])->orderByDesc('starts_at')->limit(20)->get(),
            'treatment_plans' => $patient->treatmentPlans()->with('items')->orderByDesc('created_at')->limit(20)->get(),
            'prescriptions' => $patient->prescriptions()->with('items')->orderByDesc('issued_at')->limit(20)->get(),
            'invoices' => $patient->invoices()->orderByDesc('created_at')->limit(20)->get(),
            'files' => $patient->files()->with('fileObject')->orderByDesc('created_at')->get(),
            'can_view_sensitive' => $canSeeSensitive,
        ]);
    }

    public function update(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:80'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'last_name' => ['sometimes', 'string', 'max:80'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'sex' => ['sometimes', 'in:male,female,unknown'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'primary_branch_id' => ['sometimes', 'nullable', 'uuid'],
            'emergency_contact' => ['sometimes', 'nullable', 'array'],
        ]);

        if (isset($data['primary_branch_id'])) {
            $this->ctx()->assertBranch($data['primary_branch_id']);
        }

        $patient->update($data);
        AuditLogger::log('patient.updated', $patient, ['keys' => array_keys($data)], $patient->primary_branch_id);

        return $this->ok($patient->fresh());
    }

    public function archive(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        abort_if($patient->status === 'archived', 422, 'ALREADY_ARCHIVED');

        $patient->update(['status' => 'archived', 'archived_at' => now()]);
        AuditLogger::log('patient.archived', $patient, ['medical_record_no' => $patient->medical_record_no], $patient->primary_branch_id);

        return $this->ok(['message' => 'تم أرشفة المريض']);
    }

    public function merge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'primary_patient_id' => ['required', 'uuid'],
            'duplicate_patient_id' => ['required', 'uuid', 'different:primary_patient_id'],
        ]);

        $primary = Patient::query()->findOrFail($data['primary_patient_id']);
        $duplicate = Patient::query()->findOrFail($data['duplicate_patient_id']);
        $this->assertPatientBranch($primary);
        $this->assertPatientBranch($duplicate);

        abort_if($duplicate->status === 'archived', 422, 'ALREADY_ARCHIVED');

        DB::transaction(function () use ($primary, $duplicate) {
            $tables = [
                'patient_contacts', 'patient_medical_histories', 'patient_allergies', 'patient_medications',
                'consents', 'visits', 'appointments', 'treatment_plans', 'prescriptions', 'invoices',
                'payments', 'lab_cases', 'odontogram_events', 'odontogram_snapshots', 'patient_files', 'waitlist_entries',
            ];

            foreach ($tables as $table) {
                DB::table($table)
                    ->where('tenant_id', $primary->tenant_id)
                    ->where('patient_id', $duplicate->id)
                    ->update(['patient_id' => $primary->id]);
            }

            $primaryPortal = DB::table('patient_portal_accounts')->where('patient_id', $primary->id)->exists();
            $duplicatePortal = DB::table('patient_portal_accounts')->where('patient_id', $duplicate->id)->first();
            if ($duplicatePortal) {
                if ($primaryPortal) {
                    DB::table('patient_portal_accounts')->where('id', $duplicatePortal->id)->update(['status' => 'inactive', 'updated_at' => now()]);
                } else {
                    DB::table('patient_portal_accounts')->where('id', $duplicatePortal->id)->update(['patient_id' => $primary->id, 'updated_at' => now()]);
                }
            }

            $duplicate->update(['status' => 'archived', 'archived_at' => now()]);
        });

        AuditLogger::log('patient.merged', $primary, [
            'duplicate_patient_id' => $duplicate->id,
            'duplicate_record_no' => $duplicate->medical_record_no,
        ], $primary->primary_branch_id);

        return $this->ok(['message' => 'تم دمج المريض المكرر']);
    }

    public function statement(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $invoices = $patient->invoices()->with(['items', 'payments.refunds'])->orderByDesc('created_at')->get();

        $invoiced = $invoices->whereNotIn('status', ['void', 'draft'])->sum(fn ($invoice) => (float) $invoice->total);
        $paid = $invoices->flatMap->payments->sum(fn ($payment) => (float) $payment->amount - (float) $payment->refunds->sum('amount'));

        return $this->ok([
            'patient' => $patient->only(['id', 'medical_record_no', 'first_name', 'middle_name', 'last_name']),
            'summary' => [
                'invoiced' => round($invoiced, 2),
                'paid' => round($paid, 2),
                'balance' => round($invoiced - $paid, 2),
                'currency' => $this->ctx()->tenant->currency,
            ],
            'invoices' => $invoices,
        ]);
    }

    public function export(Patient $patient)
    {
        $this->assertPatientBranch($patient);

        $patients = Patient::query()->whereKey($patient->id)->get();
        AuditLogger::log('patient.exported', $patient, ['medical_record_no' => $patient->medical_record_no]);

        return response()->streamDownload(function () use ($patients) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['medical_record_no', 'first_name', 'middle_name', 'last_name', 'date_of_birth', 'sex', 'phone', 'email', 'status']);
            foreach ($patients as $patient) {
                fputcsv($handle, [
                    $patient->medical_record_no, $patient->first_name, $patient->middle_name, $patient->last_name,
                    $patient->date_of_birth?->toDateString(), $patient->sex, $patient->phone, $patient->email, $patient->status,
                ]);
            }
            fclose($handle);
        }, 'patient-'.$patient->medical_record_no.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function medicalHistory(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        return $this->ok($patient->medicalHistories()->orderByDesc('recorded_at')->get());
    }

    public function storeMedicalHistory(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'condition_name' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:active,resolved'],
        ]);

        $entry = $patient->medicalHistories()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'recorded_by' => $this->ctx()->userId(),
            'recorded_at' => now(),
        ]);

        AuditLogger::log('patient.medical_history_added', $patient, ['condition' => $data['condition_name']]);

        return $this->created($entry);
    }

    public function allergies(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        return $this->ok($patient->allergies()->get());
    }

    public function storeAllergy(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'substance' => ['required', 'string', 'max:120'],
            'reaction' => ['nullable', 'string', 'max:255'],
            'severity' => ['sometimes', 'in:low,medium,high,unknown'],
            'status' => ['sometimes', 'in:active,resolved'],
        ]);

        $allergy = $patient->allergies()->create([...$data, 'tenant_id' => $this->tenantId()]);
        AuditLogger::log('patient.allergy_added', $patient, ['substance' => $data['substance']]);

        return $this->created($allergy);
    }

    public function updateAllergy(Request $request, Patient $patient, PatientAllergy $allergy): JsonResponse
    {
        $this->assertPatientBranch($patient);
        abort_unless($allergy->patient_id === $patient->id, 404);

        $data = $request->validate([
            'reaction' => ['sometimes', 'nullable', 'string', 'max:255'],
            'severity' => ['sometimes', 'in:low,medium,high,unknown'],
            'status' => ['sometimes', 'in:active,resolved'],
        ]);

        $allergy->update($data);

        return $this->ok($allergy->fresh());
    }

    public function medications(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        return $this->ok($patient->medications()->get());
    }

    public function storeMedication(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'medication_name' => ['required', 'string', 'max:160'],
            'dose' => ['nullable', 'string', 'max:80'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['sometimes', 'in:active,stopped'],
        ]);

        $medication = $patient->medications()->create([...$data, 'tenant_id' => $this->tenantId()]);

        return $this->created($medication);
    }

    public function contacts(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        return $this->ok($patient->contacts()->get());
    }

    public function storeContact(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'relationship' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_emergency' => ['sometimes', 'boolean'],
        ]);

        $contact = $patient->contacts()->create([...$data, 'tenant_id' => $this->tenantId()]);

        return $this->created($contact);
    }

    public function consents(Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        return $this->ok($patient->consents()->orderByDesc('signed_at')->get());
    }

    public function storeConsent(Request $request, Patient $patient): JsonResponse
    {
        $this->assertPatientBranch($patient);
        $data = $request->validate([
            'consent_type' => ['required', 'string', 'max:64'],
            'version' => ['required', 'string', 'max:16'],
            'signed_by_name' => ['required', 'string', 'max:160'],
            'signed_at' => ['nullable', 'date'],
            'evidence_file_id' => ['nullable', 'uuid'],
        ]);

        $consent = $patient->consents()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'status' => 'signed',
            'signed_at' => $data['signed_at'] ?? now(),
        ]);

        AuditLogger::log('patient.consent_signed', $patient, ['consent_type' => $data['consent_type']]);

        return $this->created($consent);
    }
}
