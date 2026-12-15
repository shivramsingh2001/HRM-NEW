@php
    $company = $data['company'];
    $rows = $data['rows'];
    $avg = $data['average'];
    $latest = $data['latest'];
    $th = 'padding:8px 6px;font-size:11px;font-weight:600;color:#475569;text-transform:uppercase;letter-spacing:.3px;border-bottom:2px solid #e2e8f0;text-align:center;';
    $td = 'padding:8px 6px;font-size:13px;border-bottom:1px solid #e2e8f0;text-align:center;';
    $cols = [
        'present' => ['Present', '#15803d'],
        'half_day' => ['Half day', '#b45309'],
        'on_leave' => ['On leave', '#7c3aed'],
        'week_off' => ['Week off', '#64748b'],
        'holiday' => ['Holiday', '#0D6EFD'],
        'absent' => ['Absent', '#dc2626'],
    ];
    $listTh = 'padding:6px 8px;font-size:11px;font-weight:600;color:#475569;text-align:left;border-bottom:1px solid #e2e8f0;';
    $listTd = 'padding:6px 8px;font-size:12.5px;border-bottom:1px solid #f1f5f9;text-align:left;';
    $time = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('h:i A') : '—';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Attendance Summary - {{ $company['name'] }}</title>
</head>
<body style="margin:0;padding:24px 8px;background:#EFF6FF;font-family:'Segoe UI',Tahoma,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:720px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;">
    {{-- Header --}}
    <tr>
        <td style="background:#0D6EFD;color:#ffffff;padding:18px 24px;border-radius:10px 10px 0 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    @if ($company['logo'])
                        <td width="56" style="padding-right:12px;vertical-align:middle;">
                            <img src="{{ $company['logo'] }}" alt="{{ $company['name'] }}" width="48" style="display:block;max-width:48px;max-height:48px;background:#ffffff;border-radius:6px;padding:3px;">
                        </td>
                    @endif
                    <td style="vertical-align:middle;color:#ffffff;">
                        <div style="font-size:12px;opacity:.85;">{{ $company['name'] }}</div>
                        <div style="font-size:18px;font-weight:600;margin-top:2px;">Daily Attendance Summary</div>
                        <div style="font-size:12.5px;opacity:.9;margin-top:2px;">{{ $data['period']['label'] }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- 7-day table --}}
    <tr>
        <td style="padding:20px 16px 8px;">
            <div style="font-size:14px;font-weight:600;margin:0 8px 10px;">Last {{ count($rows) }} days</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                <tr>
                    <th style="{{ $th }}text-align:left;">Date</th>
                    <th style="{{ $th }}">Total employees</th>
                    @foreach ($cols as [$label, $color])
                        <th style="{{ $th }}">{{ $label }}</th>
                    @endforeach
                </tr>
                @foreach ($rows as $r)
                    @php
                        $bg = $r['holiday_name'] ? '#EFF6FF' : ($r['mostly_off'] ? '#f8fafc' : '#ffffff');
                        $muted = $r['mostly_off'] && ! $r['holiday_name'] ? 'color:#64748b;' : '';
                    @endphp
                    <tr style="background:{{ $bg }};">
                        <td style="{{ $td }}text-align:left;white-space:nowrap;{{ $muted }}">
                            <div style="font-weight:600;">{{ $r['label'] }} <span style="font-weight:400;color:#64748b;">({{ $r['weekday'] }})</span></div>
                            @if ($r['holiday_name'])
                                <div style="font-size:11.5px;color:#0D6EFD;">{{ $r['holiday_name'] }}</div>
                            @endif
                        </td>
                        <td style="{{ $td }}font-weight:600;{{ $muted }}">{{ $r['total'] }}</td>
                        @foreach ($cols as $key => [$label, $color])
                            <td style="{{ $td }}{{ $r[$key] ? 'color:'.$color.';font-weight:600;' : 'color:#cbd5e1;' }}">{{ $r[$key] }}</td>
                        @endforeach
                    </tr>
                @endforeach
                @if (count($rows) > 1)
                    <tr style="background:#f1f5f9;">
                        <td style="{{ $td }}text-align:left;font-weight:700;border-bottom:none;">{{ count($rows) }}-day average</td>
                        <td style="{{ $td }}font-weight:700;border-bottom:none;">{{ $avg['total'] }}</td>
                        @foreach ($cols as $key => [$label, $color])
                            <td style="{{ $td }}font-weight:700;border-bottom:none;">
                                {{ $avg[$key] }}@if ($key === 'present')<div style="font-size:11px;font-weight:600;color:#15803d;">{{ $avg['present_rate'] }}%</div>@endif
                            </td>
                        @endforeach
                    </tr>
                @endif
            </table>
            <div style="font-size:11px;color:#64748b;margin:8px 8px 0;">
                Present % = (present + ½ half day) ÷ (total − week off − holiday). Total employees is counted per day (from each employee's joining date).
            </div>
        </td>
    </tr>

    @if ($latest)
        {{-- Absent list (latest day) --}}
        @if (isset($latest['absent']) && count($latest['absent']))
            <tr>
                <td style="padding:18px 24px 4px;">
                    <div style="font-size:14px;font-weight:600;margin-bottom:8px;">Absent on {{ $latest['label'] }}
                        <span style="color:#dc2626;">({{ count($latest['absent']) + $latest['absent_more'] }})</span></div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;">
                        <tr><th style="{{ $listTh }}">Employee</th><th style="{{ $listTh }}">Employee ID</th><th style="{{ $listTh }}">Department</th></tr>
                        @foreach ($latest['absent'] as $p)
                            <tr>
                                <td style="{{ $listTd }}">{{ $p->name }}</td>
                                <td style="{{ $listTd }}color:#64748b;">{{ $p->employee_id ?: '—' }}</td>
                                <td style="{{ $listTd }}color:#64748b;">{{ $p->department ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </table>
                    @if ($latest['absent_more'] > 0)
                        <div style="font-size:12px;color:#64748b;margin-top:6px;">…and {{ $latest['absent_more'] }} more – see the full list in HRM.</div>
                    @endif
                </td>
            </tr>
        @endif

        {{-- Exceptions (latest day) --}}
        @if (isset($latest['exceptions']))
            @php
                $ex = $latest['exceptions'];
                $exBlocks = [
                    'late' => ['Late arrivals', '#b45309', fn ($p) => $time($p->clock_in).' · '.$p->late_minutes.' min late'],
                    'early' => ['Left early', '#b45309', fn ($p) => $time($p->clock_out).' · '.$p->early_departure_minutes.' min early'],
                    'no_clock_out' => ['Did not clock out', '#dc2626', fn ($p) => 'In at '.$time($p->clock_in)],
                ];
            @endphp
            <tr>
                <td style="padding:18px 24px 4px;">
                    <div style="font-size:14px;font-weight:600;margin-bottom:8px;">Exceptions on {{ $latest['label'] }}</div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        <tr>
                            @foreach ($exBlocks as $key => [$label, $color])
                                <td width="33%" style="padding:10px;border:1px solid #e2e8f0;border-radius:8px;text-align:center;">
                                    <div style="font-size:20px;font-weight:700;color:{{ $ex[$key]['count'] ? $color : '#94a3b8' }};">{{ $ex[$key]['count'] }}</div>
                                    <div style="font-size:11.5px;color:#64748b;">{{ $label }}</div>
                                </td>
                            @endforeach
                        </tr>
                    </table>
                    @foreach ($exBlocks as $key => [$label, $color, $detail])
                        @if ($ex[$key]['count'])
                            <div style="font-size:12.5px;font-weight:600;margin:12px 0 4px;">{{ $label }}</div>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                                @foreach ($ex[$key]['list'] as $p)
                                    <tr>
                                        <td style="{{ $listTd }}">{{ $p->name }} <span style="color:#94a3b8;">{{ $p->employee_id }}</span></td>
                                        <td style="{{ $listTd }}color:#64748b;">{{ $p->department ?: '—' }}</td>
                                        <td style="{{ $listTd }}text-align:right;white-space:nowrap;">{{ $detail($p) }}</td>
                                    </tr>
                                @endforeach
                            </table>
                            @if ($ex[$key]['count'] > count($ex[$key]['list']))
                                <div style="font-size:11.5px;color:#64748b;margin-top:4px;">…and {{ $ex[$key]['count'] - count($ex[$key]['list']) }} more</div>
                            @endif
                        @endif
                    @endforeach
                </td>
            </tr>
        @endif

        {{-- Branch split (latest day, 2+ branches only) --}}
        @if (! empty($latest['branches']))
            <tr>
                <td style="padding:18px 16px 4px;">
                    <div style="font-size:14px;font-weight:600;margin:0 8px 8px;">Branch-wise on {{ $latest['label'] }}</div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                        <tr>
                            <th style="{{ $th }}text-align:left;">Branch</th>
                            <th style="{{ $th }}">Total</th>
                            @foreach ($cols as [$label, $color])
                                <th style="{{ $th }}">{{ $label }}</th>
                            @endforeach
                        </tr>
                        @foreach ($latest['branches'] as $b)
                            <tr>
                                <td style="{{ $td }}text-align:left;">{{ $b['branch'] }}</td>
                                <td style="{{ $td }}font-weight:600;">{{ $b['total'] }}</td>
                                @foreach ($cols as $key => [$label, $color])
                                    <td style="{{ $td }}{{ $b[$key] ? 'color:'.$color.';' : 'color:#cbd5e1;' }}">{{ $b[$key] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        @endif
    @endif

    {{-- Button --}}
    <tr>
        <td style="padding:22px 24px;" align="center">
            <a href="{{ $data['dashboard_url'] }}" style="display:inline-block;background:#0D6EFD;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:10px 22px;border-radius:6px;">Open Attendance Dashboard</a>
        </td>
    </tr>

    {{-- Footer --}}
    <tr>
        <td style="padding:14px 24px;border-top:1px solid #e2e8f0;font-size:11.5px;color:#64748b;line-height:1.5;">
            You receive this because daily summary emails are on for {{ $company['name'] }}.
            To turn them off or change recipients: HRM → Basic Setup → Daily Summary Email.
            Replies to this email go to {{ $company['email'] ?: 'your company' }}.
        </td>
    </tr>
</table>
</body>
</html>
