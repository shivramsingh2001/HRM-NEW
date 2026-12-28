{{-- Date / mode / reference / remarks of an expense payment. $uid = id prefix, $modes --}}
<div class="col-md-3 mb-3">
    <label class="form-label" for="{{ $uid }}Date">Payment Date <span class="text-danger">*</span></label>
    <input type="date" class="form-control" id="{{ $uid }}Date" name="payment_date" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
</div>
<div class="col-md-3 mb-3">
    <label class="form-label" for="{{ $uid }}Mode">Payment Mode <span class="text-danger">*</span></label>
    <select class="form-control" id="{{ $uid }}Mode" name="payment_mode" required>
        <option value="">Select Mode</option>
        @foreach ($modes as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-3 mb-3">
    <label class="form-label" for="{{ $uid }}Ref">Reference</label>
    <input type="text" class="form-control" id="{{ $uid }}Ref" name="reference_number" maxlength="100" placeholder="UTR / cheque number">
    <small class="fin-sub">Not needed for cash.</small>
</div>
<div class="col-md-3 mb-3">
    <label class="form-label" for="{{ $uid }}Remarks">Remarks</label>
    <input type="text" class="form-control" id="{{ $uid }}Remarks" name="remarks" maxlength="500">
</div>
