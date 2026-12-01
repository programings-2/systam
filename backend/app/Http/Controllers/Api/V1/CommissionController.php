<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CommissionEntry;
use App\Models\CommissionPayout;
use App\Models\DoctorCommissionRule;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CommissionController extends ApiController
{
    public function rules(): JsonResponse
    {
        $rules = DoctorCommissionRule::query()
            ->with(['doctor:id,name,email', 'service:id,name'])
            ->orderByDesc('effective_from')
            ->get();

        return $this->ok($rules);
    }

    public function storeRule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_user_id' => ['required', 'uuid'],
            'service_id' => ['nullable', 'uuid'],
            'calculation_basis' => ['required', 'in:percent_of_paid,percent_of_billed,fixed_per_item'],
            'rate' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $this->assertDoctor($data['doctor_user_id']);
        $this->assertNoOverlap($data);

        $rule = DoctorCommissionRule::query()->create([...$data, 'tenant_id' => $this->tenantId()]);
        AuditLogger::log('commission.rule_created', $rule, $data);

        return $this->created($rule->load(['doctor:id,name', 'service:id,name']));
    }

    public function updateRule(Request $request, DoctorCommissionRule $rule): JsonResponse
    {
        $data = $request->validate([
            'doctor_user_id' => ['sometimes', 'uuid'],
            'service_id' => ['sometimes', 'nullable', 'uuid'],
            'calculation_basis' => ['sometimes', 'in:percent_of_paid,percent_of_billed,fixed_per_item'],
            'rate' => ['sometimes', 'numeric', 'min:0'],
            'effective_from' => ['sometimes', 'date'],
            'effective_to' => ['sometimes', 'nullable', 'date'],
        ]);

        $merged = [...$rule->only(['doctor_user_id', 'service_id', 'effective_from', 'effective_to']), ...$data];
        $this->assertDoctor($merged['doctor_user_id']);
        $this->assertNoOverlap($merged, $rule->id);

        $rule->update($data);
        AuditLogger::log('commission.rule_updated', $rule, ['keys' => array_keys($data)]);

        return $this->ok($rule->fresh(['doctor:id,name', 'service:id,name']));
    }

    public function destroyRule(DoctorCommissionRule $rule): JsonResponse
    {
        abort_if($rule->effective_from->isPast(), 422, 'RULE_HAS_HISTORY');
        $rule->delete();
        AuditLogger::log('commission.rule_deleted', null, ['rule_id' => $rule->id]);

        return $this->ok(['message' => 'تم حذف القاعدة']);
    }

    public function entries(Request $request): JsonResponse
    {
        $query = CommissionEntry::query()
            ->with([
                'doctor:id,name',
                'invoiceItem:id,description,line_total,invoice_id',
                'invoiceItem.invoice:id,invoice_number,issued_at,patient_id',
                'invoiceItem.invoice.patient:id,first_name,last_name',
            ]);

        if ($request->filled('doctor_user_id')) {
            $query->where('doctor_user_id', $request->string('doctor_user_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date('date_to'));
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    public function summary(Request $request): JsonResponse
    {
        $from = $request->filled('date_from') ? $request->date('date_from') : now()->startOfMonth();
        $to = $request->filled('date_to') ? $request->date('date_to') : now();

        $entries = CommissionEntry::query()
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($request->filled('doctor_user_id'), fn ($q) => $q->where('doctor_user_id', $request->string('doctor_user_id')))
            ->get();

        $payouts = CommissionPayout::query()
            ->whereBetween('period_end', [$from->toDateString(), $to->toDateString()])
            ->when($request->filled('doctor_user_id'), fn ($q) => $q->where('doctor_user_id', $request->string('doctor_user_id')))
            ->get();

        $byDoctor = $entries->groupBy('doctor_user_id')->map(function ($rows, $doctorId) use ($payouts) {
            $accrued = round($rows->sum(fn ($row) => (float) $row->commission_amount), 2);
            $paid = round($payouts->where('doctor_user_id', $doctorId)->sum(fn ($row) => (float) $row->amount), 2);

            return [
                'doctor_user_id' => $doctorId,
                'doctor' => $rows->first()->doctor?->only(['id', 'name']),
                'entries' => $rows->count(),
                'accrued' => $accrued,
                'paid' => $paid,
                'outstanding' => round($accrued - $paid, 2),
            ];
        })->values();

        return $this->ok([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => $this->ctx()->tenant->currency,
            'totals' => [
                'accrued' => round($entries->sum(fn ($row) => (float) $row->commission_amount), 2),
                'paid' => round($payouts->sum(fn ($row) => (float) $row->amount), 2),
            ],
            'doctors' => $byDoctor,
        ]);
    }

    public function payouts(): JsonResponse
    {
        return $this->ok(CommissionPayout::query()
            ->with('doctor:id,name')
            ->orderByDesc('paid_at')
            ->get());
    }

    public function storePayout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_user_id' => ['required', 'uuid'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->assertDoctor($data['doctor_user_id']);

        $payout = CommissionPayout::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'status' => 'paid',
            'paid_by' => $this->ctx()->userId(),
            'paid_at' => now(),
        ]);

        AuditLogger::log('commission.payout_created', $payout, $data);

        return $this->created($payout->load('doctor:id,name'));
    }

    private function assertDoctor(string $userId): void
    {
        abort_unless(User::query()->whereKey($userId)->exists(), 404, 'NOT_FOUND');
    }

    private function assertNoOverlap(array $data, ?string $excludeId = null): void
    {
        $query = DoctorCommissionRule::query()
            ->where('doctor_user_id', $data['doctor_user_id'])
            ->where(fn ($q) => $q->where('service_id', $data['service_id'] ?? null)->orWhereNull('service_id'))
            ->when($excludeId, fn ($q) => $q->whereKeyNot($excludeId))
            ->where(function ($q) use ($data) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $data['effective_from']);
            })
            ->where(function ($q) use ($data) {
                $q->whereNull('effective_to')->orWhere(function ($inner) use ($data) {
                    if (! empty($data['effective_to'])) {
                        $inner->where('effective_from', '<=', $data['effective_to']);
                    }
                });
            });

        if ($query->exists()) {
            throw ValidationException::withMessages(['effective_from' => ['توجد قاعدة متداخلة لنفس الطبيب والخدمة.']]);
        }
    }
}
