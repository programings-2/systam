<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\TenantSetting;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InvoiceService
{
    public function create(string $tenantId, array $data, array $items): Invoice
    {
        return DB::transaction(function () use ($tenantId, $data, $items) {
            $settings = TenantSetting::query()->find($tenantId)?->settings ?? [];
            $taxRate = (float) ($data['tax_rate'] ?? $settings['tax_rate'] ?? 0);

            $invoice = Invoice::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'visit_id' => $data['visit_id'] ?? null,
                'invoice_number' => NumberSequence::next($tenantId, 'INV', 'invoices', 'invoice_number'),
                'currency' => $data['currency'] ?? 'YER',
                'status' => 'draft',
                'created_by' => $data['created_by'] ?? null,
            ]);

            foreach ($items as $item) {
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discount = (float) ($item['discount_amount'] ?? 0);
                $lineTotal = round($quantity * $unitPrice - $discount, 2);
                $tax = round($lineTotal * $taxRate / 100, 2);

                abort_if($lineTotal < 0, 422, 'NEGATIVE_LINE_TOTAL');

                $invoice->items()->create([
                    'tenant_id' => $tenantId,
                    'service_id' => $item['service_id'] ?? null,
                    'doctor_user_id' => $item['doctor_user_id'] ?? null,
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $discount,
                    'tax_amount' => $tax,
                    'line_total' => $lineTotal,
                    'treatment_plan_item_id' => $item['treatment_plan_item_id'] ?? null,
                ]);
            }

            $this->recalculate($invoice);

            if ($data['issue'] ?? true) {
                $this->issue($invoice->fresh(), $data['due_at'] ?? null);
            }

            return $invoice->fresh(['items']);
        });
    }

    public function recalculate(Invoice $invoice): Invoice
    {
        $items = $invoice->items()->get();

        $subtotal = round($items->sum(fn ($item) => (float) $item->quantity * (float) $item->unit_price), 2);
        $discount = round($items->sum(fn ($item) => (float) $item->discount_amount), 2);
        $tax = round($items->sum(fn ($item) => (float) $item->tax_amount), 2);
        $total = round($subtotal - $discount + $tax, 2);

        $payments = $invoice->payments()->where('status', 'completed')->get();
        $paid = round($payments->sum(fn ($payment) => (float) $payment->amount) - $payments->flatMap->refunds->sum(fn ($refund) => (float) $refund->amount), 2);
        $balance = round(max($total - $paid, 0), 2);

        $status = $invoice->status;
        if ($status !== 'void') {
            if ($paid <= 0) {
                $status = $invoice->issued_at ? 'issued' : 'draft';
            } elseif ($balance > 0) {
                $status = 'partially_paid';
            } else {
                $status = 'paid';
            }
        }

        $invoice->update([
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'tax_total' => $tax,
            'total' => $total,
            'paid_total' => $paid,
            'balance_due' => $balance,
            'status' => $status,
        ]);

        return $invoice->fresh();
    }

    public function issue(Invoice $invoice, ?string $dueAt = null): Invoice
    {
        if ($invoice->status === 'void') {
            throw ValidationException::withMessages(['invoice' => ['لا يمكن إصدار فاتورة ملغاة']]);
        }

        $settings = TenantSetting::query()->find($invoice->tenant_id)?->settings ?? [];
        $dueDays = (int) ($settings['invoice_due_days'] ?? 0);

        $invoice->update([
            'issued_at' => $invoice->issued_at ?? now(),
            'due_at' => $dueAt ? \Carbon\CarbonImmutable::parse($dueAt) : ($invoice->due_at ?? now()->addDays($dueDays)),
            'status' => $invoice->paid_total > 0 ? 'partially_paid' : 'issued',
        ]);

        AuditLogger::log('invoice.issued', $invoice, ['total' => $invoice->total], $invoice->branch_id);

        return $invoice->fresh();
    }

    public function void(Invoice $invoice, string $reason): Invoice
    {
        abort_if($invoice->status === 'void', 422, 'INVOICE_ALREADY_VOID');

        if ((float) $invoice->paid_total > 0) {
            throw ValidationException::withMessages([
                'invoice' => ['لا يمكن إلغاء فاتورة مدفوعة. يجب رد المبالغ أولاً ثم الإلغاء بعكس.'],
            ]);
        }

        $invoice->update([
            'status' => 'void',
            'voided_at' => now(),
            'void_reason' => $reason,
            'balance_due' => 0,
        ]);

        AuditLogger::log('invoice.voided', $invoice, ['reason' => $reason], $invoice->branch_id);

        return $invoice->fresh();
    }
}
