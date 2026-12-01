<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Services\PaymentService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends ApiController
{
    public function __construct(private readonly PaymentService $payments)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()->with([
            'invoice:id,invoice_number,total,balance_due,status',
            'patient:id,first_name,middle_name,last_name,medical_record_no',
            'receipt',
            'refunds',
        ]);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }
        if ($request->filled('invoice_id')) {
            $query->where('invoice_id', $request->string('invoice_id'));
        }
        if ($request->filled('patient_id')) {
            $query->where('patient_id', $request->string('patient_id'));
        }
        if ($request->filled('date_from')) {
            $query->where('received_at', '>=', $request->date('date_from')->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('received_at', '<=', $request->date('date_to')->endOfDay());
        }

        $query->orderByDesc('received_at');

        return $this->paginate($query->paginate($this->perPage($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:120'],
            'received_at' => ['nullable', 'date'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $invoice = Invoice::query()->findOrFail($data['invoice_id']);
        $this->ctx()->assertBranch($invoice->branch_id);

        $idempotencyKey = $data['idempotency_key'] ?? $request->header('Idempotency-Key');

        $result = $this->payments->collect($invoice, [
            ...$data,
            'idempotency_key' => $idempotencyKey,
            'received_by' => $this->ctx()->userId(),
        ]);

        return $result['duplicate']
            ? $this->ok([...$result['payment']->toArray(), 'duplicate' => true])
            : $this->created([...$result['payment']->toArray(), 'duplicate' => false]);
    }

    public function show(Payment $payment): JsonResponse
    {
        $this->ctx()->assertBranch($payment->branch_id);

        return $this->ok($payment->load([
            'invoice.items', 'patient', 'receipt', 'refunds.refundedBy:id,name', 'receivedBy:id,name', 'cashSession:id,status,opened_at',
        ]));
    }

    public function refund(Request $request, Payment $payment): JsonResponse
    {
        $this->ctx()->assertBranch($payment->branch_id);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refund = $this->payments->refund($payment, [
            ...$data,
            'refunded_by' => $this->ctx()->userId(),
        ]);

        return $this->created($refund);
    }

    public function receipt(Receipt $receipt): JsonResponse
    {
        $payment = Payment::query()->findOrFail($receipt->payment_id);
        $this->ctx()->assertBranch($payment->branch_id);

        return $this->ok($receipt->load(['payment.invoice.items', 'payment.patient', 'payment.receivedBy:id,name']));
    }

    public function receiptPdf(Receipt $receipt)
    {
        $payment = Payment::query()->findOrFail($receipt->payment_id);
        $this->ctx()->assertBranch($payment->branch_id);

        $receipt->load(['payment.invoice.items', 'payment.patient', 'payment.refunds']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.receipt', [
            'receipt' => $receipt,
            'payment' => $receipt->payment,
            'invoice' => $receipt->payment->invoice,
            'tenant' => $this->ctx()->tenant,
        ])->setPaper('a5');

        AuditLogger::log('receipt.pdf_generated', $receipt, ['payment_id' => $payment->id], $payment->branch_id);

        return $pdf->download('receipt-'.$receipt->receipt_number.'.pdf');
    }
}
