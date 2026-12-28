{{-- Shown on the expense payment pages while the company's Finance module pays expenses --}}
@php $financeStart = app(\App\Services\Finance\ExpenseFinanceGate::class)->startMonth((int) Auth::user()->tenant_id); @endphp
@if ($financeStart)
    <div class="alert alert-info">Advances and reimbursements approved from {{ \Carbon\Carbon::createFromFormat('!Y-m', $financeStart)->format('F Y') }} are verified and paid by Finance.
        Only expenses you can pay now are listed here.</div>
@endif
