<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\TreatmentPlan;
use App\Models\TreatmentPlanItem;
use App\Models\Visit;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TreatmentPlanController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = TreatmentPlan::query()->with([
            'patient:id,first_name,middle_name,last_name,medical_record_no',
            'branch:id,name',
        ])->withCount('items');

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }
        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $query->orderByDesc('created_at');

        return $this->paginate($query->paginate($this->perPage($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'branch_id' => ['required', 'uuid'],
            'visit_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['sometimes', 'array'],
            'items.*.service_id' => ['nullable', 'uuid'],
            'items.*.tooth_code' => ['nullable', 'string', 'max:4'],
            'items.*.surface_code' => ['nullable', 'string', 'max:8'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.assigned_doctor_id' => ['nullable', 'uuid'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        $this->ctx()->assertBranch($data['branch_id']);

        if (! empty($data['visit_id'])) {
            $visit = Visit::query()->findOrFail($data['visit_id']);
            abort_unless($visit->patient_id === $data['patient_id'], 422, 'VALIDATION_ERROR');
        }

        $plan = DB::transaction(function () use ($data) {
            $plan = TreatmentPlan::query()->create([
                'tenant_id' => $this->tenantId(),
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'visit_id' => $data['visit_id'] ?? null,
                'plan_number' => NumberSequence::next($this->tenantId(), 'PLN', 'treatment_plans', 'plan_number'),
                'title' => $data['title'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
                'created_by' => $this->ctx()->userId(),
            ]);

            foreach ($data['items'] ?? [] as $item) {
                $this->createItem($plan, $item);
            }

            $this->recalculate($plan);

            return $plan;
        });

        AuditLogger::log('treatment_plan.created', $plan, ['total' => $plan->total], $plan->branch_id);

        return $this->created($plan->load(['items.service', 'patient']));
    }

    public function show(TreatmentPlan $treatmentPlan): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);

        return $this->ok($treatmentPlan->load([
            'items.service', 'items.assignedDoctor:id,name', 'items.performedVisit:id,visit_number',
            'approvals', 'patient', 'visit:id,visit_number', 'branch:id,name',
        ]));
    }

    public function update(Request $request, TreatmentPlan $treatmentPlan): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_if(in_array($treatmentPlan->status, ['approved', 'partially_approved', 'completed', 'cancelled'], true), 422, 'PLAN_LOCKED');

        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:draft,proposed'],
        ]);

        $treatmentPlan->update($data);
        AuditLogger::log('treatment_plan.updated', $treatmentPlan, ['keys' => array_keys($data)], $treatmentPlan->branch_id);

        return $this->ok($treatmentPlan->fresh('items'));
    }

    public function storeItem(Request $request, TreatmentPlan $treatmentPlan): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_if(in_array($treatmentPlan->status, ['approved', 'partially_approved', 'completed', 'cancelled'], true), 422, 'PLAN_LOCKED');

        $data = $request->validate([
            'service_id' => ['nullable', 'uuid'],
            'tooth_code' => ['nullable', 'string', 'max:4'],
            'surface_code' => ['nullable', 'string', 'max:8'],
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'assigned_doctor_id' => ['nullable', 'uuid'],
        ]);

        $item = DB::transaction(function () use ($treatmentPlan, $data) {
            $item = $this->createItem($treatmentPlan, $data);
            $this->recalculate($treatmentPlan);

            return $item;
        });

        return $this->created($item->load('service'));
    }

    public function updateItem(Request $request, TreatmentPlan $treatmentPlan, TreatmentPlanItem $item): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_unless($item->plan_id === $treatmentPlan->id, 404);
        abort_if(in_array($treatmentPlan->status, ['approved', 'partially_approved', 'completed', 'cancelled'], true), 422, 'PLAN_LOCKED');

        $data = $request->validate([
            'description' => ['sometimes', 'string', 'max:255'],
            'quantity' => ['sometimes', 'numeric', 'min:0.01'],
            'unit_price' => ['sometimes', 'numeric', 'min:0'],
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'tooth_code' => ['sometimes', 'nullable', 'string', 'max:4'],
            'surface_code' => ['sometimes', 'nullable', 'string', 'max:8'],
            'assigned_doctor_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        DB::transaction(function () use ($item, $treatmentPlan, $data) {
            $item->update($data);
            $item->update(['line_total' => round((float) $item->quantity * (float) $item->unit_price - (float) $item->discount, 2)]);
            $this->recalculate($treatmentPlan);
        });

        return $this->ok($item->fresh('service'));
    }

    public function destroyItem(TreatmentPlan $treatmentPlan, TreatmentPlanItem $item): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_unless($item->plan_id === $treatmentPlan->id, 404);
        abort_if(in_array($treatmentPlan->status, ['approved', 'partially_approved', 'completed', 'cancelled'], true), 422, 'PLAN_LOCKED');

        DB::transaction(function () use ($item, $treatmentPlan) {
            $item->delete();
            $this->recalculate($treatmentPlan);
        });

        return $this->ok(['message' => 'تم حذف البند']);
    }

    public function approve(Request $request, TreatmentPlan $treatmentPlan): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,partially_approved,rejected'],
            'approved_by_name' => ['required', 'string', 'max:160'],
            'method' => ['sometimes', 'in:in_person,phone,portal,signature'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'approved_item_ids' => ['required_if:decision,partially_approved', 'array'],
            'approved_item_ids.*' => ['uuid'],
        ]);

        abort_if($treatmentPlan->status === 'cancelled', 422, 'PLAN_CANCELLED');

        DB::transaction(function () use ($treatmentPlan, $data) {
            $treatmentPlan->approvals()->create([
                'tenant_id' => $this->tenantId(),
                'decision' => $data['decision'],
                'approved_by_name' => $data['approved_by_name'],
                'approved_at' => now(),
                'method' => $data['method'] ?? 'in_person',
                'notes' => $data['notes'] ?? null,
            ]);

            $status = match ($data['decision']) {
                'approved' => 'approved',
                'partially_approved' => 'partially_approved',
                'rejected' => 'rejected',
            };

            foreach ($treatmentPlan->items as $item) {
                if ($data['decision'] === 'approved') {
                    $item->update(['status' => 'approved']);
                } elseif ($data['decision'] === 'rejected') {
                    $item->update(['status' => 'rejected']);
                } else {
                    $item->update(['status' => in_array($item->id, $data['approved_item_ids'], true) ? 'approved' : 'rejected']);
                }
            }

            $treatmentPlan->update([
                'status' => $status,
                'approved_at' => now(),
            ]);
        });

        AuditLogger::log('treatment_plan.'.$data['decision'], $treatmentPlan, [
            'approved_by_name' => $data['approved_by_name'],
        ], $treatmentPlan->branch_id);

        return $this->ok($treatmentPlan->fresh(['items', 'approvals']));
    }

    public function completeItem(Request $request, TreatmentPlan $treatmentPlan, TreatmentPlanItem $item): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_unless($item->plan_id === $treatmentPlan->id, 404);
        abort_unless(in_array($item->status, ['approved'], true), 422, 'ITEM_NOT_APPROVED');

        $data = $request->validate([
            'performed_visit_id' => ['required', 'uuid'],
            'quantity' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        $visit = Visit::query()->findOrFail($data['performed_visit_id']);
        abort_unless($visit->patient_id === $treatmentPlan->patient_id, 422, 'VALIDATION_ERROR');

        DB::transaction(function () use ($item, $treatmentPlan, $data) {
            $item->update([
                'status' => 'completed',
                'performed_visit_id' => $data['performed_visit_id'],
                'quantity' => $data['quantity'] ?? $item->quantity,
            ]);

            $plan = $treatmentPlan->fresh('items');
            $allCompleted = $plan->items->every(fn ($i) => in_array($i->status, ['completed', 'rejected'], true));
            $treatmentPlan->update(['status' => $allCompleted ? 'completed' : 'in_progress']);
        });

        AuditLogger::log('treatment_plan.item_completed', $item, [
            'plan_id' => $treatmentPlan->id,
            'visit_id' => $data['performed_visit_id'],
        ], $treatmentPlan->branch_id);

        return $this->ok($item->fresh(['service', 'performedVisit:id,visit_number']));
    }

    public function invoice(TreatmentPlan $treatmentPlan): JsonResponse
    {
        $this->ctx()->assertBranch($treatmentPlan->branch_id);
        abort_unless(in_array($treatmentPlan->status, ['approved', 'partially_approved', 'in_progress', 'completed'], true), 422, 'PLAN_NOT_APPROVED');

        $billedItemIds = DB::table('invoice_items')->whereNotNull('treatment_plan_item_id')->pluck('treatment_plan_item_id')->all();
        $items = $treatmentPlan->items()
            ->whereIn('status', ['approved', 'completed'])
            ->whereNotIn('id', $billedItemIds)
            ->get()
            ->map(fn (TreatmentPlanItem $item) => [
                'description' => $item->description,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount,
                'service_id' => $item->service_id,
                'doctor_user_id' => $item->assigned_doctor_id,
                'treatment_plan_item_id' => $item->id,
            ])->all();

        abort_if($items === [], 422, 'PLAN_ALREADY_INVOICED');

        $invoice = app(\App\Services\InvoiceService::class)->create($this->tenantId(), [
            'branch_id' => $treatmentPlan->branch_id,
            'patient_id' => $treatmentPlan->patient_id,
            'visit_id' => $treatmentPlan->visit_id,
            'created_by' => $this->ctx()->userId(),
            'currency' => $this->ctx()->tenant->currency,
            'issue' => true,
        ], $items);

        AuditLogger::log('treatment_plan.invoiced', $treatmentPlan, ['invoice_id' => $invoice->id, 'total' => $invoice->total], $treatmentPlan->branch_id);

        return $this->created($invoice->load('items'));
    }

    private function createItem(TreatmentPlan $plan, array $item): TreatmentPlanItem
    {
        $quantity = (float) $item['quantity'];
        $unitPrice = (float) $item['unit_price'];
        $discount = (float) ($item['discount'] ?? 0);
        $lineTotal = round($quantity * $unitPrice - $discount, 2);

        abort_if($lineTotal < 0, 422, 'NEGATIVE_LINE_TOTAL');

        return $plan->items()->create([
            'tenant_id' => $plan->tenant_id,
            'service_id' => $item['service_id'] ?? null,
            'tooth_code' => $item['tooth_code'] ?? null,
            'surface_code' => $item['surface_code'] ?? null,
            'description' => $item['description'],
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount' => $discount,
            'line_total' => $lineTotal,
            'status' => 'proposed',
            'assigned_doctor_id' => $item['assigned_doctor_id'] ?? $this->ctx()->userId(),
        ]);
    }

    private function recalculate(TreatmentPlan $plan): void
    {
        $items = $plan->items()->get();
        $subtotal = round($items->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_price), 2);
        $discount = round($items->sum(fn ($i) => (float) $i->discount), 2);

        $plan->update([
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'total' => round($subtotal - $discount, 2),
        ]);
    }
}
