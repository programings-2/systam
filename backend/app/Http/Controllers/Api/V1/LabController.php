<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\DentalLab;
use App\Models\LabCase;
use App\Models\Visit;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LabController extends ApiController
{
    public function labs(): JsonResponse
    {
        return $this->ok(DentalLab::query()->orderBy('name')->get());
    }

    public function storeLab(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $lab = DentalLab::query()->create([...$data, 'tenant_id' => $this->tenantId(), 'status' => 'active']);
        AuditLogger::log('lab.created', $lab, ['name' => $lab->name]);

        return $this->created($lab);
    }

    public function index(Request $request): JsonResponse
    {
        $query = LabCase::query()->with([
            'patient:id,first_name,middle_name,last_name,medical_record_no',
            'lab:id,name',
            'branch:id,name',
            'visit:id,visit_number',
        ]);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'branch_id' => ['required', 'uuid'],
            'visit_id' => ['nullable', 'uuid'],
            'lab_id' => ['nullable', 'uuid'],
            'case_type' => ['required', 'string', 'max:120'],
            'teeth' => ['nullable', 'string', 'max:64'],
            'shade' => ['nullable', 'string', 'max:32'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'expected_at' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        $this->ctx()->assertBranch($data['branch_id']);

        if (! empty($data['visit_id'])) {
            $visit = Visit::query()->findOrFail($data['visit_id']);
            abort_unless($visit->patient_id === $data['patient_id'], 422, 'VALIDATION_ERROR');
        }

        $case = LabCase::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'case_number' => NumberSequence::next($this->tenantId(), 'LAB', 'lab_cases', 'case_number'),
            'status' => 'new',
        ]);

        AuditLogger::log('lab_case.created', $case, ['case_number' => $case->case_number], $case->branch_id);

        return $this->created($case->load(['patient', 'lab']));
    }

    public function show(LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);

        return $this->ok($labCase->load(['patient', 'lab', 'visit', 'branch:id,name']));
    }

    public function update(Request $request, LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);
        abort_if(in_array($labCase->status, ['received', 'cancelled'], true), 422, 'INVALID_STATE_TRANSITION');

        $data = $request->validate([
            'lab_id' => ['sometimes', 'nullable', 'uuid'],
            'case_type' => ['sometimes', 'string', 'max:120'],
            'teeth' => ['sometimes', 'nullable', 'string', 'max:64'],
            'shade' => ['sometimes', 'nullable', 'string', 'max:32'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'expected_at' => ['sometimes', 'nullable', 'date'],
            'cost' => ['sometimes', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:new,sent,in_progress,needs_revision,ready,received,cancelled'],
        ]);

        $labCase->update($data);
        AuditLogger::log('lab_case.updated', $labCase, ['keys' => array_keys($data)], $labCase->branch_id);

        return $this->ok($labCase->fresh());
    }

    public function send(LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);
        abort_unless(in_array($labCase->status, ['new', 'needs_revision'], true), 422, 'INVALID_STATE_TRANSITION');

        $labCase->update(['status' => 'sent', 'sent_at' => now()]);
        AuditLogger::log('lab_case.sent', $labCase, [], $labCase->branch_id);

        return $this->ok($labCase->fresh());
    }

    public function receive(LabCase $labCase): JsonResponse
    {
        $this->ctx()->assertBranch($labCase->branch_id);
        abort_if(in_array($labCase->status, ['received', 'cancelled', 'new'], true), 422, 'INVALID_STATE_TRANSITION');

        $labCase->update(['status' => 'received', 'received_at' => now()]);
        AuditLogger::log('lab_case.received', $labCase, [], $labCase->branch_id);

        return $this->ok($labCase->fresh());
    }
}
