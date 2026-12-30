<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->type->labelAr() }} {{ $invoice->number }}</title>
    <style>
        body { font-family: Tahoma, Arial, sans-serif; color: #111; margin: 24px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px; text-align: right; font-size: 13px; }
        th { background: #f5f5f5; }
        .totals { margin-top: 16px; width: 280px; margin-inline-start: auto; }
        .totals td { border: 0; padding: 4px 0; }
        .totals .grand { font-weight: bold; font-size: 15px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <p class="no-print muted">اطبع الصفحة أو احفظها كـ PDF من المتصفح.</p>

    <h1>{{ $subscriber?->name ?? 'OpticFlow' }}</h1>
    <p class="muted">
        @if($subscriber?->vat_number) الرقم الضريبي: {{ $subscriber->vat_number }} · @endif
        الفرع: {{ $branch?->name }}
    </p>

    <p>
        <strong>{{ $invoice->type->labelAr() }}:</strong> <bdi>{{ $invoice->number }}</bdi><br>
        @if($invoice->originalInvoice) <strong>الفاتورة الأصلية:</strong> <bdi>{{ $invoice->originalInvoice->number }}</bdi><br> @endif
        <strong>التاريخ:</strong> <bdi>{{ $issuedAt?->format('Y-m-d H:i') }}</bdi><br>
        <strong>العميل:</strong> {{ $customer?->name ?? '—' }}
        @if($customer?->phone) ({{ $customer->phone }}) @endif
    </p>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>الصنف</th>
                <th>الكمية</th>
                <th>السعر</th>
                <th>الضريبة</th>
                <th>الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach($lines as $i => $line)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $line->name }}</td>
                    <td>{{ $line->qty }}</td>
                    <td>{{ number_format(((int) $line->unit_price) / 100, 2) }}</td>
                    <td>{{ number_format(((int) $line->vat) / 100, 2) }}</td>
                    <td>{{ number_format(((int) $line->total) / 100, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if((int) $invoice->discount > 0)
            <tr><td>الخصم</td><td>{{ number_format(((int) $invoice->discount) / 100, 2) }} ر.س</td></tr>
        @endif
        <tr><td>الخاضع للضريبة</td><td>{{ number_format(((int) $invoice->taxable) / 100, 2) }} ر.س</td></tr>
        <tr><td>ضريبة القيمة المضافة</td><td>{{ number_format(((int) $invoice->vat) / 100, 2) }} ر.س</td></tr>
        <tr class="grand"><td>الإجمالي</td><td>{{ number_format(((int) $invoice->total) / 100, 2) }} ر.س</td></tr>
        @if((int) $invoice->insurance_share > 0)
            <tr><td>على التأمين</td><td>{{ number_format(((int) $invoice->insurance_share) / 100, 2) }} ر.س</td></tr>
        @endif
        <tr><td>{{ $isCredit ? 'المبلغ المردود' : 'المدفوع' }}</td><td>{{ number_format(((int) $invoice->paid) / 100, 2) }} ر.س</td></tr>
        @if(! $isCredit && $invoice->balanceDue() > 0)
            <tr><td>المتبقي</td><td>{{ number_format($invoice->balanceDue() / 100, 2) }} ر.س</td></tr>
        @endif
    </table>
</body>
</html>
