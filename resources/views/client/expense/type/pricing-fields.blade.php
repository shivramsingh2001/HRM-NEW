{{--
    "How is it claimed?" for the Add / Edit Expense Type modals (type.blade.php).
    $prefix = '' (Add) or 'edit_' (Edit) — ids and the error classes follow the page's convention.
    'amount'   → the employee types the amount (Bus ticket, Food)
    'per_unit' → the employee enters km (or another unit); amount = km × rate (Car ₹12/km)
--}}
<div class="col-12 mb-3">
    <div class="form-group">
        <label class="fw-semibold" for="{{ $prefix }}claim_mode">How is it claimed?</label>
        <select class="form-control js-claim-mode" name="claim_mode" id="{{ $prefix }}claim_mode" data-target="#{{ $prefix }}per_unit_fields">
            <option value="{{ \App\Models\ExpenseType::MODE_AMOUNT }}">Employee enters the amount (e.g. bus ticket)</option>
            <option value="{{ \App\Models\ExpenseType::MODE_PER_UNIT }}">Rate per km or other unit (e.g. car, bike)</option>
        </select>
        <small class="text-danger error-text {{ $prefix }}claim_mode_error"></small>
    </div>
</div>
<div class="col-12 d-none" id="{{ $prefix }}per_unit_fields">
    <div class="row">
        <div class="col-6 mb-3">
            <label class="fw-semibold" for="{{ $prefix }}rate_per_unit">Rate (₹ per unit) *</label>
            <input type="number" class="form-control" name="rate_per_unit" id="{{ $prefix }}rate_per_unit" min="0.01" step="0.01" placeholder="e.g. 12">
            <small class="text-danger error-text {{ $prefix }}rate_per_unit_error"></small>
        </div>
        <div class="col-6 mb-3">
            <label class="fw-semibold" for="{{ $prefix }}unit_label">Unit</label>
            <input type="text" class="form-control" name="unit_label" id="{{ $prefix }}unit_label" maxlength="20" placeholder="km">
            <small class="text-danger error-text {{ $prefix }}unit_label_error"></small>
        </div>
        <div class="col-12 mb-3">
            <small class="text-muted">The employee enters the <span class="js-unit-name">km</span>; the amount is worked out as quantity × rate and cannot be changed.</small>
        </div>
    </div>
</div>
