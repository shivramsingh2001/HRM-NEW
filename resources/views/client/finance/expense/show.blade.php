@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php $money = fn ($v) => '₹'.number_format((float) $v, 2); @endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Expense Check">
        <x-slot:actions>
            @if (! $isOwn)
                @if (in_array($review->status, ['in_review', 'ready']) && ! $expense->isRoutedThroughPayroll())
                    <button type="button" class="btn btn-light btn-sm" onclick="financeReason('Put on hold', '{{ route('finance.expense.hold') }}', { ids: [{{ $review->id }}] })">Hold</button>
                @endif
                @if ($review->status === 'on_hold')
                    <button type="button" class="btn btn-light btn-sm" onclick="financePost('{{ route('finance.expense.release') }}', { ids: [{{ $review->id }}] }, this)">Remove Hold</button>
                @endif
                @if ($review->status === 'in_review')
                    <button type="button" class="btn btn-primary btn-sm" onclick="financePost('{{ route('finance.expense.verify') }}', { ids: [{{ $review->id }}] }, this)"><i class="feather-check me-1"></i> Verify</button>
                @endif
                @if ($review->status === 'ready' && $canSettle && ! $expense->isRoutedThroughPayroll())
                    <a href="{{ route('finance.expense.pay', ['user_id' => $review->user_id]) }}" class="btn btn-primary btn-sm"><i class="feather-credit-card me-1"></i> Pay Expenses</a>
                @endif
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if ($isOwn)
            <div class="alert alert-info">This is your own expense, so someone else has to verify and pay it.</div>
        @endif
        @if ($review->hold_reason)
            <div class="alert alert-warning"><b>On hold:</b> {{ $review->hold_reason }}</div>
        @endif
        @if ($expense->possible_duplicate_of)
            <div class="alert alert-warning">Possible duplicate of {{ $expense->possibleDuplicateOf->expense_number ?? 'an earlier claim' }}: same employee, type, amount and date.</div>
        @endif

        <div class="card stretch stretch-full"><div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h5 class="mb-0">{{ $review->employee->name ?? '—' }}</h5>
                    <div class="fin-sub">{{ $review->employee->employee_id ?? '' }} · {{ $expense->expense_number }}{{ $expense->group ? ' · '.$expense->group->group_number : '' }}</div>
                </div>
                <span class="fin-badge fin-{{ $review->status }}">{{ $review->label() }}</span>
            </div>
            <dl class="fin-facts mb-0">
                <div><dt>Amount</dt><dd>{{ $money($expense->amount) }}</dd></div>
                <div><dt>Paid</dt><dd>{{ $money($expense->paid_amount) }}</dd></div>
                <div><dt>Still to Pay</dt><dd>{{ $money($expense->remaining_amount) }}</dd></div>
                <div><dt>Kind</dt><dd>{{ $expense->is_direct_payment ? 'Direct payment' : ucfirst($expense->requirement_type) }}</dd></div>
                <div><dt>Type</dt><dd>{{ $expense->typeLabel() }}</dd></div>
                @if ($expense->unitSummary())
                    <div><dt>Quantity</dt><dd>{{ $expense->unitSummary() }}</dd></div>
                @endif
                <div><dt>Expense Date</dt><dd>{{ $expense->date ? \Carbon\Carbon::parse($expense->date)->format('d M Y') : '—' }}</dd></div>
                <div><dt>Project</dt><dd>{{ $expense->project->name ?? '—' }}</dd></div>
                <div><dt>Approved By</dt><dd>{{ $expense->approver->name ?? '—' }}</dd></div>
                <div><dt>Approved On</dt><dd>{{ $expense->approved_at?->format('d M Y') ?? '—' }}</dd></div>
                <div><dt>Assigned To</dt><dd>{{ $review->assignee->name ?? '—' }}</dd></div>
                <div><dt>Verified By</dt><dd>{{ $review->verifier->name ?? '—' }}</dd></div>
                @if ($expense->isRoutedThroughPayroll())
                    <div><dt>Paid With</dt><dd>{{ $expense->payroll_target_month }} salary</dd></div>
                @endif
            </dl>
            @if ($expense->description)
                <div class="mt-3"><div class="fin-sub">Description</div>{{ $expense->description }}</div>
            @endif
            @if ($expense->approval_remarks)
                <div class="mt-3"><div class="fin-sub">Approval remarks</div>{{ $expense->approval_remarks }}</div>
            @endif
            <div class="mt-3">
                <div class="fin-sub">Receipts</div>
                @forelse ($receipts as $receipt)
                    <a href="{{ $receipt['url'] }}" target="_blank" rel="noopener" class="me-3"><i class="feather-paperclip me-1"></i>{{ $receipt['name'] }}</a>
                @empty
                    No receipt attached
                @endforelse
            </div>
        </div></div>

        @if ($expense->allPayments->isNotEmpty())
            <div class="card stretch stretch-full mt-3"><div class="card-body p-0">
                <x-ui.data-table class="fin-table">
                    <thead><tr><th>Voucher</th><th>Payment Date</th><th>Mode</th><th>Reference</th><th>Paid By</th><th class="fin-num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($expense->allPayments as $p)
                            <tr>
                                <td>@if ($canSettle && $p->batch)<a href="{{ route('finance.expense-vouchers.show', $p->batch_id) }}">{{ $p->batch->voucher_number }}</a>@else{{ $p->batch->voucher_number ?? '—' }}@endif</td>
                                <td>{{ \Carbon\Carbon::parse($p->payment_date)->format('d M Y') }}</td>
                                <td>{{ ucwords(str_replace('_', ' ', (string) $p->payment_mode)) }}</td>
                                <td>{{ $p->reference_number ?? '—' }}</td>
                                <td>{{ $p->payer->name ?? '—' }}</td>
                                <td @class(['fin-num', 'fin-struck' => $p->isVoided()])>{{ $money($p->amount) }}</td>
                                <td>
                                    @if ($p->isVoided())
                                        <span class="fin-badge fin-reversed">Voided</span><div class="fin-sub">{{ $p->void_reason }}</div>
                                    @else
                                        <span class="fin-badge fin-settled">Paid</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.data-table>
            </div></div>
        @endif

        @include('client.finance.partials.history')
    </div>
@endsection

@section('create-modal')
    @include('client.finance.partials.reason-modal')
@endsection

@section('script-area')
    @include('client.finance.partials.scripts')
@endsection
