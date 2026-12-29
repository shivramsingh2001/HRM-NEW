@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Salary Vouchers">
        <x-slot:actions>
            <a href="{{ route('finance.salary.pay') }}" class="btn btn-primary btn-sm"><i class="feather-credit-card me-1"></i> Pay Salaries</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <x-ui.filter-card title="Filter Vouchers" :clear-url="request()->hasAny(['search', 'from', 'to']) ? route('finance.vouchers.index') : null">
            <form action="{{ route('finance.vouchers.index') }}" method="GET">
                <div class="filter-row">
                    <div class="filter-item search">
                        <div class="search-wrapper"><i class="feather-search"></i>
                            <input type="text" name="search" placeholder="Search voucher, reference or employee…" value="{{ request('search') }}">
                        </div>
                    </div>
                    <div class="filter-item"><input type="date" name="from" value="{{ request('from') }}" aria-label="Paid from" onchange="this.form.submit()"></div>
                    <div class="filter-item"><input type="date" name="to" value="{{ request('to') }}" aria-label="Paid to" onchange="this.form.submit()"></div>
                </div>
            </form>
        </x-ui.filter-card>

        <div class="card stretch stretch-full">
            <div class="card-body p-0">
                <x-ui.data-table class="fin-table">
                    <thead>
                        <tr><th>Voucher</th><th>Payment Date</th><th>Mode</th><th>Reference</th><th class="text-center">Salaries</th><th class="fin-num">Amount</th><th>Paid By</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($vouchers as $v)
                            <tr>
                                <td><a class="fw-semibold" href="{{ route('finance.vouchers.show', $v->id) }}">{{ $v->voucher_number }}</a></td>
                                <td class="text-nowrap">{{ $v->payment_date->format('d M Y') }}</td>
                                <td>{{ $v->payment_mode }}</td>
                                <td>{{ $v->transaction_reference ?? '—' }}</td>
                                <td class="text-center">{{ $v->line_count }}</td>
                                <td class="fin-num">₹{{ number_format((float) $v->total_amount, 2) }}
                                    @if ($v->reversed_count)<div class="fin-sub">₹{{ number_format((float) $v->reversed_amount, 2) }} reversed</div>@endif</td>
                                <td>{{ $v->settler->name ?? '—' }}</td>
                                <td>
                                    @if (! $v->reversed_count)<span class="fin-badge fin-settled">Paid</span>
                                    @elseif ($v->reversed_count === $v->line_count)<span class="fin-badge fin-reversed">Reversed</span>
                                    @else<span class="fin-badge fin-on_hold">{{ $v->reversed_count }} reversed</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8"><x-ui.empty-state icon="file-text" title="No vouchers found" subtitle="A voucher is made each time salaries are paid." /></td></tr>
                        @endforelse
                    </tbody>
                </x-ui.data-table>
            </div>
            <x-ui.pagination-footer :paginator="$vouchers" label="vouchers" />
        </div>
    </div>
@endsection
