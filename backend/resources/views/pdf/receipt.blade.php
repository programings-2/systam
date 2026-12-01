<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 20px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111827; }
        .brand { font-size: 16px; font-weight: bold; color: #0f766e; text-align: center; }
        .center { text-align: center; }
        .muted { color: #6b7280; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 5px 4px; border-bottom: 1px solid #e5e7eb; text-align: right; }
        .total { font-size: 14px; font-weight: bold; border-top: 2px solid #0f766e; }
    </style>
</head>
<body>
<div class="brand">{{ $tenant->name }}</div>
<div class="center muted">إيصال استلام</div>
<div class="center" style="margin-top:6px;font-weight:bold">{{ $receipt->receipt_number }}</div>

<table>
    <tr><th>التاريخ</th><td>{{ $receipt->issued_at?->format('Y-m-d H:i') }}</td></tr>
    <tr><th>المريض</th><td>{{ trim(($payment->patient->first_name ?? '').' '.($payment->patient->last_name ?? '')) }}</td></tr>
    <tr><th>الفاتورة</th><td>{{ $invoice?->invoice_number }}</td></tr>
    <tr><th>طريقة الدفع</th><td>{{ $payment->method }}</td></tr>
    <tr><th>المبلغ</th><td>{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</td></tr>
    @if ($payment->refunds->isNotEmpty())
        <tr><th>المرتجعات</th><td>{{ number_format((float) $payment->refunds->sum('amount'), 2) }}</td></tr>
    @endif
    <tr class="total"><th>الإجمالي المدفوع</th><td>{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</td></tr>
</table>

<div class="muted" style="margin-top:14px">شكراً لثقتكم — SQURTX Dental Cloud</div>
</body>
</html>
