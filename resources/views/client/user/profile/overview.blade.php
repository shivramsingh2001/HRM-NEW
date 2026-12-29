{{-- Employee 360 — overview KPIs (EmployeeProfileController::tabOverview) --}}
<div class="p360-kpis">
    <div class="p360-kpi">
        <div class="v">{{ $presentDays }}</div>
        <div class="l">Present · {{ $month }}</div>
    </div>
    <div class="p360-kpi">
        <div class="v">{{ $lateDays }}</div>
        <div class="l">Late days</div>
    </div>
    <div class="p360-kpi">
        <div class="v">{{ rtrim(rtrim(number_format($leaveBalance, 2), '0'), '.') }}</div>
        <div class="l">Leave balance</div>
    </div>
    <div class="p360-kpi">
        <div class="v">{{ $pending['leaves'] + $pending['regularizations'] + $pending['expenses'] }}</div>
        <div class="l" title="{{ $pending['leaves'] }} leave · {{ $pending['regularizations'] }} regularization · {{ $pending['expenses'] }} expense">Pending requests</div>
    </div>
    <div class="p360-kpi">
        <div class="v">{{ $openTasks }}</div>
        <div class="l">Open tasks</div>
    </div>
    <div class="p360-kpi">
        <div class="v">{{ $assets }}</div>
        <div class="l">Assets held</div>
    </div>
</div>
@if ($transfers->isNotEmpty())
    @php $companies = app(\App\Services\Company\EmployeeCompany::class); @endphp
    <h5 class="section-title mt-4"><i class="feather-shuffle"></i> Company history</h5>
    <table class="p360-table mb-4">
        <thead><tr><th>Transfer date</th><th>From → To</th><th>Reason</th><th>By</th><th></th></tr></thead>
        <tbody>
            @foreach ($transfers as $transfer)
                <tr>
                    <td style="white-space:nowrap">{{ $transfer->effective_date->format('d M Y') }}</td>
                    <td>{{ $companies->nameOf($transfer->from_company_id) }} → {{ $companies->nameOf($transfer->to_company_id) }}</td>
                    <td>{{ $transfer->reason ?: '—' }}</td>
                    <td>{{ $transfer->creator->name ?? '—' }}</td>
                    <td class="text-end">@if ($loop->first)<a href="#" class="p360-edit" data-p360-open="{{ route('employee.profile.form', ['id' => $encId, 'form' => 'transfer-undo', 'transfer' => $transfer->id]) }}" data-title="Undo this transfer?">Undo</a>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
