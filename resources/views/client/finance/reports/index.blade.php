@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $period = $filters['period'];
    $isPeriod = $filters['basis'] === 'period';
    $limit = 100;
    $query = request()->except('page');
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Finance Reports">
        <x-slot:actions>
            @if ($canExport && $kinds)
                <a href="{{ route('finance.reports.pdf', $query + ['print' => 1]) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm"><i class="feather-printer me-1"></i> Print</a>
                <a href="{{ route('finance.reports.pdf', $query) }}" class="btn btn-light btn-sm"><i class="feather-file-text me-1"></i> PDF</a>
                <a href="{{ route('finance.reports.excel', $query) }}" class="btn btn-primary btn-sm"><i class="feather-download me-1"></i> Excel</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <x-ui.filter-card title="Filter Report" :clear-url="request()->query() ? route('finance.reports.index') : null">
            <form action="{{ route('finance.reports.index') }}" method="GET">
                <div class="filter-row">
                    <div class="filter-item">
                        <select name="period" aria-label="Period" onchange="this.form.submit()">
                            @foreach ($periods as $group => $options)
                                <optgroup label="{{ $group }}">
                                    @foreach ($options as $key => $label)<option value="{{ $key }}" @selected($period->key === $key)>{{ $label }}</option>@endforeach
                                </optgroup>
                            @endforeach
                            @if ($period->key !== 'custom' && ! collect($periods)->contains(fn ($options) => isset($options[$period->key])))
                                <option value="{{ $period->key }}" selected>{{ $period->label }}</option>
                            @endif
                            <option value="custom" @selected($period->key === 'custom')>Custom Dates</option>
                        </select>
                    </div>
                    <div class="filter-item"><input type="date" name="start_date" value="{{ $period->from->toDateString() }}" aria-label="From" onchange="this.form.period.value = 'custom'; this.form.submit()"></div>
                    <div class="filter-item"><input type="date" name="end_date" value="{{ $period->to->toDateString() }}" aria-label="To" onchange="this.form.period.value = 'custom'; this.form.submit()"></div>
                    @if (count($allowed) === 2)
                        <div class="filter-item">
                            <select name="type" aria-label="Report" onchange="this.form.submit()">
                                <option value="all">Salary + Expense</option>
                                <option value="salary" @selected($filters['type'] === 'salary')>Salary</option>
                                <option value="expense" @selected($filters['type'] === 'expense')>Expense</option>
                            </select>
                        </div>
                    @endif
                    <div class="filter-item">
                        <select name="basis" aria-label="Count by" onchange="this.form.submit()">
                            <option value="paid">By Payment Date</option>
                            <option value="period" @selected($isPeriod)>By Salary / Expense Month</option>
                        </select>
                    </div>
                </div>
                <div class="filter-row mt-2">
                    @if ($isPeriod)
                        <div class="filter-item">
                            <select name="status" aria-label="Status" onchange="this.form.submit()">
                                <option value="all">Paid + Not Paid</option>
                                <option value="paid" @selected($filters['status'] === 'paid')>Fully Paid</option>
                                <option value="due" @selected($filters['status'] === 'due')>Still to Pay</option>
                            </select>
                        </div>
                    @endif
                    @if ($branches->isNotEmpty())
                        <div class="filter-item">
                            <select name="branch_id" aria-label="Branch" onchange="this.form.submit()">
                                <option value="">All Branches</option>
                                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($filters['branch_id'] === $b->id)>{{ $b->name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="filter-item">
                        <select name="department_id" aria-label="Department" onchange="this.form.submit()">
                            <option value="">All Departments</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] === $d->id)>{{ $d->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="user_id" aria-label="Employee" onchange="this.form.submit()">
                            <option value="">All Employees</option>
                            @foreach ($employees as $e)<option value="{{ $e->id }}" @selected($filters['user_id'] === $e->id)>{{ $e->name }} ({{ $e->employee_id }})</option>@endforeach
                        </select>
                    </div>
                    @if (in_array('expense', $allowed) && $filters['type'] !== 'salary')
                        <div class="filter-item">
                            <select name="category_id" aria-label="Expense type" onchange="this.form.submit()">
                                <option value="">All Expense Types</option>
                                @foreach ($types->whereNull('parent_id') as $t)
                                    <option value="{{ $t->id }}" @selected($filters['category_id'] === $t->id)>{{ $t->name }}</option>
                                    @foreach ($types->where('parent_id', $t->id) as $c)<option value="{{ $c->id }}" @selected($filters['category_id'] === $c->id)>{{ $t->name }} › {{ $c->name }}</option>@endforeach
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </form>
        </x-ui.filter-card>

        <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));">
            @foreach (array_filter([
                ['credit-card', 'total', $isPeriod ? 'Total for the Period' : 'Total Paid'],
                in_array('salary', $kinds) ? ['users', 'salary', 'Net Salary'] : null,
                in_array('expense', $kinds) ? ['file-text', 'expense', 'Expenses'] : null,
                $isPeriod ? ['clock', 'due', 'Still to Pay'] : null,
                in_array('salary', $kinds) ? ['briefcase', 'cost', 'Company Cost'] : null,
            ]) as [$icon, $key, $label])
                <div class="stats-card">
                    <div class="stats-icon-wrapper"><i class="feather-{{ $icon }}"></i></div>
                    <div class="stats-content"><div class="stats-amount-main">{{ $money($totals[$key]) }}</div><div class="stats-label">{{ $label }}</div></div>
                </div>
            @endforeach
        </div>
        <div class="fin-sub mb-3">{{ $period->label }} · @include('client.finance.reports._notes')</div>

        @if ($sections['months']['rows'] === [])
            <div class="card"><div class="card-body"><x-ui.empty-state icon="bar-chart-2" title="Nothing in this period" subtitle="Choose another period or clear the filters." /></div></div>
        @else
            @foreach ($sections as $section)
                <div class="card stretch stretch-full"><div class="card-body p-0">
                    <h6 class="px-3 pt-3">{{ $section['title'] }}</h6>
                    <x-ui.data-table class="fin-table">
                        <thead><tr><th>{{ $section['first'] }}</th>@foreach ($section['columns'] as $heading)<th class="fin-num">{{ $heading }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach (array_slice($section['rows'], 0, $limit) as $row)
                                <tr><td><div class="fin-name">{{ $row['label'] }}</div>@if ($row['sub'] !== '')<div class="fin-sub">{{ $row['sub'] }}</div>@endif</td>
                                    @foreach ($section['columns'] as $key => $heading)<td class="fin-num">{{ $money($row[$key]) }}</td>@endforeach</tr>
                            @endforeach
                            <tr class="fw-bold"><td>Total</td>@foreach ($section['columns'] as $key => $heading)<td class="fin-num">{{ $money($section['totals'][$key]) }}</td>@endforeach</tr>
                        </tbody>
                    </x-ui.data-table>
                    @if (count($section['rows']) > $limit)
                        <div class="fin-sub px-3 pb-3">First {{ $limit }} of {{ count($section['rows']) }}. The Excel file has all of them; the total counts all.</div>
                    @endif
                </div></div>
            @endforeach
        @endif
    </div>
@endsection
