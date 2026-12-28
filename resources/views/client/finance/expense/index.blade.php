@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $monthName = fn ($m) => \Carbon\Carbon::createFromFormat('!Y-m', $m)->format('M Y');
    $status = request('status', 'open');
    $isFiltered = request()->hasAny(['search', 'month', 'status', 'assigned_to']);
    $icons = ['in_review' => 'search', 'on_hold' => 'pause-circle', 'ready' => 'check-circle', 'settled' => 'credit-card'];
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Expense Check">
        <x-slot:actions>
            @if ($canSettle)
                <a href="{{ route('finance.expense-vouchers.index') }}" class="btn btn-light btn-sm"><i class="feather-file-text me-1"></i> Vouchers</a>
                <a href="{{ route('finance.expense.pay') }}" class="btn btn-primary btn-sm"><i class="feather-credit-card me-1"></i> Pay Expenses</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if (! $startMonth)
            <div class="alert alert-warning">Finance has not started yet. An admin has to set the Start Month in Finance Team → Finance Settings. Until then expenses are paid as before.</div>
        @endif

        <div class="stats-grid fin-stats">
            @foreach ($totals as $key => $total)
                <a class="stats-card" href="{{ route('finance.expense.index', array_filter(['month' => request('month'), 'status' => $key])) }}">
                    <div class="stats-icon-wrapper"><i class="feather-{{ $icons[$key] }}"></i></div>
                    <div class="stats-content">
                        <div class="stats-amount-main">₹{{ number_format($total['amount'], 0) }}</div>
                        <div class="stats-label">{{ \App\Models\FinanceReview::LABELS[$key] }} · {{ $total['count'] }}</div>
                    </div>
                </a>
            @endforeach
        </div>

        <x-ui.filter-card title="Filter Expenses" :clear-url="$isFiltered ? route('finance.expense.index') : null">
            <form action="{{ route('finance.expense.index') }}" method="GET">
                <div class="filter-row">
                    <div class="filter-item search">
                        <div class="search-wrapper"><i class="feather-search"></i>
                            <input type="text" name="search" placeholder="Search employee, expense or claim no.…" value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="filter-item">
                        <select name="month" aria-label="Approved in" onchange="this.form.submit()">
                            <option value="">Approved Any Month</option>
                            @foreach ($months as $m)
                                <option value="{{ $m }}" @selected(request('month') === $m)>Approved {{ $monthName($m) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="status" aria-label="Status" onchange="this.form.submit()">
                            <option value="open" @selected($status === 'open')>Not Paid Yet</option>
                            @foreach (array_keys($totals) as $key)
                                <option value="{{ $key }}" @selected($status === $key)>{{ \App\Models\FinanceReview::LABELS[$key] }}</option>
                            @endforeach
                            <option value="all" @selected($status === 'all')>All Status</option>
                        </select>
                    </div>
                    @if ($canAssign)
                        <div class="filter-item">
                            <select name="assigned_to" aria-label="Assigned to" onchange="this.form.submit()">
                                <option value="">Assigned to Anyone</option>
                                <option value="none" @selected(request('assigned_to') === 'none')>Not Assigned</option>
                                @foreach ($assignees as $a)
                                    <option value="{{ $a->id }}" @selected(request('assigned_to') === (string) $a->id)>{{ $a->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </form>
        </x-ui.filter-card>

        <div class="card stretch stretch-full">
            <div class="card-body p-0">
                @include('client.finance.partials.review-toolbar', ['prefix' => 'finance.expense.'])
                <x-ui.data-table class="fin-table">
                    <thead>
                        <tr>
                            <th style="width:1%;"><input type="checkbox" class="js-fin-all" aria-label="Select all on this page"></th>
                            <th>Employee</th>
                            <th>Expense</th>
                            <th>Type</th>
                            <th class="fin-num">Amount</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                            <th class="text-center" style="width:1%;">View</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reviews as $review)
                            @php $expense = $review->expense; @endphp
                            <tr>
                                <td><input type="checkbox" class="js-fin-row" value="{{ $review->id }}" data-amount="{{ $expense->remaining_amount ?? $review->amount }}"
                                        aria-label="Select {{ $expense->expense_number ?? 'expense' }}" @disabled($review->status === 'settled')></td>
                                <td>
                                    <div class="fin-name">{{ $review->employee->name ?? '—' }}</div>
                                    <div class="fin-sub">{{ $review->employee->employee_id ?? '' }}{{ (int) $review->user_id === (int) auth()->id() ? ' · Your own expense' : '' }}</div>
                                </td>
                                <td class="text-nowrap">{{ $expense->expense_number ?? '—' }}
                                    <div class="fin-sub">{{ $expense?->group ? $expense->group->group_number.' · ' : '' }}{{ $expense?->date ? \Carbon\Carbon::parse($expense->date)->format('d M Y') : '' }}</div></td>
                                <td>{{ $expense?->typeLabel() }}<div class="fin-sub">{{ $expense?->is_direct_payment ? 'Direct payment' : ucfirst((string) $expense?->requirement_type) }}</div></td>
                                <td class="fin-num">₹{{ number_format((float) $review->amount, 2) }}
                                    @if ($review->status !== 'settled' && $expense && (float) $expense->paid_amount > 0)
                                        <div class="fin-sub">₹{{ number_format((float) $expense->paid_amount, 2) }} paid</div>
                                    @endif</td>
                                <td>
                                    <span class="fin-badge fin-{{ $review->status }}">{{ $review->label() }}</span>
                                    @if ($review->hold_reason)
                                        <div class="fin-sub" style="max-width:240px;">{{ $review->hold_reason }}</div>
                                    @elseif ($review->status !== 'settled' && $expense?->isRoutedThroughPayroll())
                                        <div class="fin-sub">With {{ $expense->payroll_target_month }} salary</div>
                                    @endif
                                </td>
                                <td>{{ $review->assignee->name ?? '—' }}
                                    @if ($review->verifier)<div class="fin-sub">Verified by {{ $review->verifier->name }}</div>@endif</td>
                                <td class="text-center"><a href="{{ route('finance.expense.show', $review->id) }}" class="action-btn" title="View"><i class="feather-eye"></i></a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <x-ui.empty-state icon="credit-card" title="No expenses here"
                                        :subtitle="$isFiltered ? 'Try changing or clearing the filters.' : 'Advances and reimbursements appear here after they are approved.'" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </x-ui.data-table>
            </div>
            <x-ui.pagination-footer :paginator="$reviews" label="expenses" />
        </div>
    </div>
@endsection

@section('create-modal')
    @include('client.finance.partials.reason-modal')
@endsection

@section('script-area')
    @include('client.finance.partials.scripts')
@endsection
