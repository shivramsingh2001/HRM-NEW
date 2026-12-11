@extends('client.layout.master')

@section('style')
<style>
    /* ==================== ALL-BLUE THEME ==================== */
    #assignmentsTable .badge { font-size: 10px; padding: 3px 9px; font-weight: 700; }
    #assignmentsTable .badge.bg-success { background-color: #0D6EFD !important; }
    #assignmentsTable .badge.bg-warning { background-color: #93c5fd !important; color: #0D6EFD !important; }

    /* search bar */
    .structure-search { position: relative; max-width: 360px; }
    .structure-search input {
        padding-left: 34px !important; border-radius: 999px; border: 1px solid #dfe5f0; font-size: 12px;
        background: #fff; transition: all .15s;
    }
    .structure-search input:focus {
        border-color: #0D6EFD; box-shadow: 0 0 0 .18rem rgba(13, 110, 253, .12); outline: none;
    }
    .structure-search i {
        position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #93a1b8; font-size: 13px;
    }
    .structure-search .btn-search {
        border-radius: 999px; background: #0D6EFD; border-color: #0D6EFD; color: #fff; font-size: 11.5px; padding: 6px 16px;
    }
    .structure-search .btn-search:hover { background: #0B5ED7; border-color: #0B5ED7; }

    /* action buttons */
    .btn-icon-view, .btn-icon-revise {
        height: 30px; padding: 0 10px; font-size: 11px; font-weight: 600;
        display: inline-flex; align-items: center; justify-content: center; gap: 5px;
        border-radius: 8px; border: 1px solid; transition: all .15s;
    }
    .btn-icon-view { border-color: #bfd3f7; background: #eef3fd; color: var(--icon-color, #0D6EFD); }
    .btn-icon-view:hover { background: #dbe6fb; border-color: #0D6EFD; }
    .btn-icon-revise { border-color: #0D6EFD; background: #0D6EFD; color: #fff; margin-left: 6px; }
    .btn-icon-revise:hover { background: #0B5ED7; border-color: #0B5ED7; color: #fff; }
    .btn-icon-view i, .btn-icon-revise i { font-size: 12px; }

    /* ==================== VIEW DRAWER (read-only breakdown) ==================== */
    .view-drawer { width: 480px; max-width: 92vw; }
    .view-drawer .offcanvas-header { padding: 8px 14px; border-bottom: 1px solid #eaeef5; }
    .view-drawer .offcanvas-header h5 { font-size: 13px; font-weight: 700; margin: 0; color: #1a2236; }
    .view-drawer .offcanvas-body { padding: 10px 14px; }
    .view-drawer .breakdown-card { background: #fbfcfe; border: 1px solid #eaeef5; border-radius: 8px; padding: 10px; margin-bottom: 8px; }
    .view-drawer .breakdown-card h6 { font-size: 10px; font-weight: 700; color: #1a2236; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 6px; }
    .view-drawer .breakdown-row { display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px solid #f4f6fb; font-size: 11.5px; }
    .view-drawer .breakdown-row:last-child { border-bottom: none; }
    .view-drawer .breakdown-row .label { color: #1a2236; font-weight: 500; }
    .view-drawer .breakdown-row .value { font-weight: 700; color: #0D6EFD; }
    .view-drawer .breakdown-row.breakdown-total { border-top: 1px dashed #dfe5f0; margin-top: 2px; }
    .view-drawer .breakdown-row.breakdown-total .label { font-weight: 700; }
    .view-drawer .breakdown-summary { background: #EFF6FF; border-color: #cfe0fb; }

    /* ==================== ASSIGN/REVISE DRAWER ==================== */
    .structure-drawer { width: 720px; max-width: 94vw; }
    .structure-drawer .offcanvas-header { padding: 8px 14px; border-bottom: 1px solid #eaeef5; }
    .structure-drawer .offcanvas-header h5 { font-size: 13px; font-weight: 700; margin: 0; color: #1a2236; }
    .structure-drawer .offcanvas-body { padding: 10px 14px; }
    /* The form itself: partials/assign-styles (shared with the employee wizard). */
    .structure-drawer .btn { padding: 4px 12px; font-size: 11px; border-radius: 7px; }
    .structure-drawer .btn-primary { background: #0D6EFD; border-color: #0D6EFD; }
    .structure-drawer .btn-primary:hover { background: #0B5ED7; border-color: #0B5ED7; }
    .structure-drawer .btn-modal-cancel { background: #f4f6fb; border-color: #dfe5f0; color: #475569; }
    .structure-drawer .btn-modal-cancel:hover { background: #EFF6FF; border-color: #0D6EFD; color: #0D6EFD; }
</style>
@include('client.payroll.employee-structures.partials.assign-styles')
@endsection

@php
    $user = Auth::user();
    $role = $user->role;
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Employee Payroll Structures (Dynamic)" current="Employee Payroll Structures">
        <x-slot:actions>
            <div class="hstack gap-2">
                @if (in_array($role, ['admin', 'hr']))
                    <a href="#" class="btn btn-primary btn-sm" id="assignStructureBtn">
                        <i class="feather-plus me-1"></i>Assign Structure
                    </a>
                @endif
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        <x-ui.filter-card title="Search Employees">
<form method="GET">
            <div class="structure-search d-inline-flex align-items-center gap-2">
                <div class="position-relative flex-grow-1">
                    <i class="feather-search"></i>
                    <input type="text" name="search" class="form-control" placeholder="Search by name or employee ID..." value="{{ request('search') }}">
                </div>
                <button type="submit" class="btn btn-search">Search</button>
            </div>
        </form>
</x-ui.filter-card>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0" id="assignmentsTable">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>CTC</th>
                                <th>Effective From</th>
                                <th>Revision Type</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($employees as $employee)
                                @php $structure = $currentStructures->get($employee->id); @endphp
                                <tr>
                                    <td>
                                        <div class="employee-info">
                                            <div class="employee-avatar"
                                                style="background:#0D6EFD;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;">
                                                {{ strtoupper(substr($employee->name, 0, 2)) }}</div>
                                            <div class="employee-details">
                                                <div class="employee-name">{{ $employee->name }}</div>
                                                <div class="employee-email">{{ $employee->employee_id }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $structure ? '₹' . number_format($structure->ctc, 2) : '—' }}</td>
                                    <td>{{ $structure ? $structure->effective_from->format('d M Y') : '—' }}</td>
                                    <td>{{ $structure ? ucfirst($structure->revision_type) : '—' }}</td>
                                    <td>
                                        @if ($structure)
                                            <span class="badge bg-success">Assigned</span>
                                        @else
                                            <span class="badge bg-warning">Not assigned</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if ($structure)
                                            <a href="#" class="btn-icon-view view-structure" data-id="{{ $structure->id }}">
                                                <i class="feather feather-eye"></i> View
                                            </a>
                                        @endif
                                        <a href="#" class="btn-icon-revise assign-structure" data-user-id="{{ $employee->id }}">
                                            <i class="feather feather-edit-3"></i> {{ $structure ? 'Revise' : 'Assign' }}
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No employees found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{ $employees->links() }}
    </div>
@endsection

@section('create-modal')
    <div class="offcanvas offcanvas-end view-drawer" tabindex="-1" id="viewDrawer" aria-labelledby="viewDrawerLabel">
        <div class="offcanvas-header">
            <h5 id="viewDrawerLabel">Payroll Structure</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <div class="employee-info mb-3" id="viewEmployeeInfo"></div>

            <div id="viewBreakdownContainer"></div>

            <div class="alert alert-info" style="font-size:11px;">
                <i class="feather-info me-1"></i> These are the configured values from the dynamic catalog. Actual
                payslip amounts are prorated by attendance when payroll is processed through the dynamic engine.
            </div>

            <a href="#" class="btn btn-icon-revise" id="viewReviseBtn" style="margin-left:0;">
                <i class="feather feather-edit-3"></i> Revise
            </a>
        </div>
    </div>

    <div class="offcanvas offcanvas-end structure-drawer" tabindex="-1" id="assignDrawer" aria-labelledby="assignDrawerLabel">
        <div class="offcanvas-header">
            <h5 id="assignDrawerLabel">Assign Dynamic Payroll Structure</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <div id="assignCurrentNotice" class="alert alert-info d-none" style="font-size:11px;"></div>
            <div id="assignFormError" class="alert alert-danger d-none"></div>

            <form id="assignForm">
                @csrf
                <input type="hidden" name="user_id" id="assign_user_id">

                @include('client.payroll.employee-structures.partials.assign-fields')

                <div class="row">
                    <div class="col-6">
                        <button type="submit" class="btn btn-primary" id="assignSubmitBtn">
                            <i class="feather-save me-2"></i>Save Assignment
                        </button>
                    </div>
                    <div class="col-6">
                        <a href="#" class="btn btn-modal-cancel float-end" data-bs-dismiss="offcanvas">
                            <i class="feather-x me-2"></i>Cancel
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('script-area')
@include('client.payroll.employee-structures.partials.assign-script')
<script>

    $(document).ready(function() {
        const drawerEl = document.getElementById('assignDrawer');
        const drawer = drawerEl ? bootstrap.Offcanvas.getOrCreateInstance(drawerEl) : null;

        const viewDrawerEl = document.getElementById('viewDrawer');
        const viewDrawer = viewDrawerEl ? bootstrap.Offcanvas.getOrCreateInstance(viewDrawerEl) : null;
        const typeLabels = {
            earning: 'Earnings',
            deduction: 'Deductions',
            employer_contribution: 'Employer Contributions',
            reimbursement: 'Reimbursements'
        };

        $(document).on('click', '.view-structure', function(e) {
            e.preventDefault();
            const id = $(this).data('id');

            $.ajax({
                url: '{{ url("payroll-employee-structures") }}/' + id,
                type: 'GET',
                success: function(response) {
                    if (!response.success) return;
                    const d = response.data;

                    $('#viewDrawerLabel').text('Payroll Structure — ' + d.employee.name);
                    $('#viewEmployeeInfo').html(
                        '<div class="employee-avatar" style="background:#0D6EFD;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;">' +
                        d.employee.name.substring(0, 2).toUpperCase() + '</div>' +
                        '<div class="employee-details">' +
                        '<div class="employee-name">' + d.employee.name + ' <small class="text-muted">(' + d.employee.employee_id + ')</small></div>' +
                        '<div class="employee-email">Effective ' + d.effective_from +
                        (d.is_current ? ' (current)' : ' – ' + d.effective_to) +
                        ' · CTC ₹' + Number(d.ctc).toLocaleString('en-IN', {minimumFractionDigits: 2}) +
                        ' · ' + d.revision_type + '</div>' +
                        '</div>'
                    );

                    const grouped = {};
                    (d.components || []).forEach(function(c) {
                        grouped[c.type] = grouped[c.type] || [];
                        grouped[c.type].push(c);
                    });

                    // Rupee amounts per month, worked out by the payroll engine
                    // (PayrollCalculationEngine::structureMonthlyAmounts) — the
                    // full-month figure before attendance, not the raw %.
                    const rupees = function(n) {
                        return '₹' + Number(n || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    };
                    const totalLabels = {
                        earning: 'Gross Earnings',
                        deduction: 'Total Deductions',
                        employer_contribution: 'Total Employer Contributions',
                        reimbursement: 'Total Reimbursements'
                    };

                    let html = '';
                    $.each(typeLabels, function(type, label) {
                        if (!grouped[type] || !grouped[type].length) return;

                        let sectionTotal = 0;
                        html += '<div class="breakdown-card"><h6>' + label + ' <span class="text-muted fw-normal text-lowercase">(per month)</span></h6>';
                        grouped[type].forEach(function(c) {
                            sectionTotal += Number(c.monthly_amount || 0);
                            html += '<div class="breakdown-row"><span class="label">' + $('<div>').text(c.name).html() + '</span><span class="value">' + rupees(c.monthly_amount) + '</span></div>';
                        });
                        html += '<div class="breakdown-row breakdown-total"><span class="label">' + totalLabels[type] + '</span><span class="value">' + rupees(sectionTotal) + '</span></div>';
                        html += '</div>';
                    });

                    const m = d.monthly || {};
                    html += '<div class="breakdown-card breakdown-summary"><h6>Monthly Summary</h6>' +
                        '<div class="breakdown-row"><span class="label">Monthly CTC</span><span class="value">' + rupees(m.ctc) + '</span></div>' +
                        '<div class="breakdown-row"><span class="label">Gross Earnings</span><span class="value">' + rupees(m.gross) + '</span></div>' +
                        '<div class="breakdown-row"><span class="label">Less: Deductions</span><span class="value">' + rupees(m.deductions) + '</span></div>' +
                        '<div class="breakdown-row breakdown-total"><span class="label">Net Take-home</span><span class="value">' + rupees(m.net) + '</span></div>' +
                        '</div>' +
                        '<div class="text-muted" style="font-size:10.5px;">Full-month amounts before attendance — the payslip can be lower for unpaid leave / LOP days.</div>';

                    $('#viewBreakdownContainer').html(html);

                    $('#viewReviseBtn').data('user-id', d.user_id);

                    viewDrawer && viewDrawer.show();
                },
                error: function() {
                    toastr.error('Failed to load structure details.');
                }
            });
        });

        $('#viewReviseBtn').on('click', function(e) {
            e.preventDefault();
            const userId = $(this).data('user-id');
            viewDrawer && viewDrawer.hide();
            openAssignDrawerForUser(userId);
        });

        // Assign / Revise: the form and its rules are the shared
        // partials/assign-fields + assign-script (also used by the employee
        // wizard's salary step).
        function openAssignDrawerForUser(userId) {
            $('#assignFormError').addClass('d-none').text('');
            $('#assignCurrentNotice').addClass('d-none').text('');

            PayrollAssignForm.load(userId, function(d) {
                $('#assign_user_id').val(d.employee.id);

                if (d.current) {
                    $('#assignCurrentNotice').removeClass('d-none').html(
                        '<i class="feather-info me-1"></i> This employee already has a structure effective ' +
                        d.current.effective_from_display + ' (CTC ₹' + Number(d.current.ctc).toLocaleString('en-IN', {minimumFractionDigits: 2}) + '). ' +
                        'Saving below creates a new version and supersedes it.'
                    );
                    $('#assignDrawerLabel').text('Revise Dynamic Payroll Structure');
                } else {
                    $('#assignDrawerLabel').text('Assign Dynamic Payroll Structure');
                }

                drawer && drawer.show();
            });
        }


        $('#assignStructureBtn').on('click', function(e) {
            e.preventDefault();
            // No specific employee context — the header button just resets
            // and opens; the drawer requires selecting a row's Assign/Revise
            // to pick an employee since assignment is always per-employee.
            toastr.info('Pick "Assign" / "Revise" next to an employee below.');
        });

        $(document).on('click', '.assign-structure', function(e) {
            e.preventDefault();
            openAssignDrawerForUser($(this).data('user-id'));
        });

        $('#assignForm').on('submit', function(e) {
            e.preventDefault();
            $('#assignFormError').addClass('d-none').text('');

            PayrollAssignForm.save($('#assign_user_id').val(), {
                success: function(response) {
                    drawer && drawer.hide();
                    toastr.success(response.message);
                    setTimeout(() => location.reload(), 1200);
                },
                error: function(xhr) {
                    if (xhr && xhr.status !== 422) {
                        $('#assignFormError').removeClass('d-none').text(xhr.responseJSON?.message || 'Something went wrong.');
                    }
                }
            });
        });

        if (typeof toastr !== 'undefined') {
            toastr.options = {
                closeButton: true,
                progressBar: true,
                positionClass: 'toast-top-right',
                timeOut: '3000'
            };
        }
    });
</script>
@endsection
