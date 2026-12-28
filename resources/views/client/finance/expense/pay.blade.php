@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php $modes = \App\Http\Requests\Finance\StoreExpensePaymentRequest::MODES; @endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Pay Expenses">
        <x-slot:actions>
            <a href="{{ route('finance.expense-vouchers.index') }}" class="btn btn-light btn-sm"><i class="feather-file-text me-1"></i> Vouchers</a>
            @if ($canDirect)
                <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#finDirectModal"><i class="feather-user me-1"></i> Direct Payment</button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <x-ui.filter-card title="Filter Expenses" :clear-url="request('user_id') ? route('finance.expense.pay') : null">
            <form action="{{ route('finance.expense.pay') }}" method="GET">
                <div class="filter-row">
                    <div class="filter-item">
                        <select name="user_id" aria-label="Employee" onchange="this.form.submit()">
                            <option value="">All Employees</option>
                            @foreach ($people as $p)
                                <option value="{{ $p->id }}" @selected(request('user_id') === (string) $p->id)>{{ $p->name }} ({{ $p->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </x-ui.filter-card>

        @if ($reviews->isEmpty())
            <div class="card stretch stretch-full"><div class="card-body">
                <x-ui.empty-state icon="credit-card" title="Nothing is ready to pay" subtitle="Expenses appear here after they are verified in Expense Check." />
            </div></div>
        @else
            @if ($readyCount > $reviews->count())
                <div class="alert alert-info">Showing the first {{ $reviews->count() }} of {{ $readyCount }} expenses. Pay these first; the rest appear next.</div>
            @endif
            <form id="finPayForm">
                <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                <div class="card stretch stretch-full"><div class="card-body"><div class="row">
                    @include('client.finance.partials.expense-payment-fields', ['uid' => 'finPay'])
                </div></div></div>

                <div class="card stretch stretch-full mt-3"><div class="card-body p-0">
                    <div class="fin-bar">
                        <span class="fin-count"><span class="js-fin-count">0</span> selected · <span class="js-fin-total">₹0.00</span></span>
                        <button type="submit" class="btn btn-primary btn-sm js-fin-needs-rows"><i class="feather-credit-card me-1"></i> Mark as Paid</button>
                    </div>
                    <x-ui.data-table class="fin-table">
                        <thead>
                            <tr>
                                <th style="width:1%;"><input type="checkbox" class="js-fin-all" aria-label="Select all"></th>
                                <th>Employee</th>
                                <th>Expense</th>
                                <th>Type</th>
                                <th>Bank Account</th>
                                <th>Verified By</th>
                                <th class="fin-num">Still to Pay</th>
                                <th style="width:140px;">Pay Now</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reviews as $review)
                                @php
                                    $expense = $review->expense;
                                    $left = number_format((float) $expense->remaining_amount, 2, '.', '');
                                    $blocked = (int) $review->user_id === (int) auth()->id() ? 'Your own expense'
                                        : (! $samePerson && (int) $review->verified_by === (int) auth()->id() ? 'Verified by you — someone else has to pay' : null);
                                    $bank = $banks[$review->user_id] ?? null;
                                @endphp
                                <tr>
                                    <td><input type="checkbox" class="js-fin-row" name="ids[]" value="{{ $expense->id }}" data-amount="{{ $left }}"
                                            aria-label="Pay {{ $expense->expense_number }}" @checked(! $blocked) @disabled($blocked)></td>
                                    <td>
                                        <div class="fin-name">{{ $review->employee->name ?? '—' }}</div>
                                        <div class="fin-sub">{{ $review->employee->employee_id ?? '' }}</div>
                                        @if ($blocked)<div class="fin-sub text-danger">{{ $blocked }}</div>@endif
                                    </td>
                                    <td class="text-nowrap"><a href="{{ route('finance.expense.show', $review->id) }}">{{ $expense->expense_number }}</a><div class="fin-sub">{{ $expense->group->group_number ?? '' }}</div></td>
                                    <td>{{ $expense->typeLabel() }}<div class="fin-sub">{{ ucfirst($expense->requirement_type) }}</div></td>
                                    <td>{{ $bank->account_number ?? 'Not added' }}<div class="fin-sub">{{ $bank->ifsc ?? '' }}</div></td>
                                    <td>{{ $review->verifier->name ?? '—' }}</td>
                                    <td class="fin-num">₹{{ number_format((float) $left, 2) }}</td>
                                    <td><input type="number" class="form-control form-control-sm js-fin-amount" name="amounts[{{ $expense->id }}]" value="{{ $left }}" min="0.01" max="{{ $left }}" step="0.01"
                                            @disabled($blocked) aria-label="Amount to pay for {{ $expense->expense_number }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.data-table>
                </div></div>
            </form>
        @endif
    </div>
@endsection

@section('create-modal')
    @if ($canDirect)
        <div class="modal fade" id="finDirectModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form class="modal-content" id="finDirectForm">
                    <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="modal-header">
                        <h5 class="modal-title">Direct Payment</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fin-sub">For money given without a request. It is saved as a paid advance and added to the employee's advance balance.</p>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="finDirectUser">Employee <span class="text-danger">*</span></label>
                                <select class="form-control" id="finDirectUser" name="direct_user_id" required>
                                    <option value="">Select Employee</option>
                                    @foreach ($employees as $e)
                                        <option value="{{ $e->id }}">{{ $e->name }} ({{ $e->employee_id }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="finDirectType">Expense Type <span class="text-danger">*</span></label>
                                <select class="form-control" id="finDirectType" name="expense_type" required>
                                    <option value="">Select Type</option>
                                    @foreach ($expenseTypes as $t)
                                        <option value="{{ $t->id }}">{{ $t->fullName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="finDirectAmount">Amount <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="finDirectAmount" name="amount" min="0.01" step="0.01" required>
                            </div>
                            @include('client.finance.partials.expense-payment-fields', ['uid' => 'finDirectPay'])
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm">Mark as Paid</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection

@section('script-area')
    @include('client.finance.partials.scripts')
    <script>
        const finOpenVoucher = r => { location.href = r.url; };
        document.getElementById('finPayForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            const total = document.querySelector('.js-fin-total').textContent;
            if (!confirm('Mark ' + financeSelected().length + ' expense(s), ' + total + ', as paid?')) return;
            financePost("{{ route('finance.expense.settle') }}", new FormData(this), this.querySelector('[type="submit"]'), finOpenVoucher);
        });
        document.getElementById('finDirectForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            financePost("{{ route('finance.expense.direct') }}", new FormData(this), this.querySelector('[type="submit"]'), finOpenVoucher);
        });
    </script>
@endsection
