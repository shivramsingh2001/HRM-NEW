<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $settlement->voucher_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 2px; color: #0D6EFD; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 3px 6px 3px 0; vertical-align: top; }
        .lines th { background: #0D6EFD; color: #fff; text-align: left; padding: 6px; font-size: 10px; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 6px; }
        .r { text-align: right; }
        .lines th.r { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #0D6EFD; padding: 8px 6px; }
        .struck { color: #9ca3af; text-decoration: line-through; }
        .sign td { padding-top: 42px; width: 33%; text-align: center; font-size: 10px; color: #6b7280; }
        .sign span { border-top: 1px solid #9ca3af; display: block; margin: 0 12px; padding-top: 4px; }
    </style>
</head>
<body>
    @php $standing = $lines->whereNull('reversed_at'); @endphp
    <h1>Salary Payment Voucher</h1>
    <div class="muted">{{ $company->company_name ?? '' }}</div>
    <table class="meta" style="margin: 10px 0 14px;">
        <tr>
            <td class="muted" style="width:18%">Voucher no.</td><td style="width:32%"><b>{{ $settlement->voucher_number }}</b></td>
            <td class="muted" style="width:18%">Payment date</td><td>{{ $settlement->payment_date->format('d M Y') }}</td>
        </tr>
        <tr>
            <td class="muted">Mode</td><td>{{ $settlement->payment_mode }}</td>
            <td class="muted">Reference</td><td>{{ $settlement->transaction_reference ?: '-' }}</td>
        </tr>
        <tr>
            <td class="muted">Paid by</td><td>{{ $settlement->settler->name ?? '-' }}</td>
            <td class="muted">Remarks</td><td>{{ $settlement->remarks ?: '-' }}</td>
        </tr>
    </table>
    <table class="lines">
        <thead><tr><th>#</th><th>Employee</th><th>Month</th><th>Bank account</th><th>Reference</th><th class="r">Amount (₹)</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr @class(['struck' => $line->reversed_at])>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $line->employee_name }}<br><span class="muted">{{ $line->employee_code }}{{ $line->reversed_at ? ' · Reversed' : '' }}</span></td>
                    <td>{{ $line->payroll_month }}</td>
                    <td>{{ $line->account_number ?? '-' }}<br><span class="muted">{{ $line->ifsc }}</span></td>
                    <td>{{ $line->transaction_reference ?? '-' }}</td>
                    <td class="r">{{ number_format((float) $line->amount, 2) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td colspan="5" class="r">Total paid ({{ $standing->count() }})</td><td class="r">{{ number_format((float) $standing->sum('amount'), 2) }}</td></tr>
        </tbody>
    </table>
    <table class="sign"><tr><td><span>Prepared by</span></td><td><span>Checked by</span></td><td><span>Approved by</span></td></tr></table>
</body>
</html>
