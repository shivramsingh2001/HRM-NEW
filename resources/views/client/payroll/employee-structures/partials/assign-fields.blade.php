{{--
    The "Assign Dynamic Payroll Structure" form fields, shared by
    Payroll → Employee Payroll Structures (Assign/Revise drawer) and the
    employee wizard's salary step (Add / Edit Employee, step 6). Both post the
    same fields to payroll-employee-structures.store. No <form> tag here: the
    drawer wraps it in its own form, the wizard sits inside the employee form.
    Behaviour: partials/assign-script (window.PayrollAssignForm).

    Expects: $structures, $components (PayrollStructureAssignmentService::assignFormData()).
    Optional: $showEmployee (default true) — the read-only Employee box.
--}}
@php $showEmployee = $showEmployee ?? true; @endphp
<div class="payroll-assign-fields" id="payrollAssignFields">
    <div class="form-section">
        <h6>Assignment</h6>
        <div class="row">
            @if ($showEmployee)
                <div class="col-md-6 mb-3">
                    <label>Employee</label>
                    <input type="text" class="form-control" id="assign_employee_display" readonly>
                </div>
            @endif
            <div class="col-md-6 mb-3">
                <label for="payroll_structure_id">Start From Structure Template</label>
                <select class="form-control" name="payroll_structure_id" id="payroll_structure_id">
                    <option value="">-- Ad hoc (pick components below) --</option>
                    @foreach ($structures as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label for="ctc">Annual CTC (₹) *</label>
                <input type="number" step="0.01" class="form-control" name="ctc" id="ctc" required>
                <small class="text-danger error-text ctc_error"></small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="monthly_ctc_display">Monthly CTC (₹)</label>
                <input type="text" class="form-control" id="monthly_ctc_display" readonly tabindex="-1">
            </div>
            <div class="col-md-6 mb-3">
                <label for="effective_from">Effective From *</label>
                <input type="date" class="form-control" name="effective_from" id="effective_from" required>
                <small class="text-danger error-text effective_from_error"></small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="revision_type">Revision Type *</label>
                <select class="form-control" name="revision_type" id="revision_type" required>
                    <option value="initial">Initial</option>
                    <option value="increment">Increment</option>
                    <option value="promotion">Promotion</option>
                    <option value="demotion">Demotion</option>
                    <option value="correction">Correction</option>
                    <option value="transfer">Transfer</option>
                </select>
            </div>
            <div class="col-12 mb-3">
                <label for="revision_reason">Reason</label>
                <input type="text" class="form-control" name="revision_reason" id="revision_reason" placeholder="e.g. Annual increment FY26-27">
            </div>
        </div>
    </div>

    <div class="form-section">
        <h6>Monthly Components</h6>
        <div id="componentsTotalNotice" class="mb-2" style="font-size:10.5px;font-weight:600;">
            Total: <span id="componentsTotalDisplay">₹0.00</span> / Monthly CTC <span id="componentsTotalCtcDisplay">₹0.00</span>
        </div>
        <div id="componentsError" class="text-danger error-text components_error mb-2"></div>
        @php $earningComponents = $components->where('component_type', 'earning'); @endphp
        @if ($components->isEmpty())
            <div class="text-muted" style="font-size:11px;">No active salary components yet — add them under Payroll → Salary Components.</div>
        @endif
        @foreach (['earning' => 'Earnings', 'deduction' => 'Deductions', 'employer_contribution' => 'Employer Contributions', 'reimbursement' => 'Reimbursements'] as $type => $label)
            @php $typeComponents = $components->where('component_type', $type); @endphp
            @if ($typeComponents->isNotEmpty())
                <div class="mb-2">
                    <div class="text-muted fw-semibold" style="font-size:9.5px;text-transform:uppercase;">{{ $label }}</div>
                    @foreach ($typeComponents as $c)
                        <div class="component-row" data-component-id="{{ $c->id }}" data-ctc-percent="{{ $type === 'earning' && ! $c->calculation_base ? 1 : 0 }}">
                            <div class="form-check mb-0">
                                <input type="checkbox" class="form-check-input component-toggle"
                                    name="components[{{ $c->id }}][enabled]" value="1"
                                    id="assign_comp_{{ $c->id }}">
                            </div>
                            <div class="comp-name">
                                <label for="assign_comp_{{ $c->id }}" class="mb-0">{{ $c->name }}</label>
                            </div>
                            <div class="method-field">
                                <select class="form-control component-method" name="components[{{ $c->id }}][calculation_method]">
                                    <option value="fixed_amount">Fixed ₹</option>
                                    <option value="percentage">% Of</option>
                                </select>
                            </div>
                            <div class="value-field amount-field">
                                <input type="number" step="0.01" min="0" class="form-control"
                                    name="components[{{ $c->id }}][amount]"
                                    value="{{ $c->default_amount }}" placeholder="Amount">
                            </div>
                            <div class="value-field percentage-field" style="display:none;">
                                <input type="number" step="0.001" min="0" max="100" class="form-control"
                                    name="components[{{ $c->id }}][percentage_value]"
                                    value="{{ $c->percentage_value }}" placeholder="{{ $type === 'earning' && ! $c->calculation_base ? '% of CTC' : '%' }}">
                            </div>
                        </div>
                        @if ($earningComponents->isNotEmpty() && in_array($type, ['deduction', 'employer_contribution']))
                            {{-- Deductions / Employer Contributions on "% Of": which Earnings
                                 the percentage is taken on (e.g. 12% of Basic + HRA), submitted as
                                 components[id][base_component_ids][]. Pre-checked from the
                                 catalog default, or the employee's own assignment when revising.
                                 Shown only while this row's method is "% Of". --}}
                            <div class="base-components-row" data-component-id="{{ $c->id }}" style="display:none;">
                                <span class="base-components-label">% Of (Earnings):</span>
                                @foreach ($earningComponents as $ec)
                                    @if ($ec->id !== $c->id)
                                        <label class="base-comp-check" data-earning-id="{{ $ec->id }}">
                                            <input type="checkbox"
                                                name="components[{{ $c->id }}][base_component_ids][]"
                                                value="{{ $ec->id }}"
                                                {{ $c->baseComponents->contains('id', $ec->id) ? 'checked' : '' }}>
                                            {{ $ec->name }}
                                        </label>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>
</div>
