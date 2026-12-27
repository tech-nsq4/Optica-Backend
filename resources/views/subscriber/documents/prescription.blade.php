<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>وصفة #{{ $prescription->id }}</title>
    <style>
        body { font-family: Tahoma, Arial, sans-serif; color: #111; margin: 24px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: center; font-size: 13px; }
        th { background: #f5f5f5; }
        .meta { margin-top: 12px; font-size: 14px; line-height: 1.7; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <p class="no-print muted">اطبع الصفحة أو احفظها كـ PDF من المتصفح.</p>

    <h1>{{ $subscriber?->name ?? 'OpticFlow' }}</h1>
    <p class="muted">وصفة نظر · الفرع: {{ $branch?->name }}</p>

    <div class="meta">
        <div><strong>العميل:</strong> {{ $customer?->name ?? '—' }} @if($customer?->phone) ({{ $customer->phone }}) @endif</div>
        <div><strong>الأخصائي:</strong> {{ $examiner?->name ?? '—' }}</div>
        <div><strong>النوع:</strong> {{ $prescription->type?->value ?? $prescription->type }}</div>
        <div><strong>الحالة:</strong> {{ $prescription->status?->value ?? $prescription->status }}</div>
        <div><strong>تاريخ الفحص:</strong> {{ optional($prescription->examined_at)->format('Y-m-d H:i') ?? '—' }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th></th>
                <th>SPH</th>
                <th>CYL</th>
                <th>AXIS</th>
                <th>ADD</th>
                <th>PRISM</th>
                <th>BASE</th>
                <th>VA</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <th>OD</th>
                <td>{{ $prescription->od_sph }}</td>
                <td>{{ $prescription->od_cyl }}</td>
                <td>{{ $prescription->od_axis }}</td>
                <td>{{ $prescription->od_add }}</td>
                <td>{{ $prescription->od_prism }}</td>
                <td>{{ $prescription->od_base }}</td>
                <td>{{ $prescription->od_va }}</td>
            </tr>
            <tr>
                <th>OS</th>
                <td>{{ $prescription->os_sph }}</td>
                <td>{{ $prescription->os_cyl }}</td>
                <td>{{ $prescription->os_axis }}</td>
                <td>{{ $prescription->os_add }}</td>
                <td>{{ $prescription->os_prism }}</td>
                <td>{{ $prescription->os_base }}</td>
                <td>{{ $prescription->os_va }}</td>
            </tr>
        </tbody>
    </table>

    <div class="meta">
        <div><strong>PD far:</strong> {{ $prescription->pd_far }} · <strong>PD near:</strong> {{ $prescription->pd_near }}</div>
        @if($prescription->notes)
            <div><strong>ملاحظات:</strong> {{ $prescription->notes }}</div>
        @endif
    </div>
</body>
</html>
