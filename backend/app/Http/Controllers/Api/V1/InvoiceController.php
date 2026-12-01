<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Services\InvoiceService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends ApiController
{
    public function __construct(private readonly InvoiceService $invoices)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Invoice::query()->with(['patient:id,first_name,middle_name,last_name,medical_record_no', 'branch:id,name'])
            ->withCount('items')
            ->withSum('payments as payments_total', 'amount');

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }
        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date('date_from')->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date('date_to')->endOfDay());
        }
        if ($request->filled('search')) {
            $search = '%'.mb_strtolower($request->string('search')).'%';
            $query->whereRaw('lower(invoice_number) like ?', [$search]);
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
            'currency' => ['nullable', 'string', 'size:3'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'issue' => ['sometimes', 'boolean'],
            'due_at' => ['nullable', 'date'],
            'items' => ['required_without:treatment_plan_id', 'array', 'min:1'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.service_id' => ['nullable', 'uuid'],
            'items.*.doctor_user_id' => ['nullable', 'uuid'],
            'items.*.treatment_plan_item_id' => ['nullable', 'uuid'],
            'treatment_plan_id' => ['nullable', 'uuid'],
        ]);

        $this->assertPatientInTenant($data['patient_id']);

        $this->ctx()->assertBranch($data['branch_id']);

        $items = $data['items'] ?? [];

        if (! empty($data['treatment_plan_id'])) {
            $plan = TreatmentPlan::query()->whereKey($data['treatment_plan_id'])->firstOrFail();
            abort_unless($plan->patient_id === $data['patient_id'], 422, 'VALIDATION_ERROR');
            abort_unless(in_array($plan->status, ['approved', 'partially_approved', 'in_progress', 'completed'], true), 422, 'PLAN_NOT_APPROVED');

            $billedItemIds = InvoiceItem::query()->whereNotNull('treatment_plan_item_id')->pluck('treatment_plan_item_id')->all();

            foreach ($plan->items as $planItem) {
                if (in_array($planItem->id, $billedItemIds, true)) {
                    continue;
                }
                if (! in_array($planItem->status, ['approved', 'completed'], true)) {
                    continue;
                }
                $items[] = [
                    'description' => $planItem->description,
                    'quantity' => (float) $planItem->quantity,
                    'unit_price' => (float) $planItem->unit_price,
                    'discount_amount' => (float) $planItem->discount,
                    'service_id' => $planItem->service_id,
                    'doctor_user_id' => $planItem->assigned_doctor_id,
                    'treatment_plan_item_id' => $planItem->id,
                ];
            }
        }

        abort_if($items === [], 422, 'VALIDATION_ERROR');

        if (collect($items)->contains(fn ($item) => (float) ($item['discount_amount'] ?? 0) > 0)) {
            $this->ctx()->assertPermission('invoices.discount');
        }

        $invoice = $this->invoices->create($this->tenantId(), [
            ...$data,
            'branch_id' => $data['branch_id'],
            'created_by' => $this->ctx()->userId(),
            'currency' => $data['currency'] ?? $this->ctx()->tenant->currency,
            'issue' => $data['issue'] ?? true,
        ], $items);

        AuditLogger::log('invoice.created', $invoice, ['total' => $invoice->total], $invoice->branch_id);

        return $this->created($invoice->load(['items.service', 'patient']));
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->ctx()->assertBranch($invoice->branch_id);

        return $this->ok($invoice->load([
            'items.service', 'patient', 'branch:id,name', 'payments.refunds', 'payments.receipt', 'payments.receivedBy:id,name',
        ]));
    }

    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        $this->ctx()->assertBranch($invoice->branch_id);
        abort_if($invoice->status !== 'draft', 422, 'INVOICE_NOT_DRAFT');

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.service_id' => ['nullable', 'uuid'],
            'items.*.doctor_user_id' => ['nullable', 'uuid'],
        ]);

        if (collect($data['items'])->contains(fn ($item) => (float) ($item['discount_amount'] ?? 0) > 0)) {
            $this->ctx()->assertPermission('invoices.discount');
        }

        DB::transaction(function () use ($invoice, $data) {
            $invoice->items()->delete();
            foreach ($data['items'] as $item) {
                $lineTotal = round((float) $item['quantity'] * (float) $item['unit_price'] - (float) ($item['discount_amount'] ?? 0), 2);
                abort_if($lineTotal < 0, 422, 'NEGATIVE_LINE_TOTAL');
                $invoice->items()->create([
                    'tenant_id' => $invoice->tenant_id,
                    'service_id' => $item['service_id'] ?? null,
                    'doctor_user_id' => $item['doctor_user_id'] ?? null,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'tax_amount' => 0,
                    'line_total' => $lineTotal,
                ]);
            }
            $this->invoices->recalculate($invoice);
        });

        AuditLogger::log('invoice.updated', $invoice, [], $invoice->branch_id);

        return $this->ok($invoice->fresh(['items']));
    }

    public function issue(Invoice $invoice): JsonResponse
    {
        $this->ctx()->assertBranch($invoice->branch_id);

        return $this->ok($this->invoices->issue($invoice)->load('items'));
    }

    public function void(Request $request, Invoice $invoice): JsonResponse
    {
        $this->ctx()->assertBranch($invoice->branch_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->ok($this->invoices->void($invoice, $data['reason']));
    }

    public function pdf(Invoice $invoice)
    {
        $this->ctx()->assertBranch($invoice->branch_id);

        $invoice->load(['items', 'patient', 'branch', 'payments.receipt']);
        $tenant = $this->ctx()->tenant;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'tenant' => $tenant,
            'patient' => $invoice->patient,
            'branch' => $invoice->branch,
        ])->setPaper('a4');

        AuditLogger::log('invoice.pdf_generated', $invoice, [], $invoice->branch_id);

        return $pdf->download('invoice-'.$invoice->invoice_number.'.pdf');
    }
}
