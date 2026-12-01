<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CommissionEntry;
use App\Models\DoctorCommissionRule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PaymentService
{
    public function __construct(private readonly InvoiceService $invoices)
    {
    }

    /**
     * Idempotent collection: repeating the same idempotency key returns the
     * original payment instead of charging the patient twice.
     */
    public function collect(Invoice $invoice, array $data): array
    {
        return DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! empty($data['idempotency_key'])) {
                $existing = Payment::query()
                    ->where('tenant_id', $locked->tenant_id)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->first();

                if ($existing) {
                    return ['payment' => $existing->load(['receipt', 'refunds']), 'duplicate' => true];
                }
            }

            if ($locked->status === 'void') {
                throw ValidationException::withMessages(['invoice' => ['لا يمكن التحصيل على فاتورة ملغاة']]);
            }
            if (! $locked->issued_at) {
                throw ValidationException::withMessages(['invoice' => ['يجب إصدار الفاتورة قبل التحصيل']]);
            }

            $amount = round((float) $data['amount'], 2);
            $balance = (float) $locked->balance_due;

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => ['المبلغ يجب أن يكون أكبر من صفر']]);
            }
            if ($amount > $balance + 0.009) {
                throw ValidationException::withMessages(['amount' => ['المبلغ أكبر من الرصيد المستحق']]);
            }

            $cashSession = null;
            if (($data['method'] ?? 'cash') === 'cash') {
                $cashSession = CashSession::query()
                    ->where('branch_id', $locked->branch_id)
                    ->where('status', 'open')
                    ->lockForUpdate()
                    ->first();
            }

            $payment = Payment::query()->create([
                'tenant_id' => $locked->tenant_id,
                'branch_id' => $locked->branch_id,
                'patient_id' => $locked->patient_id,
                'invoice_id' => $locked->id,
                'payment_number' => NumberSequence::next($locked->tenant_id, 'PAY', 'payments', 'payment_number'),
                'amount' => $amount,
                'currency' => $locked->currency,
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'status' => 'completed',
                'received_by' => $data['received_by'] ?? null,
                'received_at' => isset($data['received_at']) ? \Carbon\CarbonImmutable::parse($data['received_at']) : now(),
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'cash_session_id' => $cashSession?->id,
            ]);

            Receipt::query()->create([
                'tenant_id' => $locked->tenant_id,
                'payment_id' => $payment->id,
                'receipt_number' => NumberSequence::next($locked->tenant_id, 'RCP', 'receipts', 'receipt_number'),
                'issued_at' => now(),
            ]);

            if ($cashSession) {
                CashMovement::query()->create([
                    'tenant_id' => $locked->tenant_id,
                    'cash_session_id' => $cashSession->id,
                    'movement_type' => 'payment',
                    'amount' => $amount,
                    'source_type' => 'payment',
                    'source_id' => $payment->id,
                    'description' => 'تحصيل '.$payment->payment_number,
                    'created_by' => $data['received_by'] ?? null,
                    'created_at' => now(),
                ]);
            }

            $this->invoices->recalculate($locked);
            $this->accrueCommissions($payment, $locked);

            AuditLogger::log('payment.collected', $payment, [
                'invoice_id' => $locked->id,
                'amount' => $amount,
                'method' => $payment->method,
            ], $locked->branch_id);

            return ['payment' => $payment->fresh()->load(['receipt', 'refunds']), 'duplicate' => false];
        });
    }

    public function refund(Payment $payment, array $data): Refund
    {
        return DB::transaction(function () use ($payment, $data) {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::query()->whereKey($locked->invoice_id)->lockForUpdate()->firstOrFail();

            $refunded = (float) Refund::query()->where('payment_id', $locked->id)->sum('amount');
            $amount = round((float) $data['amount'], 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => ['المبلغ يجب أن يكون أكبر من صفر']]);
            }
            if ($amount > round((float) $locked->amount - $refunded, 2) + 0.009) {
                throw ValidationException::withMessages(['amount' => ['مجموع المرتجعات يتجاوز مبلغ الدفعة']]);
            }

            $refund = Refund::query()->create([
                'tenant_id' => $locked->tenant_id,
                'payment_id' => $locked->id,
                'amount' => $amount,
                'reason' => $data['reason'],
                'status' => 'completed',
                'refunded_by' => $data['refunded_by'] ?? null,
                'refunded_at' => now(),
            ]);

            $cashSession = CashSession::query()
                ->where('branch_id', $locked->branch_id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($cashSession) {
                CashMovement::query()->create([
                    'tenant_id' => $locked->tenant_id,
                    'cash_session_id' => $cashSession->id,
                    'movement_type' => 'refund',
                    'amount' => $amount,
                    'source_type' => 'refund',
                    'source_id' => $refund->id,
                    'description' => 'رد مبلغ للدفعة '.$locked->payment_number,
                    'created_by' => $data['refunded_by'] ?? null,
                    'created_at' => now(),
                ]);
            }

            $this->invoices->recalculate($invoice);

            AuditLogger::log('payment.refunded', $refund, [
                'payment_id' => $locked->id,
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'reason' => $data['reason'],
            ], $locked->branch_id);

            return $refund;
        });
    }

    private function accrueCommissions(Payment $payment, Invoice $invoice): void
    {
        $items = $invoice->items()->whereNotNull('doctor_user_id')->get();
        if ($items->isEmpty() || (float) $invoice->total <= 0) {
            return;
        }

        $paidRatio = min((float) $payment->amount / (float) $invoice->total, 1);

        foreach ($items as $item) {
            $rule = DoctorCommissionRule::query()
                ->where('doctor_user_id', $item->doctor_user_id)
                ->where(function ($query) use ($item) {
                    $query->where('service_id', $item->service_id)
                        ->orWhereNull('service_id');
                })
                ->where('effective_from', '<=', now()->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))
                ->orderByRaw('service_id IS NULL')
                ->first();

            if (! $rule) {
                continue;
            }

            $basis = round((float) $item->line_total * $paidRatio, 2);
            $commission = match ($rule->calculation_basis) {
                'percent_of_paid', 'percent_of_billed' => round($basis * (float) $rule->rate / 100, 2),
                'fixed_per_item' => round((float) $rule->rate * (float) $item->quantity, 2),
                default => 0.0,
            };

            if ($commission <= 0) {
                continue;
            }

            CommissionEntry::query()->create([
                'tenant_id' => $invoice->tenant_id,
                'doctor_user_id' => $item->doctor_user_id,
                'invoice_item_id' => $item->id,
                'basis_amount' => $basis,
                'commission_amount' => $commission,
                'status' => 'accrued',
            ]);
        }
    }
}
