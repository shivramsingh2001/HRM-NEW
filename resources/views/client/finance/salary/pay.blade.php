@extends('client.layout.master')

@section('style')
    @include('client.finance.partials.styles')
@endsection

@php $monthName = fn ($m) => \Carbon\Carbon::createFromFormat('!Y-m', $m)->format('F Y'); @endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Pay Salaries">
        <x-slot:actions>
            <a href="{{ route('finance.vouchers.index') }}" class="btn btn-light btn-sm"><i class="feather-file-text me-1"></i> Vouchers</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if ($reviews->isEmpty())
            <div class="card stretch stretch-full"><div class="card-body">
                <x-ui.empty-state icon="credit-card" title="Nothing is ready to pay" subtitle="Salaries appear here after they are verified in Salary Check." />
            </div></div>
        @else
            @if ($readyCount > $reviews->count())
                <div class="alert alert-info">Showing the first {{ $reviews->count() }} of {{ $readyCount }} salaries. Pay these first; the rest appear next.</div>
            @endif
            <form id="finPayForm" enctype="multipart/form-data">
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                <div class="card stretch stretch-full"><div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label" for="finMonth">Salary Month</label>
                            <select class="form-control" id="finMonth" onchange="location.href='{{ route('finance.salary.pay') }}?month=' + this.value">
                                @foreach ($months as $m)
                                    <option value="{{ $m }}" @selected($m === $month)>{{ $monthName($m) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label" for="finDate">Payment Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="finDate" name="payment_date" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label" for="finMode">Payment Mode <span class="text-danger">*</span></label>
                            <select class="form-control" id="finMode" name="payment_mode" required>
                                <option value="">Select Mode</option>
                                @foreach (\App\Services\Payroll\SalaryPaymentService::MODES as $mode)
                                    <option value="{{ $mode }}">{{ $mode }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label" for="finRef">Common Reference</label>
                            <input type="text" class="form-control" id="finRef" name="transaction_reference" maxlength="100" placeholder="UTR / cheque number">
                            <small class="fin-sub">Used where the employee has no own reference. Not needed for cash.</small>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label" for="finProof">Payment Proof</label>
                            <input type="file" class="form-control" id="finProof" name="proof" accept=".jpg,.jpeg,.png,.pdf">
                            <small class="fin-sub">JPG, PNG or PDF, up to 5 MB.</small>
                        </div>
                        <div class="col-md-9 mb-3">
                            <label class="form-label" for="finRemarks">Remarks</label>
                            <input type="text" class="form-control" id="finRemarks" name="remarks" maxlength="500">
                        </div>
                    </div>
                </div></div>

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
                                <th>Bank Account</th>
                                <th>Verified By</th>
                                <th class="fin-num">Net Pay</th>
                                <th>Own Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reviews as $review)
                                @php
                                    $blocked = (int) $review->user_id === (int) auth()->id() ? 'Your own salary'
                                        : (! $samePerson && (int) $review->verified_by === (int) auth()->id() ? 'Verified by you — someone else has to pay' : null);
                                    $bank = $banks[$review->user_id] ?? null;
                                @endphp
                                <tr>
                                    <td><input type="checkbox" class="js-fin-row" name="ids[]" value="{{ $review->id }}" data-amount="{{ $review->amount }}"
                                            aria-label="Pay {{ $review->employee->name ?? 'employee' }}" @checked(! $blocked) @disabled($blocked)></td>
                                    <td>
                                        <div class="fin-name">{{ $review->employee->name ?? '—' }}</div>
                                        <div class="fin-sub">{{ $review->employee->employee_id ?? '' }}</div>
                                        @if ($blocked)<div class="fin-sub text-danger">{{ $blocked }}</div>@endif
                                    </td>
                                    <td>{{ $bank->account_number ?? 'Not added' }}<div class="fin-sub">{{ $bank->ifsc ?? '' }}</div></td>
                                    <td>{{ $review->verifier->name ?? '—' }}</td>
                                    <td class="fin-num">₹{{ number_format((float) $review->amount, 2) }}</td>
                                    <td><input type="text" class="form-control form-control-sm" name="references[{{ $review->id }}]" maxlength="100" placeholder="Optional" @disabled($blocked)
                                            aria-label="Reference for {{ $review->employee->name ?? 'employee' }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.data-table>
                </div></div>
            </form>
        @endif
    </div>
@endsection

@section('script-area')
    @include('client.finance.partials.scripts')
    <script>
        document.getElementById('finPayForm')?.addEventListener('submit', function (e) {
            e.preventDefault();
            const total = document.querySelector('.js-fin-total').textContent;
            if (!confirm('Mark ' + financeSelected().length + ' salary payment(s) of ' + total + ' as paid?')) return;
            financePost("{{ route('finance.salary.settle') }}", new FormData(this), this.querySelector('[type="submit"]'), r => { location.href = r.url; });
        });
    </script>
@endsection
