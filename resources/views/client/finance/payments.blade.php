@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $f = fn ($key) => is_string($filters[$key] ?? null) ? $filters[$key] : '';
    $both = count($kinds) === 2;
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Payment History">
        <x-slot:actions>
            @if ($canExport)
                <a href="{{ route('finance.payments.csv', request()->except('page')) }}" class="btn btn-light btn-sm"><i class="feather-download me-1"></i> Export CSV</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <div class="stats-grid fin-stats">
            @foreach (array_filter([
                ['credit-card', $totals['total'], 'Total Paid'],
                in_array('salary', $kinds) ? ['users', $totals['salary'], 'Salaries'] : null,
                in_array('expense', $kinds) ? ['file-text', $totals['expense'], 'Expenses'] : null,
                ['rotate-ccw', $totals['reversed'], 'Reversed (not in total)'],
            ]) as [$icon, $amount, $label])
                <div class="stats-card">
                    <div class="stats-icon-wrapper"><i class="feather-{{ $icon }}"></i></div>
                    <div class="stats-content"><div class="stats-amount-main">{{ $money($amount) }}</div><div class="stats-label">{{ $label }}</div></div>
                </div>
            @endforeach
        </div>
        @if ($totals['with_salary'] > 0)
            <div class="alert alert-info">{{ $money($totals['with_salary']) }} of reimbursements was paid with the salary. It is already inside the salary amounts, so it is not added again.</div>
        @endif

        <x-ui.filter-card title="Filter Payments" :clear-url="request()->hasAny(['from', 'to', 'kind', 'state', 'mode', 'search']) ? route('finance.payments.index') : null">
            <form action="{{ route('finance.payments.index') }}" method="GET">
                <div class="filter-row">
                    <div class="filter-item search">
                        <div class="search-wrapper"><i class="feather-search"></i>
                            <input type="text" name="search" placeholder="Search employee, voucher, reference…" value="{{ $f('search') }}">
                        </div>
                    </div>
                    <div class="filter-item"><input type="date" name="from" value="{{ $from }}" aria-label="Paid from" onchange="this.form.submit()"></div>
                    <div class="filter-item"><input type="date" name="to" value="{{ $to }}" aria-label="Paid to" onchange="this.form.submit()"></div>
                    @if ($both)
                        <div class="filter-item">
                            <select name="kind" aria-label="Type" onchange="this.form.submit()">
                                <option value="">Salary + Expense</option>
                                <option value="salary" @selected($f('kind') === 'salary')>Salary</option>
                                <option value="expense" @selected($f('kind') === 'expense')>Expense</option>
                            </select>
                        </div>
                    @endif
                    <div class="filter-item">
                        <select name="state" aria-label="Status" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="paid" @selected($f('state') === 'paid')>Paid</option>
                            <option value="reversed" @selected($f('state') === 'reversed')>Reversed</option>
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="mode" aria-label="Payment mode" onchange="this.form.submit()">
                            <option value="">All Modes</option>
                            @foreach ([...\App\Services\Payroll\SalaryPaymentService::MODES, 'With Salary'] as $mode)
                                <option value="{{ $mode }}" @selected($f('mode') === $mode)>{{ $mode }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </x-ui.filter-card>

        <div class="card stretch stretch-full">
            <div class="card-body p-0">
                <x-ui.data-table class="fin-table">
                    <thead>
                        <tr><th>Paid On</th><th>Employee</th><th>Paid For</th><th>Voucher</th><th>Mode</th><th class="fin-num">Amount</th><th>Paid By</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->pay_date)->format('d M Y') }}</td>
                                <td><div class="fin-name">{{ $r->employee_name ?? '—' }}</div><div class="fin-sub">{{ $r->employee_code }}</div></td>
                                <td class="text-nowrap">{{ ucfirst($r->kind) }}
                                    <div class="fin-sub">{{ $r->kind === 'salary' ? \Carbon\Carbon::createFromFormat('!Y-m', $r->subject)->format('M Y') : $r->subject }}</div></td>
                                <td class="text-nowrap">
                                    @if ($r->voucher && $canSettle)
                                        <a href="{{ route($r->kind === 'salary' ? 'finance.vouchers.show' : 'finance.expense-vouchers.show', $r->voucher_id) }}">{{ $r->voucher }}</a>
                                    @else
                                        {{ $r->voucher ?? '—' }}
                                    @endif
                                </td>
                                <td>{{ $r->mode ?: '—' }}<div class="fin-sub">{{ $r->reference ?: ($r->mode === 'Cash' ? '' : 'No reference') }}</div></td>
                                <td @class(['fin-num', 'fin-struck' => $r->state === 'reversed'])>{{ $money($r->amount) }}</td>
                                <td>{{ $r->by_hr ? 'HR' : ($r->paid_by_name ?? '—') }}</td>
                                <td>
                                    @if ($r->state === 'reversed')
                                        <span class="fin-badge fin-reversed">Reversed</span>
                                        <div class="fin-sub" style="max-width:220px;">{{ $r->reversed_at ? \Carbon\Carbon::parse($r->reversed_at)->format('d M Y').' · ' : '' }}{{ $r->reversed_by_name ?? '—' }}{{ $r->reversal_reason ? ' · '.$r->reversal_reason : '' }}</div>
                                    @else
                                        <span class="fin-badge fin-settled">Paid</span>
                                        @if ($r->in_salary)<div class="fin-sub">Included in salary</div>@endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-ui.empty-state icon="credit-card" title="No payments found" subtitle="Try other dates or clear the filters." /></td></tr>
                        @endforelse
                    </tbody>
                </x-ui.data-table>
            </div>
            <x-ui.pagination-footer :paginator="$rows" label="payments" />
        </div>
    </div>
@endsection
