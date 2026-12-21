{{--
    "Add Expense" side drawer: one claim with several lines (+ Add more). Shared by
    My Expenses (the employee's own claim → expense.group.store, saved pending) and,
    from phase 4, View All → "Add expense for an employee" (→ expense.group.on-behalf,
    saved approved; pass onBehalf => true and $employees).

    @include('client.expense.expense.partials.claim-drawer', [
        'drawerId' => 'expenseClaimDrawer',
        'action' => route('expense.group.store'),
        'expenseTypes' => $expenseTypes,   // id, name
        'projects' => $projects,           // id, name
        'onBehalf' => false,
        'employees' => …,                  // optional; on behalf it defaults to the company's active employees
        'currentBalance' => $currentBalance ?? null, // employee's advance balance (own claims only)
    ])

    Each line: Expense type (main types) → Sub type (shown only when that type has sub types) → a
    hidden items[i][expense_type] with the final choice. A per-km type shows a km field
    (items[i][quantity]) and a read-only amount = km × rate; the server re-prices it anyway
    (ExpensePolicyService::price). $expenseTypes must come from ExpenseType::forPicker().

    Open with data-bs-toggle="offcanvas" data-bs-target="#{drawerId}". Lines are renumbered
    to items[0..n] on every add / remove, so server errors (items.1.amount) land on the right
    line. Limits mirror ExpenseGroupService (10 lines, 5 receipts a line, 20 in total).
    Place inside @section('create-modal').
--}}
@php
    $onBehalf = $onBehalf ?? false;
    // On behalf: active employees of the company (same list as RaisesOnBehalf::onBehalfEmployees()).
    $employees = $employees ?? ($onBehalf
        ? \App\Models\User::withoutGlobalScopes()->where('tenant_id', auth()->user()->tenant_id)->where('status', 1)
            ->orderBy('name')->get(['id', 'name', 'employee_id', 'email'])
        : collect());
    $currentBalance = $currentBalance ?? null;
    $maxItems = \App\Services\Expense\ExpenseGroupService::MAX_ITEMS;
    $maxReceipts = \App\Services\Expense\ExpenseGroupService::MAX_RECEIPTS_TOTAL;
    $maxPerLine = \App\Services\Expense\ExpenseAttachmentService::MAX_FILES;
    $today = now()->toDateString();

    // Type → Sub type (2026-12-21): the line's first select lists main types only; a second select
    // appears only when the chosen type has sub-types. $expenseTypes comes from ExpenseType::forPicker()
    // (parent, then its sub-types). mode/unit/rate drive the km field: amount = km × rate.
    $typeInfo = fn ($t) => [
        'id' => (int) $t->id,
        'name' => (string) $t->name,
        'mode' => $t->isPerUnit() ? 'per_unit' : 'amount',
        'unit' => $t->unit(),
        'rate' => $t->rate_per_unit !== null ? (float) $t->rate_per_unit : null,
    ];
    $typeTree = [];
    foreach ($expenseTypes as $t) {
        if (($t->depth ?? 0) === 0) {
            $typeTree[$t->id] = $typeInfo($t) + ['subs' => []];
        } elseif (isset($typeTree[$t->parent_id])) {
            $typeTree[$t->parent_id]['subs'][] = $typeInfo($t);
        }
    }
@endphp

<x-ui.drawer :id="$drawerId" :title="$onBehalf ? 'Add expense for an employee' : 'Add Expense'"
    :subtitle="$onBehalf
        ? 'Saved as approved for the employee (budget and advance-balance rules apply). Payment stays a separate step.'
        : 'Add one or more bills. They are sent together as one claim for approval.'"
    width="480px">
    <form id="{{ $drawerId }}Form" class="ecd-form" action="{{ $action }}" method="POST" enctype="multipart/form-data" novalidate
        data-max-items="{{ $maxItems }}" data-max-receipts="{{ $maxReceipts }}" data-max-per-line="{{ $maxPerLine }}"
        data-today="{{ $today }}" data-balance="{{ $currentBalance !== null ? (float) $currentBalance : '' }}"
        data-types="{{ json_encode(array_values($typeTree)) }}">
        @csrf

        <div class="alert alert-danger py-2 px-3 mb-2 d-none ecd-alert" role="alert"></div>

        {{-- ===== Shared by every line ===== --}}
        <div class="ecd-section">
            <div class="ecd-section-title">Claim details</div>
            <div class="row g-2">
                @if ($onBehalf)
                    <div class="col-12">
                        <label class="ecd-label" for="{{ $drawerId }}_user">Employee <span class="text-danger">*</span></label>
                        {{-- searchable picker (Select2): avatar + name (ID) + email, like the other on-behalf forms --}}
                        <select class="form-select form-select-sm ecd-employee" name="user_id" id="{{ $drawerId }}_user" required>
                            <option value="">Select employee</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}" data-name="{{ $emp->name }}" data-empid="{{ $emp->employee_id }}" data-email="{{ $emp->email }}">{{ $emp->name }}{{ $emp->employee_id ? ' ('.$emp->employee_id.')' : '' }} {{ $emp->email }}</option>
                            @endforeach
                        </select>
                        <div class="ecd-err" data-err="user_id"></div>
                    </div>
                @endif
                <div class="col-sm-6">
                    <label class="ecd-label" for="{{ $drawerId }}_req">Requirement type <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm ecd-req" name="requirement_type" id="{{ $drawerId }}_req" required>
                        <option value="" disabled selected>-- Select --</option>
                        <option value="advance">Advance</option>
                        <option value="settlement">Settlement</option>
                        <option value="reimbursement">Reimbursement</option>
                    </select>
                    <div class="ecd-err" data-err="requirement_type"></div>
                </div>
                <div class="col-sm-6">
                    <label class="ecd-label" for="{{ $drawerId }}_project">Project</label>
                    <select class="form-select form-select-sm" name="project_id" id="{{ $drawerId }}_project">
                        <option value="">— None —</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                    <div class="ecd-err" data-err="project_id"></div>
                </div>
                <div class="col-12">
                    <label class="ecd-label" for="{{ $drawerId }}_desc">Description</label>
                    <textarea class="form-control form-control-sm" name="description" id="{{ $drawerId }}_desc" rows="2" maxlength="1000"
                        placeholder="e.g. Delhi client visit, 12–14 Dec"></textarea>
                    <div class="ecd-err" data-err="description"></div>
                </div>
            </div>

            @if (! $onBehalf && $currentBalance !== null)
                <div class="ecd-note d-none ecd-balance mt-2">
                    <i class="feather-info"></i> Advance balance available: <strong>₹{{ number_format((float) $currentBalance, 2) }}</strong>
                </div>
            @endif
            @if ($onBehalf)
                <div class="form-check mt-2 d-none ecd-shortfall">
                    <input class="form-check-input" type="checkbox" name="cover_shortfall" value="1" id="{{ $drawerId }}_shortfall">
                    <label class="form-check-label small" for="{{ $drawerId }}_shortfall">
                        If the settlements are more than the advance balance, deduct what the advance covers and pay the rest as a reimbursement.
                    </label>
                </div>
            @endif
        </div>

        {{-- ===== Lines ===== --}}
        <div class="ecd-section">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <div class="ecd-section-title mb-0">Expenses</div>
                <div class="ecd-count small text-muted"></div>
            </div>
            <div class="ecd-lines"></div>
            <div class="ecd-err" data-err="items"></div>
            <button type="button" class="btn btn-sm ecd-add w-100 mt-1">
                <i class="feather-plus me-1"></i> Add more
            </button>
        </div>

        {{-- ===== Footer ===== --}}
        <div class="ecd-footer">
            <div class="ecd-total">
                <span class="ecd-total-count">1 expense</span>
                <span class="ecd-total-sep">·</span>
                Total <strong class="ecd-total-amount">₹0.00</strong>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm ecd-submit">
                    <span class="ecd-submit-text">{{ $onBehalf ? 'Save & approve' : 'Submit' }} 1 expense</span>
                </button>
            </div>
        </div>
    </form>

    <template id="{{ $drawerId }}Line">
        <div class="ecd-line">
            <div class="ecd-line-head">
                <span class="ecd-line-title">Expense 1</span>
                <button type="button" class="btn btn-link btn-sm p-0 ecd-remove" title="Remove this expense" aria-label="Remove this expense">
                    <i class="feather-trash-2"></i>
                </button>
            </div>
            <div class="row g-2">
                <div class="col-sm-6">
                    <label class="ecd-label">Expense type <span class="text-danger">*</span></label>
                    {{-- main types only; the value sent is the hidden expense_type (the sub type when one is chosen) --}}
                    <select class="form-select form-select-sm ecd-main-type" required>
                        <option value="" disabled selected>-- Select --</option>
                        @foreach ($typeTree as $main)
                            <option value="{{ $main['id'] }}">{{ $main['name'] }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" class="ecd-type-value" data-name="expense_type">
                    <div class="ecd-err" data-field="expense_type"></div>
                </div>
                <div class="col-sm-6 ecd-sub-col d-none">
                    <label class="ecd-label">Sub type <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm ecd-sub-type">
                        <option value="" disabled selected>-- Select --</option>
                    </select>
                    <div class="ecd-err" data-field="sub_type"></div>
                </div>
                <div class="col-sm-6 ecd-qty-col d-none">
                    <label class="ecd-label"><span class="ecd-unit-label">Kilometres (km)</span> <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm ecd-qty" data-name="quantity" min="0.01" step="0.01" placeholder="0" disabled>
                    <div class="ecd-err" data-field="quantity"></div>
                </div>
                <div class="col-sm-6">
                    <label class="ecd-label">Amount (₹) <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-sm ecd-amount" data-name="amount" min="0.01" step="0.01" placeholder="0.00" required>
                    <div class="ecd-hint ecd-calc d-none"></div>
                    <div class="ecd-err" data-field="amount"></div>
                </div>
                <div class="col-sm-6">
                    <label class="ecd-label">Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control form-control-sm ecd-date" data-name="date" required>
                    <div class="ecd-err" data-field="date"></div>
                </div>
                <div class="col-sm-6">
                    <label class="ecd-label">Receipts</label>
                    <input type="file" class="form-control form-control-sm ecd-files" data-name="files" multiple accept=".jpg,.jpeg,.png,.pdf">
                    <div class="ecd-hint">Up to {{ $maxPerLine }} — JPG, PNG or PDF, 5 MB each</div>
                    <div class="ecd-err" data-field="files"></div>
                </div>
            </div>
        </div>
    </template>
</x-ui.drawer>

@if ($onBehalf)
    @include('components.on-behalf.employee-picker-style')
@endif

@once
    <style>
        .ecd-form { display: flex; flex-direction: column; min-height: 100%; }
        .ecd-section { margin-bottom: 12px; }
        .ecd-section-title { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px; }
        .ecd-label { font-size: 11px; font-weight: 600; color: #334155; margin-bottom: 2px; }
        .ecd-form .form-control-sm, .ecd-form .form-select-sm { font-size: 12px; line-height: 1.5; }
        /* Same height for every field: the site-wide .form-control padding (7px 15px !important,
           theme-custom.css) makes inputs taller than Bootstrap's small selects, so the selects
           (Expense type, Requirement, Project) get the same padding. */
        .ecd-form .form-select-sm { padding: 7px 32px 7px 15px; background-position: right 12px center; }
        /* Employee (Select2, 34px), Requirement type, Project, Expense type, Amount, Date: one height, one border */
        .ecd-form .form-select-sm, .ecd-form input.form-control-sm:not([type=file]) { height: 34px; min-height: 34px; }
        .ecd-form .form-select-sm, .ecd-form .form-control-sm { border: 1px solid #e2e8f0; border-radius: 8px; }
        .ecd-hint { font-size: 10.5px; color: #94a3b8; margin-top: 2px; }
        .ecd-calc { color: #0B5ED7; font-weight: 600; }
        .ecd-form .ecd-readonly { background: #F8FAFC; color: #0f172a; font-weight: 600; cursor: not-allowed; }
        .ecd-err { font-size: 10.5px; color: #dc2626; min-height: 0; margin-top: 2px; }
        .ecd-err:empty { display: none; }
        .ecd-form .is-invalid + .select2-container .select2-selection { border-color: #dc2626 !important; }
        .ecd-note { font-size: 11.5px; background: #EFF6FF; color: #0B5ED7; border: 1px solid #DBEAFE; border-radius: 6px; padding: 6px 10px; }
        .ecd-line { border: 1px solid #e2e8f0; border-left: 3px solid #0D6EFD; border-radius: 6px; padding: 8px 10px 10px; margin-bottom: 8px; background: #fff; }
        .ecd-line.has-error { border-left-color: #dc2626; }
        .ecd-line-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px; }
        .ecd-line-title { font-size: 12px; font-weight: 700; color: #0f172a; }
        .ecd-remove { color: #dc2626; font-size: 14px; line-height: 1; }
        .ecd-remove:hover { color: #b91c1c; }
        .ecd-remove[disabled] { visibility: hidden; }
        .ecd-add { background: #EFF6FF; border: 1px dashed #0D6EFD; color: #0D6EFD; font-size: 12px; font-weight: 600; }
        .ecd-add:hover { background: #DBEAFE; color: #0B5ED7; }
        .ecd-add[disabled] { opacity: .5; }
        .ecd-footer { position: sticky; bottom: -10px; margin: auto -14px -10px; padding: 10px 14px; background: #fff;
            border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
        .ecd-total { font-size: 12px; color: #475569; }
        .ecd-total strong { color: #0f172a; font-size: 14px; }
        .ecd-total-sep { margin: 0 4px; color: #cbd5e1; }
    </style>
    <script>
        /* Expense claim drawer — one instance per [form.ecd-form]; see the partial's header comment. */
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('form.ecd-form').forEach(function (form) {
                var drawer = form.closest('.offcanvas');
                var tpl = document.getElementById(drawer.id + 'Line');
                var linesBox = form.querySelector('.ecd-lines');
                var alertBox = form.querySelector('.ecd-alert');
                var req = form.querySelector('.ecd-req');
                var addBtn = form.querySelector('.ecd-add');
                var submitBtn = form.querySelector('.ecd-submit');
                var submitText = form.querySelector('.ecd-submit-text');
                var verb = submitText.textContent.replace(/\s*\d+\s+expenses?$/, '');
                var maxItems = +form.dataset.maxItems, maxReceipts = +form.dataset.maxReceipts, maxPerLine = +form.dataset.maxPerLine;
                var today = form.dataset.today;
                var busy = false;

                // Main types with their sub types: {id, name, mode, unit, rate, subs: [...]}
                var mains = {}, byId = {};
                (JSON.parse(form.dataset.types || '[]')).forEach(function (t) {
                    mains[t.id] = t; byId[t.id] = t;
                    t.subs.forEach(function (s) { byId[s.id] = s; });
                });

                function lines() { return Array.prototype.slice.call(linesBox.querySelectorAll('.ecd-line')); }
                function money(n) { return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
                function plural(n) { return n + (n === 1 ? ' expense' : ' expenses'); }

                // Same rounding as ExpensePolicyService::price(): paise, quantity to 2 decimals.
                function priced(qty, rate) {
                    return Math.round(Math.round(qty * 100) * Math.round(rate * 100) / 100) / 100;
                }

                // Main type chosen → fill + show the Sub type select only when it has sub types.
                function onMainType(line) {
                    var main = mains[line.querySelector('.ecd-main-type').value];
                    var subCol = line.querySelector('.ecd-sub-col');
                    var sub = line.querySelector('.ecd-sub-type');
                    sub.innerHTML = '<option value="" disabled selected>-- Select --</option>';
                    var hasSubs = !!(main && main.subs.length);
                    if (hasSubs) {
                        main.subs.forEach(function (s) {
                            var o = document.createElement('option');
                            o.value = s.id; o.textContent = s.name;
                            sub.appendChild(o);
                        });
                    }
                    subCol.classList.toggle('d-none', !hasSubs);
                    sub.required = hasSubs;
                    line.querySelector('.ecd-type-value').value = main && !hasSubs ? main.id : '';
                    applyMode(line, main && !hasSubs ? main : null);
                }

                function onSubType(line) {
                    var t = byId[line.querySelector('.ecd-sub-type').value];
                    line.querySelector('.ecd-type-value').value = t ? t.id : '';
                    applyMode(line, t || null);
                }

                // Per-km type: show the km field and work the amount out (read-only); otherwise a typed amount.
                function applyMode(line, type) {
                    var perUnit = !!(type && type.mode === 'per_unit');
                    var qtyCol = line.querySelector('.ecd-qty-col');
                    var qty = line.querySelector('.ecd-qty');
                    var amount = line.querySelector('.ecd-amount');
                    var wasCalc = amount.readOnly;
                    qtyCol.classList.toggle('d-none', !perUnit);
                    qty.disabled = !perUnit;
                    qty.required = perUnit;
                    amount.readOnly = perUnit;
                    amount.required = !perUnit;
                    amount.classList.toggle('ecd-readonly', perUnit);
                    if (perUnit) {
                        var unit = type.unit || 'km';
                        line.querySelector('.ecd-unit-label').textContent = unit === 'km' ? 'Kilometres (km)' : 'Quantity (' + unit + ')';
                        qty.placeholder = '0 ' + unit;
                    } else {
                        qty.value = '';
                        if (wasCalc) amount.value = '';   // don't keep a calculated figure as a typed amount
                    }
                    calc(line);
                }

                function calc(line) {
                    var type = byId[line.querySelector('.ecd-type-value').value];
                    var note = line.querySelector('.ecd-calc');
                    if (!type || type.mode !== 'per_unit') { note.classList.add('d-none'); note.textContent = ''; return; }
                    var unit = type.unit || 'km';
                    var q = parseFloat(line.querySelector('.ecd-qty').value);
                    var amount = line.querySelector('.ecd-amount');
                    note.classList.remove('d-none');
                    if (!(type.rate > 0)) {
                        amount.value = '';
                        note.textContent = 'Rate per ' + unit + ' is not set for ' + type.name + ' — ask HR.';
                        return;
                    }
                    amount.value = q > 0 ? priced(q, type.rate).toFixed(2) : '';
                    note.textContent = (q > 0 ? q + ' ' + unit : unit) + ' × ' + money(type.rate) + (q > 0 ? ' = ' + money(priced(q, type.rate)) : ' per ' + unit);
                }

                function addLine(focus) {
                    if (lines().length >= maxItems) return;
                    var prev = lines().slice(-1)[0];
                    var node = tpl.content.firstElementChild.cloneNode(true);
                    // a new line starts on the previous line's date (most bills of a trip share it)
                    node.querySelector('.ecd-date').value = prev ? prev.querySelector('.ecd-date').value : today;
                    linesBox.appendChild(node);
                    refresh();
                    if (focus) node.querySelector('select').focus();
                }

                // Name every field items[i][…] in order so the server keys match the screen.
                function refresh() {
                    var all = lines();
                    var total = 0;
                    var advance = req.value === 'advance';
                    all.forEach(function (line, i) {
                        line.dataset.index = i;
                        line.querySelector('.ecd-line-title').textContent = 'Expense ' + (i + 1);
                        line.querySelector('.ecd-remove').disabled = all.length === 1;
                        line.querySelectorAll('[data-name]').forEach(function (el) {
                            var n = el.dataset.name;
                            el.name = 'items[' + i + '][' + n + ']' + (n === 'files' ? '[]' : '');
                        });
                        var date = line.querySelector('.ecd-date');
                        if (advance) { date.removeAttribute('max'); } else { date.max = today; }
                        total += parseFloat(line.querySelector('.ecd-amount').value) || 0;
                    });
                    form.querySelector('.ecd-count').textContent = all.length + ' of ' + maxItems;
                    form.querySelector('.ecd-total-count').textContent = plural(all.length);
                    form.querySelector('.ecd-total-amount').textContent = money(total);
                    submitText.textContent = verb + ' ' + plural(all.length);
                    addBtn.disabled = all.length >= maxItems;

                    var settle = req.value === 'settlement';
                    var bal = form.querySelector('.ecd-balance');
                    if (bal) bal.classList.toggle('d-none', !settle);
                    var sf = form.querySelector('.ecd-shortfall');
                    if (sf) sf.classList.toggle('d-none', !settle);
                }

                function clearErrors() {
                    alertBox.classList.add('d-none'); alertBox.textContent = '';
                    form.querySelectorAll('.ecd-err').forEach(function (e) { e.textContent = ''; });
                    form.querySelectorAll('.is-invalid').forEach(function (e) { e.classList.remove('is-invalid'); });
                    form.querySelectorAll('.ecd-line.has-error').forEach(function (e) { e.classList.remove('has-error'); });
                }

                function showGeneral(msg) { alertBox.textContent = msg; alertBox.classList.remove('d-none'); alertBox.scrollIntoView({ block: 'nearest' }); }

                // "items.1.amount" → line 2's amount; "items.0.files.1" → line 1's receipts; anything else → shared field / alert.
                function showErrors(errors) {
                    var first = null;
                    Object.keys(errors).forEach(function (key) {
                        var msg = errors[key][0];
                        var m = key.match(/^items\.(\d+)\.([a-z_]+)/);
                        var box = null;
                        if (m) {
                            var line = lines()[+m[1]];
                            if (line) {
                                line.classList.add('has-error');
                                box = line.querySelector('.ecd-err[data-field="' + m[2] + '"]');
                                // expense_type is a hidden field: mark the visible select instead
                                var input = m[2] === 'expense_type' ? line.querySelector('.ecd-main-type')
                                    : m[2] === 'sub_type' ? line.querySelector('.ecd-sub-type')
                                    : line.querySelector('[data-name="' + m[2] + '"]');
                                if (input) input.classList.add('is-invalid');
                            }
                        } else {
                            box = form.querySelector('.ecd-err[data-err="' + key + '"]');
                            var field = form.querySelector('[name="' + key + '"]');
                            if (field) field.classList.add('is-invalid');
                        }
                        if (box) { if (!box.textContent) box.textContent = msg; first = first || box; } else { showGeneral(msg); }
                    });
                    if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }

                // Quick checks before upload (the server re-checks everything).
                function precheck() {
                    var errors = {}, receipts = 0;
                    if (!req.value) errors.requirement_type = ['Select the requirement type.'];
                    var user = form.querySelector('[name="user_id"]');
                    if (user && !user.value) errors.user_id = ['Select an employee.'];
                    lines().forEach(function (line, i) {
                        var n = 'Expense ' + (i + 1);
                        var main = mains[line.querySelector('.ecd-main-type').value];
                        var type = byId[line.querySelector('.ecd-type-value').value];
                        if (!main) errors['items.' + i + '.expense_type'] = ['Select the expense type.'];
                        else if (main.subs.length && !type) errors['items.' + i + '.sub_type'] = ['Select the sub type.'];
                        if (type && type.mode === 'per_unit') {
                            if (!(type.rate > 0)) errors['items.' + i + '.quantity'] = ['Rate per ' + (type.unit || 'km') + ' is not set for ' + type.name + ' — ask HR.'];
                            else if (!(parseFloat(line.querySelector('.ecd-qty').value) > 0)) errors['items.' + i + '.quantity'] = ['Enter the ' + (type.unit || 'km') + '.'];
                        } else {
                            var amt = parseFloat(line.querySelector('.ecd-amount').value);
                            if (!(amt > 0)) errors['items.' + i + '.amount'] = ['Enter an amount greater than zero.'];
                        }
                        var d = line.querySelector('.ecd-date').value;
                        if (!d) errors['items.' + i + '.date'] = ['Pick the date.'];
                        else if (req.value && req.value !== 'advance' && d > today) errors['items.' + i + '.date'] = ['The date cannot be in the future.'];
                        var files = line.querySelector('.ecd-files').files;
                        receipts += files.length;
                        if (files.length > maxPerLine) errors['items.' + i + '.files'] = ['At most ' + maxPerLine + ' receipts per expense.'];
                        Array.prototype.forEach.call(files, function (f) {
                            if (f.size > 5 * 1024 * 1024) errors['items.' + i + '.files'] = [f.name + ' is larger than 5 MB.'];
                            else if (!/\.(jpe?g|png|pdf)$/i.test(f.name)) errors['items.' + i + '.files'] = [f.name + ': only JPG, PNG or PDF.'];
                        });
                    });
                    if (receipts > maxReceipts) errors.items = ['At most ' + maxReceipts + ' receipts in one claim — split it into two claims.'];
                    return errors;
                }

                // Employee picker (on behalf): searchable Select2, same look as the other on-behalf forms.
                var empSelect = form.querySelector('.ecd-employee');
                if (empSelect && window.jQuery && jQuery.fn.select2) {
                    var empOption = function (item) {
                        if (!item.id) return item.text;
                        var d = jQuery(item.element).data();
                        var name = String(d.name || '');
                        var row = jQuery('<span class="emp-opt"><span class="emp-opt-avatar"></span>' +
                            '<span class="emp-opt-text"><span class="emp-opt-name"></span><span class="emp-opt-email"></span></span></span>');
                        row.find('.emp-opt-avatar').text(name.split(' ').filter(Boolean).map(function (w) { return w[0]; }).join('').toUpperCase().substring(0, 2) || 'NA');
                        row.find('.emp-opt-name').text(name + (d.empid ? ' (' + d.empid + ')' : ''));
                        row.find('.emp-opt-email').text(d.email || '');
                        return row;
                    };
                    jQuery(empSelect).select2({
                        placeholder: 'Select employee',
                        width: '100%',
                        dropdownParent: jQuery(drawer),
                        dropdownCssClass: 'emp-opt-dropdown',
                        templateResult: empOption,
                        // search matches name, ID and email (the option text); the box shows name (ID)
                        templateSelection: function (item) {
                            if (!item.id) return item.text;
                            var d = jQuery(item.element).data();
                            return d.name + (d.empid ? ' (' + d.empid + ')' : '');
                        }
                    }).on('change', function () {
                        var box = form.querySelector('.ecd-err[data-err="user_id"]');
                        if (box && empSelect.value) { box.textContent = ''; empSelect.classList.remove('is-invalid'); }
                    });
                    jQuery(empSelect).next('.select2-container').addClass('emp-opt-select');
                }

                function reset() {
                    form.reset();
                    if (empSelect && window.jQuery && jQuery.fn.select2) jQuery(empSelect).val('').trigger('change.select2');
                    linesBox.innerHTML = '';
                    clearErrors();
                    addLine(false);
                }

                addBtn.addEventListener('click', function () { addLine(true); });
                linesBox.addEventListener('click', function (e) {
                    var btn = e.target.closest('.ecd-remove');
                    if (!btn || btn.disabled) return;
                    btn.closest('.ecd-line').remove();
                    refresh();
                });
                form.addEventListener('input', function (e) {
                    var line = e.target.closest('.ecd-line');
                    if (e.target.classList.contains('ecd-qty') && line) calc(line);
                    if (e.target.classList.contains('ecd-amount') || e.target.classList.contains('ecd-qty')) refresh();
                    if (e.target.classList.contains('is-invalid')) {
                        e.target.classList.remove('is-invalid');
                        var box = (line || form).querySelector('.ecd-err[data-' + (line ? 'field' : 'err') + '="' + (e.target.dataset.name || e.target.name) + '"]');
                        if (box) box.textContent = '';
                    }
                });
                form.addEventListener('change', function (e) {
                    if (e.target === req) refresh();
                    var tline = e.target.closest('.ecd-line');
                    if (tline && (e.target.classList.contains('ecd-main-type') || e.target.classList.contains('ecd-sub-type'))) {
                        if (e.target.classList.contains('ecd-main-type')) onMainType(tline); else onSubType(tline);
                        // picking a type clears that line's type / km / amount errors
                        ['expense_type', 'sub_type', 'quantity', 'amount'].forEach(function (f) {
                            var b = tline.querySelector('.ecd-err[data-field="' + f + '"]'); if (b) b.textContent = '';
                        });
                        e.target.classList.remove('is-invalid');
                        refresh();
                    }
                    if (e.target.classList.contains('ecd-files')) {
                        var n = e.target.files.length;
                        var hint = e.target.parentNode.querySelector('.ecd-hint');
                        hint.textContent = n ? n + (n === 1 ? ' file' : ' files') + ' selected' : 'Up to ' + maxPerLine + ' — JPG, PNG or PDF, 5 MB each';
                    }
                });
                drawer.addEventListener('hidden.bs.offcanvas', reset);

                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    if (busy) return;
                    clearErrors();
                    refresh();
                    var pre = precheck();
                    if (Object.keys(pre).length) { showErrors(pre); return; }

                    busy = true;
                    submitBtn.disabled = true;
                    var label = submitText.textContent;
                    submitText.textContent = 'Saving…';

                    fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    }).then(function (res) {
                        return res.json().catch(function () { return {}; }).then(function (body) { return { status: res.status, body: body }; });
                    }).then(function (r) {
                        if (r.status === 200 && r.body.success) {
                            if (window.toastr) toastr.success(r.body.message);
                            bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
                            setTimeout(function () { location.reload(); }, 1000);
                            return;
                        }
                        if (r.status === 413) { showGeneral('The receipts are too large to upload together. Attach fewer or smaller files.'); return; }
                        if (r.body.errors) { showErrors(r.body.errors); return; }
                        var msg = r.body.message || 'Something went wrong. Please try again.';
                        // "Expense 2: …" from the server → mark that line too
                        var m = msg.match(/^Expense (\d+):/);
                        if (m && lines()[+m[1] - 1]) lines()[+m[1] - 1].classList.add('has-error');
                        if (r.body.code === 'insufficient_balance' && form.querySelector('.ecd-shortfall')) {
                            msg += ' Tick the option below to pay the difference as a reimbursement.';
                        }
                        showGeneral(msg);
                    }).catch(function () {
                        showGeneral('Could not reach the server. Check your connection and try again.');
                    }).finally(function () {
                        busy = false;
                        submitBtn.disabled = false;
                        if (submitText.textContent === 'Saving…') submitText.textContent = label;
                    });
                });

                reset();
            });
        });
    </script>
@endonce
