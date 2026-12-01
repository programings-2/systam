<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Visit;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrescriptionController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Prescription::query()->with([
            'patient:id,first_name,middle_name,last_name,medical_record_no',
            'doctor:id,name',
        ])->withCount('items');

        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $query->orderByDesc('issued_at');

        return $this->paginate($query->paginate($this->perPage($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'visit_id' => ['nullable', 'uuid'],
            'doctor_user_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medication_name' => ['required', 'string', 'max:160'],
            'items.*.active_ingredient' => ['nullable', 'string', 'max:160'],
            'items.*.strength' => ['nullable', 'string', 'max:64'],
            'items.*.dosage_form' => ['nullable', 'string', 'max:64'],
            'items.*.dose' => ['required', 'string', 'max:80'],
            'items.*.route' => ['nullable', 'string', 'max:64'],
            'items.*.frequency' => ['required', 'string', 'max:80'],
            'items.*.duration' => ['nullable', 'string', 'max:80'],
            'items.*.quantity' => ['nullable', 'string', 'max:64'],
            'items.*.instructions' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        if (! empty($data['visit_id'])) {
            $visit = Visit::query()->findOrFail($data['visit_id']);
            abort_unless($visit->patient_id === $data['patient_id'], 422, 'VALIDATION_ERROR');
            abort_if($visit->status === 'cancelled', 422, 'VALIDATION_ERROR');
        }

        $prescription = DB::transaction(function () use ($data) {
            $prescription = Prescription::query()->create([
                'tenant_id' => $this->tenantId(),
                'patient_id' => $data['patient_id'],
                'visit_id' => $data['visit_id'] ?? null,
                'prescription_number' => NumberSequence::next($this->tenantId(), 'RX', 'prescriptions', 'prescription_number'),
                'doctor_user_id' => $data['doctor_user_id'] ?? $this->ctx()->userId(),
                'status' => 'issued',
                'issued_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $prescription->items()->create([
                    'tenant_id' => $this->tenantId(),
                    ...$item,
                ]);
            }

            return $prescription;
        });

        AuditLogger::log('prescription.created', $prescription, ['items' => count($data['items'])], null);

        return $this->created($prescription->load(['items', 'patient', 'doctor:id,name']));
    }

    public function show(Prescription $prescription): JsonResponse
    {
        return $this->ok($prescription->load(['items', 'patient', 'doctor:id,name', 'visit:id,visit_number']));
    }

    public function cancel(Request $request, Prescription $prescription): JsonResponse
    {
        abort_if($prescription->status === 'cancelled', 422, 'PRESCRIPTION_ALREADY_CANCELLED');

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $prescription->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancel_reason' => $data['reason'],
        ]);

        AuditLogger::log('prescription.cancelled', $prescription, ['reason' => $data['reason']]);

        return $this->ok($prescription->fresh('items'));
    }
}
