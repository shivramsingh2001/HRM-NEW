{{-- Date / mode / reference for "Paid" (single + bulk). Behaviour: public/assets/js/salary-payment-fields.js --}}
<div class="js-payment-fields" data-no-reference='@json(\App\Services\Payroll\SalaryPaymentService::MODES_WITHOUT_REFERENCE)'>
    <label class="form-label">Payment Date <span class="text-danger">*</span></label>
    <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>

    <label class="form-label mt-3">Payment Mode <span class="text-danger">*</span></label>
    <select name="payment_mode" class="form-control js-payment-mode" required>
        <option value="">Select Mode</option>
        @foreach (\App\Services\Payroll\SalaryPaymentService::MODES as $mode)
            <option value="{{ $mode }}">{{ $mode }}</option>
        @endforeach
    </select>

    <label class="form-label mt-3">Transaction Reference <span class="text-danger js-reference-star">*</span></label>
    <input type="text" name="transaction_reference" class="form-control js-payment-reference" maxlength="100"
        placeholder="UTR / UPI / cheque number" required>
</div>
