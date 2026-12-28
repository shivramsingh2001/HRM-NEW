@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $money = fn ($v) => '₹'.number_format((float) $v, 0);
    $icons = ['in_review' => 'search', 'on_hold' => 'pause-circle', 'ready' => 'check-circle'];
    $hasPaid = $trend && collect($trend)->sum(fn ($m) => $m['salary'] + $m['expense']) > 0;
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Finance Dashboard">
        <x-slot:actions>
            @if ($paid)
                <a href="{{ route('finance.payments.index') }}" class="btn btn-light btn-sm"><i class="feather-list me-1"></i> Payment History</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if (! $startMonth)
            <div class="alert alert-warning">Finance has not started yet. An admin has to set the Start Month in Finance Team → Finance Settings.</div>
        @endif

        @foreach ($queues as $kind => $totals)
            <h6 class="mt-1">{{ $kind === 'salary' ? 'Salaries' : 'Expenses' }}</h6>
            <div class="stats-grid fin-stats">
                @foreach ($icons as $key => $icon)
                    <a class="stats-card" href="{{ route("finance.{$kind}.index", ['status' => $key]) }}">
                        <div class="stats-icon-wrapper"><i class="feather-{{ $icon }}"></i></div>
                        <div class="stats-content">
                            <div class="stats-amount-main">{{ $money($totals[$key]['amount']) }}</div>
                            <div class="stats-label">{{ \App\Models\FinanceReview::LABELS[$key] }} · {{ $totals[$key]['count'] }}</div>
                        </div>
                    </a>
                @endforeach
                @if ($paid)
                    <a class="stats-card" href="{{ route('finance.payments.index', ['kind' => $kind]) }}">
                        <div class="stats-icon-wrapper"><i class="feather-credit-card"></i></div>
                        <div class="stats-content">
                            <div class="stats-amount-main">{{ $money($paid[$kind]) }}</div>
                            <div class="stats-label">Paid in {{ now()->format('F') }}</div>
                        </div>
                    </a>
                @endif
            </div>
        @endforeach

        @if ($trend)
            <div class="card stretch stretch-full"><div class="card-body">
                <h6 class="mb-0">Paid in the Last 6 Months</h6>
                <div class="fin-sub">By payment date, without reversed payments. Reimbursements paid with the salary are part of the salary.</div>
                @if ($hasPaid)
                    <div id="finTrend" style="min-height:280px;" role="img" aria-label="Amount paid per month; the same numbers are in the table below"></div>
                    <details>
                        <summary class="fin-sub">Show as table</summary>
                        <x-ui.data-table class="fin-table">
                            <thead><tr><th>Month</th>@foreach (array_keys($queues) as $kind)<th class="fin-num">{{ $kind === 'salary' ? 'Salaries' : 'Expenses' }}</th>@endforeach<th class="fin-num">Total</th></tr></thead>
                            <tbody>
                                @foreach ($trend as $m)
                                    <tr><td>{{ $m['label'] }}</td>@foreach (array_keys($queues) as $kind)<td class="fin-num">₹{{ number_format($m[$kind], 2) }}</td>@endforeach<td class="fin-num">₹{{ number_format($m['salary'] + $m['expense'], 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </x-ui.data-table>
                    </details>
                @else
                    <x-ui.empty-state icon="bar-chart-2" title="Nothing paid in these months" subtitle="Payments appear here once salaries or expenses are paid." />
                @endif
            </div></div>
        @endif

        <div class="row mt-3">
            <div class="{{ $workload !== null ? 'col-lg-7' : 'col-12' }} mb-3">
                <div class="card stretch stretch-full h-100"><div class="card-body p-0">
                    <h6 class="px-3 pt-3">Waiting the Longest</h6>
                    <x-ui.data-table class="fin-table">
                        <thead><tr><th>Employee</th><th class="fin-num">Amount</th><th>Status</th><th>With</th><th class="fin-num">Waiting</th></tr></thead>
                        <tbody>
                            @forelse ($waiting as $review)
                                @php $days = $review->since ? (int) $review->since->startOfDay()->diffInDays(now()->startOfDay()) : 0; @endphp
                                <tr>
                                    <td><a class="fin-name" href="{{ route("finance.{$review->subject_type}.show", $review->id) }}">{{ $review->employee->name ?? '—' }}</a><div class="fin-sub">{{ ucfirst($review->subject_type) }}</div></td>
                                    <td class="fin-num">₹{{ number_format((float) $review->amount, 2) }}</td>
                                    <td><span class="fin-badge fin-{{ $review->status }}">{{ $review->label() }}</span></td>
                                    <td>{{ $review->assignee->name ?? 'Not assigned' }}</td>
                                    <td class="fin-num">{{ $days === 0 ? 'Today' : $days.' '.\Illuminate\Support\Str::plural('day', $days) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-ui.empty-state icon="check-circle" title="Nothing is waiting" subtitle="Everything sent to Finance has been paid." /></td></tr>
                            @endforelse
                        </tbody>
                    </x-ui.data-table>
                </div></div>
            </div>
            @if ($workload !== null)
                <div class="col-lg-5 mb-3">
                    <div class="card stretch stretch-full h-100"><div class="card-body p-0">
                        <h6 class="px-3 pt-3">Who Has the Work</h6>
                        <x-ui.data-table class="fin-table">
                            <thead><tr><th>Person</th><th class="fin-num">Review</th><th class="fin-num">Hold</th><th class="fin-num">Ready</th><th class="fin-num">Total</th></tr></thead>
                            <tbody>
                                @forelse ($workload as $w)
                                    <tr><td>{{ $w['name'] ?? 'Not assigned' }}</td><td class="fin-num">{{ $w['in_review'] }}</td><td class="fin-num">{{ $w['on_hold'] }}</td><td class="fin-num">{{ $w['ready'] }}</td><td class="fin-num"><b>{{ $w['total'] }}</b></td></tr>
                                @empty
                                    <tr><td colspan="5"><x-ui.empty-state icon="users" title="No open work" subtitle="Assigned salaries and expenses are counted here." /></td></tr>
                                @endforelse
                            </tbody>
                        </x-ui.data-table>
                    </div></div>
                </div>
            @endif
        </div>
    </div>
@endsection

@section('script-area')
    @if ($hasPaid)
        <script>
            (function () {
                const trend = @json($trend), kinds = @json(array_keys($queues));
                const look = { salary: { name: 'Salaries', color: '#0D6EFD' }, expense: { name: 'Expenses', color: '#eb6834' } };
                const full = v => '₹' + Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 });
                const short = v => v >= 1e7 ? '₹' + +(v / 1e7).toFixed(1) + ' Cr' : v >= 1e5 ? '₹' + +(v / 1e5).toFixed(1) + ' L' : v >= 1e3 ? '₹' + +(v / 1e3).toFixed(1) + 'K' : '₹' + Math.round(v);
                new ApexCharts(document.getElementById('finTrend'), {
                    chart: { type: 'bar', height: 280, stacked: true, toolbar: { show: false }, fontFamily: 'inherit', animations: { enabled: false } },
                    series: kinds.map(k => ({ name: look[k].name, data: trend.map(m => m[k]) })),
                    colors: kinds.map(k => look[k].color),
                    plotOptions: { bar: { columnWidth: '24px', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                    stroke: { show: true, width: 2, colors: ['#fff'] },
                    fill: { opacity: 1 },
                    dataLabels: { enabled: false },
                    legend: { show: kinds.length > 1, position: 'top', horizontalAlign: 'left', labels: { colors: '#334155' } },
                    grid: { borderColor: '#e5e7eb' },
                    xaxis: { categories: trend.map(m => m.label), axisTicks: { show: false }, labels: { style: { colors: '#64748b' } } },
                    yaxis: { labels: { formatter: short, style: { colors: '#64748b' } } },
                    tooltip: { shared: true, intersect: false, y: { formatter: full } },
                }).render();
            })();
        </script>
    @endif
@endsection
