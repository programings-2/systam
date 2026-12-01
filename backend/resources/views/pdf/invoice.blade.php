<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111827; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f766e; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: bold; color: #0f766e; }
        .muted { color: #6b7280; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: right; }
        th { background: #f3f4f6; }
        .totals { width: 45%; margin-right: auto; margin-top: 12px; }
        .totals td { border: none; padding: 4px 0; }
        .totals .grand { font-weight: bold; font-size: 13px; border-top: 1px solid #111827; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 10px; background: #ecfdf5; color: #047857; }
        .footer { margin-top: 24px; font-size: 9px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body>
<div class="header">
    <div>
        <div class="brand">{{ $tenant->name }}</div>
        <div class="muted">{{ $branch?->name }} — {{ $branch?->phone }}</div>
        <div class="muted">{{ $branch?->address }}</div>
    </div>
    <div style="text-align:left">
        <div style="font-size:16px;font-weight:bold">فاتورة</div>
        <div class="muted">{{ $invoice->invoice_number }}</div>
        <div class="muted">{{ $invoice->issued_at?->format('Y-m-d H:i') }}</div>
        <div class="badge">{{ $invoice->status }}</div>
    </div>
</div>

<table>
    <tr><th>المريض</th><td>{{ trim($patient->first_name.' '.$patient->middle_name.' '.$patient->last_name) }}</td>
        <th>الرقم الطبي</th><td>{{ $patient->medical_record_no }}</td></tr>
    <tr><th>الهاتف</th><td>{{ $patient->phone }}</td>
        <th>العملة</th><td>{{ $invoice->currency }}</td></tr>
</table>

<table>
    <thead>
    <tr><th>#</th><th>الوصف</th><th>الكمية</th><th>السعر</th><th>الخصم</th><th>الضريبة</th><th>الإجمالي</th></tr>
    </thead>
    <tbody>
    @foreach ($invoice->items as $index => $item)
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item->description }}</td>
            <td>{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td>
            <td>{{ number_format((float) $item->unit_price, 2) }}</td>
            <td>{{ number_format((float) $item->discount_amount, 2) }}</td>
            <td>{{ number_format((float) $item->tax_amount, 2) }}</td>
            <td>{{ number_format((float) $item->line_total + (float) $item->tax_amount, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>المجموع</td><td>{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
    <tr><td>الخصم</td><td>{{ number_format((float) $invoice->discount_total, 2) }}</td></tr>
    <tr><td>الضريبة</td><td>{{ number_format((float) $invoice->tax_total, 2) }}</td></tr>
    <tr class="grand"><td>الإجمالي</td><td>{{ number_format((float) $invoice->total, 2) }} {{ $invoice->currency }}</td></tr>
    <tr><td>المدفوع</td><td>{{ number_format((float) $invoice->paid_total, 2) }}</td></tr>
    <tr><td>المتبقي</td><td>{{ number_format((float) $invoice->balance_due, 2) }}</td></tr>
</table>

@if ($invoice->payments->isNotEmpty())
    <div style="margin-top:16px">
        <strong>المدفوعات</strong>
        <table>
            <tr><th>الإيصال</th><th>المبلغ</th><th>الطريقة</th><th>التاريخ</th></tr>
            @foreach ($invoice->payments as $payment)
                <tr>
                    <td>{{ $payment->receipt?->receipt_number ?? $payment->payment_number }}</td>
                    <td>{{ number_format((float) $payment->amount, 2) }}</td>
                    <td>{{ $payment->method }}</td>
                    <td>{{ $payment->received_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @endforeach
        </table>
    </div>
@endif

<div class="footer">
    {{ $tenant->name }} — صدر بواسطة SQURTX Dental Cloud
</div>
</body>
</html>
