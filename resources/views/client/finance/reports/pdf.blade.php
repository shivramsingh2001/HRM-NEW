<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Finance Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0 0 2px; color: #0D6EFD; }
        h2 { font-size: 12px; margin: 16px 0 6px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0D6EFD; color: #fff; text-align: left; padding: 5px 6px; font-size: 9px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; }
        .r, th.r { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #0D6EFD; }
    </style>
</head>
<body>
    @php $limit = 500; @endphp
    <h1>{{ ['all' => 'Finance Report', 'salary' => 'Salary Report', 'expense' => 'Expense Report'][$filters['type']] }}</h1>
    <div><b>{{ $company->company_name ?? '' }}</b> · {{ $filters['period']->label }}</div>
    <div class="muted">@include('client.finance.reports._notes') Amounts in ₹. Made on {{ now()->format('d M Y h:i A') }}.</div>
    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table>
            <thead><tr><th>{{ $section['first'] }}</th>@foreach ($section['columns'] as $heading)<th class="r">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach (array_slice($section['rows'], 0, $limit) as $row)
                    <tr><td>{{ $row['label'] }}@if ($row['sub'] !== '') <span class="muted">({{ $row['sub'] }})</span>@endif</td>
                        @foreach ($section['columns'] as $key => $heading)<td class="r">{{ number_format($row[$key], 2) }}</td>@endforeach</tr>
                @endforeach
                <tr class="total"><td>Total</td>@foreach ($section['columns'] as $key => $heading)<td class="r">{{ number_format($section['totals'][$key], 2) }}</td>@endforeach</tr>
            </tbody>
        </table>
        @if (count($section['rows']) > $limit)<div class="muted">First {{ $limit }} of {{ count($section['rows']) }}; the Excel file has all of them.</div>@endif
    @endforeach
</body>
</html>
