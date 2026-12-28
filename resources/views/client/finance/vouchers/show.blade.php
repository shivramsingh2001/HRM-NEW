@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php
    $money = fn ($v) => '₹'.number_format((float) $v, 2);
    $standing = $lines->whereNull('reversed_at');
    $reverseUrl = route('finance.vouchers.reverse', $settlement->id);
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Voucher {{ $settlement->voucher_number }}">
        <x-slot:actions>
            @if ($settlement->proof_path)
                <a href="{{ route('finance.vouchers.proof', $settlement->id) }}" class="btn btn-light btn-sm" target="_blank"><i class="feather-paperclip me-1"></i> Proof</a>
            @endif
            <a href="{{ route('finance.vouchers.csv', $settlement->id) }}" class="btn btn-light btn-sm"><i class="feather-download me-1"></i> Bank File</a>
            <a href="{{ route('finance.vouchers.pdf', $settlement->id) }}" class="btn btn-light btn-sm"><i class="feather-file-text me-1"></i> PDF</a>
            @if ($canReverse && $standing->isNotEmpty())
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="financeReason('Reverse all payments on this voucher', '{{ $reverseUrl }}', {})">Reverse All</button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <div class="card stretch stretch-full"><div class="card-body">
            <dl class="fin-facts mb-0">
                <div><dt>Payment Date</dt><dd>{{ $settlement->payment_date->format('d M Y') }}</dd></div>
                <div><dt>Mode</dt><dd>{{ $settlement->payment_mode }}</dd></div>
                <div><dt>Common Reference</dt><dd>{{ $settlement->transaction_reference ?? '—' }}</dd></div>
                <div><dt>Paid By</dt><dd>{{ $settlement->settler->name ?? '—' }}</dd></div>
                <div><dt>Voucher Total</dt><dd>{{ $money($settlement->total_amount) }}</dd></div>
                @if ($standing->count() !== $lines->count())
                    <div><dt>After Reversals</dt><dd>{{ $money($standing->sum('amount')) }}</dd></div>
                @endif
                @if ($settlement->remarks)
                    <div><dt>Remarks</dt><dd>{{ $settlement->remarks }}</dd></div>
                @endif
            </dl>
        </div></div>

        <div class="card stretch stretch-full mt-3"><div class="card-body p-0">
            <x-ui.data-table class="fin-table">
                <thead><tr><th>Employee</th><th>Salary Month</th><th>Bank Account</th><th>Reference</th><th class="fin-num">Amount</th><th>Status</th><th style="width:1%;"></th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            <td><div class="fin-name">{{ $line->employee_name ?? '—' }}</div><div class="fin-sub">{{ $line->employee_code }}</div></td>
                            <td class="text-nowrap">{{ \Carbon\Carbon::createFromFormat('!Y-m', $line->payroll_month)->format('M Y') }}</td>
                            <td>{{ $line->account_number ?? '—' }}<div class="fin-sub">{{ $line->ifsc }}</div></td>
                            <td>{{ $line->transaction_reference ?? '—' }}</td>
                            <td @class(['fin-num', 'fin-struck' => $line->reversed_at])>{{ $money($line->amount) }}</td>
                            <td>
                                @if ($line->reversed_at)
                                    <span class="fin-badge fin-reversed">Reversed</span>
                                    <div class="fin-sub">{{ \Carbon\Carbon::parse($line->reversed_at)->format('d M Y') }} · {{ $line->reversed_by_name ?? '—' }} · {{ $line->reversal_reason }}</div>
                                @else
                                    <span class="fin-badge fin-settled">Paid</span>
                                @endif
                            </td>
                            <td>
                                @if ($canReverse && ! $line->reversed_at)
                                    <button type="button" class="btn btn-light btn-sm" onclick="financeReason('Reverse this payment', '{{ $reverseUrl }}', { item_ids: [{{ $line->id }}] })">Reverse</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.data-table>
        </div></div>
    </div>
@endsection

@section('create-modal')
    @include('client.finance.partials.reason-modal')
@endsection

@section('script-area')
    @include('client.finance.partials.scripts')
@endsection
