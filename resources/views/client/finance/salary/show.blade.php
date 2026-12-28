@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $month = \Carbon\Carbon::createFromFormat('!Y-m', $review->period)->format('F Y');
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Salary Check">
        <x-slot:actions>
            <a href="{{ route('finance.salary.payslip', $review->id) }}" class="btn btn-light btn-sm"><i class="feather-download me-1"></i> Payslip</a>
            @if (! $isOwn)
                @if (in_array($review->status, ['in_review', 'ready']))
                    <button type="button" class="btn btn-light btn-sm" onclick="financeReason('Put on hold', '{{ route('finance.salary.hold') }}', { ids: [{{ $review->id }}] })">Hold</button>
                @endif
                @if ($review->status === 'on_hold')
                    <button type="button" class="btn btn-light btn-sm" onclick="financePost('{{ route('finance.salary.release') }}', { ids: [{{ $review->id }}] }, this)">Remove Hold</button>
                @endif
                @if ($review->status === 'in_review')
                    <button type="button" class="btn btn-primary btn-sm" onclick="financePost('{{ route('finance.salary.verify') }}', { ids: [{{ $review->id }}] }, this)"><i class="feather-check me-1"></i> Verify</button>
                @endif
                @if ($review->status === 'ready' && $canSettle)
                    <a href="{{ route('finance.salary.pay', ['month' => $review->period]) }}" class="btn btn-primary btn-sm"><i class="feather-credit-card me-1"></i> Pay Salaries</a>
                @endif
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if ($isOwn)
            <div class="alert alert-info">This is your own salary, so someone else has to verify and pay it.</div>
        @endif
        @if ($review->hold_reason)
            <div class="alert alert-warning"><b>On hold:</b> {{ $review->hold_reason }}</div>
        @endif

        <div class="card stretch stretch-full"><div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h5 class="mb-0">{{ $review->employee->name ?? '—' }}</h5>
                    <div class="fin-sub">{{ $review->employee->employee_id ?? '' }} · {{ $month }}</div>
                </div>
                <span class="fin-badge fin-{{ $review->status }}">{{ $review->label() }}</span>
            </div>
            <dl class="fin-facts mb-0">
                <div><dt>Gross Earnings</dt><dd>{{ $money($slip->gross_earnings) }}</dd></div>
                <div><dt>Deductions</dt><dd>{{ $money($slip->total_deductions) }}</dd></div>
                <div><dt>Net Pay</dt><dd>{{ $money($slip->net_payable) }}</dd></div>
                <div><dt>Payable Days</dt><dd>{{ $slip->payable_days ?? '—' }}</dd></div>
                <div><dt>Absent Days</dt><dd>{{ $slip->absent_days ?? '—' }}</dd></div>
                <div><dt>Unpaid Leave</dt><dd>{{ $slip->unpaid_leaves ?? '—' }}</dd></div>
                <div><dt>Bank Account</dt><dd>{{ $bank->account_number ?? 'Not added' }}</dd></div>
                <div><dt>IFSC / Bank</dt><dd>{{ trim(($bank->ifsc ?? '').' '.($bank->bank_name ?? '')) ?: '—' }}</dd></div>
                <div><dt>Assigned To</dt><dd>{{ $review->assignee->name ?? '—' }}</dd></div>
                <div><dt>Verified By</dt><dd>{{ $review->verifier->name ?? '—' }}</dd></div>
            </dl>
            <div class="fin-sub mt-3">Download the payslip for the full list of earnings and deductions.</div>
        </div></div>

        @if ($payments->isNotEmpty())
            <div class="card stretch stretch-full mt-3"><div class="card-body p-0">
                <x-ui.data-table class="fin-table">
                    <thead><tr><th>Voucher</th><th>Payment Date</th><th>Mode</th><th>Reference</th><th class="fin-num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($payments as $p)
                            <tr>
                                <td>@if ($canSettle)<a href="{{ route('finance.vouchers.show', $p->salary_settlement_id) }}">{{ $p->settlement->voucher_number }}</a>@else{{ $p->settlement->voucher_number }}@endif</td>
                                <td>{{ $p->settlement->payment_date->format('d M Y') }}</td>
                                <td>{{ $p->settlement->payment_mode }}</td>
                                <td>{{ $p->transaction_reference ?? '—' }}</td>
                                <td class="fin-num">{{ $money($p->amount) }}</td>
                                <td>
                                    @if ($p->reversed_at)
                                        <span class="fin-badge fin-reversed">Reversed</span>
                                        <div class="fin-sub">{{ $p->reversed_at->format('d M Y') }} · {{ $p->reverser->name ?? '—' }} · {{ $p->reversal_reason }}</div>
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
