{{--
    Behaviour for partials/assign-fields, shared by Payroll → Employee Payroll
    Structures and the employee wizard's salary step. Exposes
    window.PayrollAssignForm:
      reset()                 – blank form (today, "Initial", catalog defaults)
      fill(data)              – prefill from payroll-employee-structures.for-user
      load(userId, done)      – GET for-user, reset + fill, then done(data)
      refreshTotals()         – live "Total / Monthly CTC" line; false when over budget
      save(userId, opts)      – POST payroll-employee-structures.store
                                (opts.success(response), opts.error(xhr))
    Needs jQuery + toastr. Expects $structures (same as assign-fields).
--}}
<script>
    window.PayrollAssignForm = (function() {
        // Structure -> component defaults, keyed by structure id.
        const structureComponents = {
            @foreach ($structures as $s)
                {{ $s->id }}: [
                    @foreach ($s->components as $sc)
                        @php
                            // The template's own "% Of (Earnings)" override wins;
                            // falls back to the catalog default (same precedence
                            // as the per-employee override).
                            $scBaseIds = $sc->baseComponents->isNotEmpty()
                                ? $sc->baseComponents->pluck('id')
                                : $sc->component->baseComponents->pluck('id');
                        @endphp
                        {
                            id: {{ $sc->payroll_component_master_id }},
                            method: '{{ $sc->override_calculation_method ?? $sc->component->calculation_method }}',
                            amount: {{ $sc->override_amount ?? $sc->component->default_amount ?? 'null' }},
                            percentage: {{ $sc->override_percentage ?? $sc->component->percentage_value ?? 'null' }},
                            base_component_ids: [{{ $scBaseIds->implode(',') }}]
                        },
                    @endforeach
                ],
            @endforeach
        };

        const wrap = () => $('#payrollAssignFields');
        const money = n => '₹' + Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        // Monthly CTC is display only — Annual CTC is what is stored.
        function updateMonthlyCtcDisplay() {
            const annual = parseFloat($('#ctc').val()) || 0;
            $('#monthly_ctc_display').val((annual / 12).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
            refreshTotals();
        }

        // Live mirror of PayrollEmployeeStructureController::estimateMonthlyComponentsTotal()
        // (fixed rows summed; an Earning on "% Of" is a % of monthly CTC; other
        // % rows use the checked Earnings as base). The server re-checks on save.
        function computeMonthlyComponentsTotal() {
            const fixedAmounts = {};
            let total = 0;
            const rows = wrap().find('.component-row');

            rows.each(function() {
                const row = $(this);
                if (!row.find('.component-toggle').is(':checked')) return;
                if (row.find('.component-method').val() !== 'fixed_amount') return;
                const amt = parseFloat(row.find('.amount-field input').val()) || 0;
                fixedAmounts[row.data('component-id')] = amt;
                total += amt;
            });

            const monthlyCtc = (parseFloat($('#ctc').val()) || 0) / 12;
            rows.filter('[data-ctc-percent="1"]').each(function() {
                const row = $(this);
                if (!row.find('.component-toggle').is(':checked')) return;
                if (row.find('.component-method').val() !== 'percentage') return;
                const amt = monthlyCtc * (parseFloat(row.find('.percentage-field input').val()) || 0) / 100;
                fixedAmounts[row.data('component-id')] = amt;
                total += amt;
            });

            rows.each(function() {
                const row = $(this);
                if (!row.find('.component-toggle').is(':checked')) return;
                if (row.find('.component-method').val() !== 'percentage') return;
                if (String(row.data('ctc-percent')) === '1') return;
                const pct = parseFloat(row.find('.percentage-field input').val()) || 0;
                let base = 0;
                wrap().find('.base-components-row[data-component-id="' + row.data('component-id') + '"] input[type="checkbox"]:checked')
                    .each(function() { base += fixedAmounts[$(this).val()] || 0; });
                total += base * pct / 100;
            });

            return total;
        }

        function refreshTotals() {
            const monthlyCtc = (parseFloat($('#ctc').val()) || 0) / 12;
            const total = computeMonthlyComponentsTotal();
            const overBudget = total > monthlyCtc + 0.01;

            $('#componentsTotalDisplay').text(money(total));
            $('#componentsTotalCtcDisplay').text(money(monthlyCtc));
            $('#componentsTotalNotice').toggleClass('components-over-budget', overBudget);

            return !overBudget;
        }

        // "% Of (Earnings)" only offers Earnings enabled for this employee;
        // an unavailable base is un-checked so it is never submitted.
        function refreshBaseComponentOptions() {
            wrap().find('.base-comp-check[data-earning-id]').each(function() {
                const isEnabled = $('#assign_comp_' + $(this).data('earning-id')).is(':checked');
                $(this).toggle(isEnabled);
                if (!isEnabled) $(this).find('input[type="checkbox"]').prop('checked', false);
            });
        }

        function setBaseIds(componentId, ids) {
            const baseIds = (ids || []).map(String);
            wrap().find('.base-components-row[data-component-id="' + componentId + '"] input[type="checkbox"]')
                .each(function() { $(this).prop('checked', baseIds.includes(String($(this).val()))); });
        }

        function applyStructureTemplate(structureId) {
            const rows = wrap().find('.component-row');
            rows.find('.component-toggle').prop('checked', false);

            if (!structureId || !structureComponents[structureId]) {
                // Ad hoc — every component selectable again.
                rows.removeClass('component-row-locked').find('.component-toggle').prop('disabled', false);
                refreshBaseComponentOptions();
                refreshTotals();
                return;
            }

            // Only the template's components may be used: lock the rest.
            const allowedIds = structureComponents[structureId].map(c => c.id);
            rows.each(function() {
                const allowed = allowedIds.includes(parseInt($(this).data('component-id'), 10));
                $(this).toggleClass('component-row-locked', !allowed);
                $(this).find('.component-toggle').prop('disabled', !allowed);
            });

            structureComponents[structureId].forEach(function(comp) {
                const row = wrap().find('.component-row[data-component-id="' + comp.id + '"]');
                if (!row.length) return;
                row.find('.component-toggle').prop('checked', true);
                row.find('.component-method').val(comp.method).trigger('change');
                if (comp.method === 'percentage') {
                    row.find('.percentage-field input').val(comp.percentage);
                    setBaseIds(comp.id, comp.base_component_ids);
                } else {
                    row.find('.amount-field input').val(comp.amount);
                }
            });

            refreshBaseComponentOptions();
            refreshTotals();
        }

        function reset() {
            // Back to the page's defaults (catalog amounts / % / base choices).
            wrap().find('input, select, textarea').each(function() {
                if (this.type === 'checkbox' || this.type === 'radio') {
                    this.checked = this.defaultChecked;
                } else if (this.tagName === 'SELECT') {
                    $(this).find('option').each(function() { this.selected = this.defaultSelected; });
                } else {
                    this.value = this.defaultValue;
                }
            });
            wrap().find('.component-row .amount-field').show();
            wrap().find('.component-row .percentage-field').hide();
            wrap().find('.component-row').removeClass('component-row-locked').find('.component-toggle').prop('disabled', false);
            wrap().find('.base-components-row').hide();
            refreshBaseComponentOptions();
            wrap().find('.error-text').text('');
            $('#effective_from').val('{{ now()->toDateString() }}');
            $('#revision_type').val('initial');
            updateMonthlyCtcDisplay();
        }

        // data = payroll-employee-structures.for-user response data.
        function fill(d) {
            if (d.employee) {
                $('#assign_employee_display').val(d.employee.name + ' (' + d.employee.employee_id + ')');
            }
            if (!d.current) return;

            $('#ctc').val(d.current.ctc);
            $('#effective_from').val(d.current.effective_from);
            $('#revision_type').val('increment');

            (d.selected_component_ids || []).forEach(function(componentId) {
                $('#assign_comp_' + componentId).prop('checked', true);
            });

            $.each(d.overrides || {}, function(componentId, values) {
                const row = wrap().find('.component-row[data-component-id="' + componentId + '"]');
                if (!row.length) return;
                row.find('.component-method').val(values.calculation_method).trigger('change');
                if (values.calculation_method === 'percentage') {
                    row.find('.percentage-field input').val(values.percentage_value);
                    // The employee's own "% Of" choice replaces the catalog default.
                    setBaseIds(componentId, values.base_component_ids);
                } else {
                    row.find('.amount-field input').val(values.amount);
                }
            });

            refreshBaseComponentOptions();
            updateMonthlyCtcDisplay();
        }

        function load(userId, done) {
            $.ajax({
                url: '{{ url("payroll-employee-structures/for-user") }}/' + userId,
                type: 'GET',
                success: function(response) {
                    if (!response.success) return;
                    reset();
                    fill(response.data);
                    if (done) done(response.data);
                },
                error: function() {
                    toastr.error('Failed to load the employee\'s salary structure.');
                }
            });
        }

        function showErrors(errors) {
            wrap().find('.error-text').text('');
            $.each(errors || {}, function(key, value) {
                wrap().find('.' + key.replace(/\./g, '_') + '_error').text(Array.isArray(value) ? value[0] : value);
            });
        }

        function save(userId, opts) {
            opts = opts || {};
            wrap().find('.error-text').text('');

            if (!refreshTotals()) {
                wrap().find('.components_error').text('Selected components exceed the Monthly CTC — reduce the amounts/percentages or increase the CTC.');
                toastr.error('Monthly Components exceed the Monthly CTC.');
                if (opts.error) opts.error(null);
                return;
            }

            const data = wrap().find(':input').serializeArray();
            data.push({name: 'user_id', value: userId});
            data.push({name: '_token', value: '{{ csrf_token() }}'});

            $.ajax({
                url: '{{ route("payroll-employee-structures.store") }}',
                type: 'POST',
                data: $.param(data),
                success: function(response) {
                    if (response.success) {
                        if (opts.success) opts.success(response);
                    } else if (opts.error) {
                        opts.error(null);
                    }
                },
                error: function(xhr) {
                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                        showErrors(xhr.responseJSON.errors);
                        toastr.error('Please fix the salary errors');
                    } else {
                        toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the salary structure');
                    }
                    if (opts.error) opts.error(xhr);
                }
            });
        }

        $(function() {
            if (!wrap().length) return;

            $('#ctc').on('input change', updateMonthlyCtcDisplay);
            wrap().on('input change', '.component-toggle, .component-method, .amount-field input, .percentage-field input, .base-comp-check input', refreshTotals);
            wrap().on('change', '.component-method', function() {
                const row = $(this).closest('.component-row');
                const isPercentage = $(this).val() === 'percentage';
                row.find('.amount-field').toggle(!isPercentage);
                row.find('.percentage-field').toggle(isPercentage);
                wrap().find('.base-components-row[data-component-id="' + row.data('component-id') + '"]').toggle(isPercentage);
                if (isPercentage) refreshBaseComponentOptions();
            });
            wrap().on('change', '.component-toggle', refreshBaseComponentOptions);
            $('#payroll_structure_id').on('change', function() { applyStructureTemplate($(this).val()); });

            reset();
        });

        return {reset, fill, load, refreshTotals, showErrors, save};
    })();
</script>
