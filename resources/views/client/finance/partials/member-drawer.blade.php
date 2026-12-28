{{-- Add / Edit finance member. New: openFinanceMember(); existing: openFinanceMember(memberJson). --}}
<x-ui.drawer id="financeDrawer" title="Add Member" subtitle="Finance access is added on top of the person's normal role." width="460px">
    <form id="financeForm" autocomplete="off">
        <div class="mb-3">
            <label class="fw-semibold" style="font-size:11.5px;">Employee <span class="text-danger">*</span></label>
            <div id="financeUserPick">
                <select class="form-control" name="user_id" id="financeUser" style="width:100%;">
                    <option value="">-- Select employee --</option>
                    @foreach ($candidates as $candidate)
                        <option value="{{ $candidate->id }}">{{ $candidate->name }}{{ $candidate->employee_id ? ' ('.$candidate->employee_id.')' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <input type="text" class="form-control d-none" id="financeUserName" disabled>
        </div>
        <div class="mb-3">
            <label class="fw-semibold" style="font-size:11.5px;">Finance Level <span class="text-danger">*</span></label>
            <select class="form-control" name="level" id="financeLevel">
                <option value="employee">Finance Employee — checks records</option>
                @if ($canManageManagers)
                    <option value="manager">Finance Manager — full finance access</option>
                @endif
            </select>
        </div>
        <div id="financeEmployeeFields">
            <div class="mb-3">
                <label class="fw-semibold" style="font-size:11.5px;">Reports To (Finance Manager)</label>
                <select class="form-control" name="finance_manager_id">
                    <option value="">All Finance Managers</option>
                    @foreach ($financeManagers as $manager)
                        <option value="{{ $manager->id }}">{{ $manager->name }}</option>
                    @endforeach
                </select>
                <small class="fin-sub">Separate from the normal reporting head.</small>
            </div>
            <label class="fw-semibold" style="font-size:11.5px;">Extra Access</label>
            @foreach (['can_view_salary' => 'View and verify salaries', 'can_settle' => 'Settle payments', 'can_export' => 'Finance reports and export'] as $field => $label)
                <div class="form-check mb-1">
                    <input type="checkbox" class="form-check-input" name="{{ $field }}" value="1" id="fin_{{ $field }}">
                    <label class="form-check-label" style="font-size:12px;" for="fin_{{ $field }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>
        <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary btn-sm" id="financeSave"><i class="feather-check me-1"></i> Save</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
        </div>
    </form>
</x-ui.drawer>

@push('finance-scripts')
    <script>
        (function () {
            const form = document.getElementById('financeForm');
            const level = document.getElementById('financeLevel');
            const url = "{{ route('finance.team.store') }}";
            let editing = null;

            $('#financeUser').select2({ dropdownParent: $('#financeDrawer'), width: '100%' });

            function send(target, data, button) {
                if (button) button.disabled = true;
                $.ajax({
                    url: target, type: 'POST', data: data,
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
                    success: r => { toastr.success(r.message); setTimeout(() => location.reload(), 700); },
                    error: x => {
                        const errors = x.responseJSON?.errors;
                        toastr.error(errors ? Object.values(errors)[0][0] : (x.responseJSON?.message || 'Something went wrong. Please try again.'));
                        if (button) button.disabled = false;
                    },
                });
            }

            const showLevel = () => document.getElementById('financeEmployeeFields').classList.toggle('d-none', level.value === 'manager');
            level.addEventListener('change', showLevel);

            window.openFinanceMember = function (member) {
                editing = member || null;
                form.reset();
                $('#financeUser').val('').trigger('change').prop('disabled', !!member);
                document.getElementById('financeUserPick').classList.toggle('d-none', !!member);
                document.getElementById('financeUserName').classList.toggle('d-none', !member);
                document.getElementById('financeUserName').value = member ? member.name : '';
                document.getElementById('financeDrawerLabel').textContent = member ? 'Edit Finance Access' : 'Add Member';
                if (member) {
                    level.value = member.level;
                    form.elements.finance_manager_id.value = member.finance_manager_id ?? '';
                    ['can_view_salary', 'can_settle', 'can_export'].forEach(f => { form.elements[f].checked = !!member[f]; });
                }
                showLevel();
                bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('financeDrawer')).show();
            };

            window.setFinanceStatus = function (id, status) {
                if (status === 'inactive' && !confirm('Switch off this person\'s finance access?')) return;
                send(url + '/' + id + '/status', { status: status });
            };

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                send(editing ? url + '/' + editing.id : url, $(form).serialize(), document.getElementById('financeSave'));
            });
        })();
    </script>
@endpush
