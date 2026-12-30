@php
    $signed = fn ($value): string => $value === null ? '—' : ((float) $value > 0 ? '+' : '').$value;
@endphp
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
    </style>
</head>
<body>
    <h1>{{ $subscriber?->name ?? 'OpticFlow' }}</h1>
    <p class="muted">وصفة نظر · الفرع: {{ $branch?->name }}</p>

    <div class="meta">
        <div><strong>العميل:</strong> {{ $customer?->name ?? '—' }} @if($customer?->phone) ({{ $customer->phone }}) @endif</div>
        <div><strong>الأخصائي:</strong> {{ $examiner?->name ?? '—' }}</div>
        <div><strong>النوع:</strong> {{ $prescription->type?->labelAr() ?? '—' }}</div>
        <div><strong>الحالة:</strong> {{ $prescription->status?->labelAr() ?? '—' }}</div>
        <div><strong>تاريخ الفحص:</strong> {{ $examinedOn ?? '—' }}</div>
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
                <td dir="ltr">{{ $signed($prescription->od_sph) }}</td>
                <td dir="ltr">{{ $signed($prescription->od_cyl) }}</td>
                <td>{{ $prescription->od_axis ?? '—' }}</td>
                <td dir="ltr">{{ $signed($prescription->od_add) }}</td>
                <td dir="ltr">{{ $prescription->od_prism ?? '—' }}</td>
                <td dir="ltr">{{ $prescription->od_base ?? '—' }}</td>
                <td dir="ltr">{{ $prescription->od_va ?? '—' }}</td>
            </tr>
            <tr>
                <th>OS</th>
                <td dir="ltr">{{ $signed($prescription->os_sph) }}</td>
                <td dir="ltr">{{ $signed($prescription->os_cyl) }}</td>
                <td>{{ $prescription->os_axis ?? '—' }}</td>
                <td dir="ltr">{{ $signed($prescription->os_add) }}</td>
                <td dir="ltr">{{ $prescription->os_prism ?? '—' }}</td>
                <td dir="ltr">{{ $prescription->os_base ?? '—' }}</td>
                <td dir="ltr">{{ $prescription->os_va ?? '—' }}</td>
            </tr>
        </tbody>
    </table>

    <div class="meta">
        <div><strong>PD بعيد:</strong> {{ $prescription->pd_far ?? '—' }} · <strong>PD قريب:</strong> {{ $prescription->pd_near ?? '—' }}</div>
        @if($prescription->pd_od !== null || $prescription->pd_os !== null)
            <div><strong>PD يمين:</strong> {{ $prescription->pd_od ?? '—' }} · <strong>PD يسار:</strong> {{ $prescription->pd_os ?? '—' }}</div>
        @endif
        @if($prescription->notes)
            <div><strong>ملاحظات:</strong> {{ $prescription->notes }}</div>
        @endif
    </div>
</body>
</html>
