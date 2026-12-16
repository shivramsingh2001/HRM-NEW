@extends('client.layout.master')

@section('style')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <style>
        .sr-page .content-area-body { padding: 10px 14px !important; }
        .sr-page .nav-tabs .nav-link { padding: 8px 14px; font-size: 13px; font-weight: 600; }
        .sr-page .nav-tabs .count { font-size: 10px; font-weight: 700; color: #fff; background: var(--primary, #0D6EFD); border-radius: 999px; padding: 1px 7px; margin-left: 4px; }
        /* Shift Request Rules strip */
        .sr-policy { background: #fff; border: 1px solid var(--border, #e2e8f0); border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; box-shadow: var(--shadow-sm); }
        .sr-policy-title { font-size: 12px; font-weight: 700; color: #0f172a; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
        .sr-policy-title i { color: var(--icon-color, #0D6EFD); }
        .sr-policy-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; }
        .sr-rule { display: flex; align-items: center; gap: 8px; background: var(--primary-light, #EFF6FF); border: 1px solid #dbeafe; border-radius: 8px; padding: 7px 10px; }
        .sr-rule-icon { width: 28px; height: 28px; flex-shrink: 0; border-radius: 50%; background: #fff; color: var(--icon-color, #0D6EFD); display: inline-flex; align-items: center; justify-content: center; font-size: 13px; }
        .sr-rule-text { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
        .sr-rule-text strong { font-size: 13px; color: #0f172a; }
        .sr-rule-text small { font-size: 10.5px; color: #64748b; }
        .sr-rule.is-on { background: #f0fdf4; border-color: #bbf7d0; }
        .sr-rule.is-on .sr-rule-icon, .sr-rule.is-on strong { color: #16a34a; }
        .sr-rule.is-off { background: #fef2f2; border-color: #fecaca; }
        .sr-rule.is-off .sr-rule-icon, .sr-rule.is-off strong { color: #dc2626; }
        .sr-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 6px; border-left: 3px solid var(--c, #4f46e5); background: #f8fafc; }
        .sr-arrow { color: #94a3b8; margin: 0 4px; }
        .sr-no { font-weight: 700; color: var(--primary, #0D6EFD); cursor: pointer; }
        .sr-sub { font-size: 10px; color: #64748b; }
        .sr-timeline { list-style: none; padding: 0; margin: 0; }
        .sr-timeline li { border-left: 2px solid var(--primary-light, #EFF6FF); padding: 2px 0 10px 12px; position: relative; font-size: 12px; }
        .sr-timeline li::before { content: ''; position: absolute; left: -5px; top: 6px; width: 8px; height: 8px; border-radius: 50%; background: var(--primary, #0D6EFD); }
        .sr-timeline .meta { font-size: 10.5px; color: #64748b; }
        .sr-kv { font-size: 12px; } .sr-kv td { padding: 3px 6px; } .sr-kv td:first-child { color: #64748b; width: 34%; }
        .msg-box { font-size: 12px; padding: 6px 10px; border-radius: 8px; margin-bottom: 6px; }
        .msg-box.err { background: #fef2f2; color: #b91c1c; }
        .msg-box.warn { background: #fffbeb; color: #92400e; }
        .sr-preview table { font-size: 12px; margin-bottom: 6px; }
        .sr-preview .chg { color: var(--primary, #0D6EFD); font-weight: 600; }
        /* ---- New Shift Request modal (2026-12-03) ---- */
        .sr-modal-dialog { max-width: 560px; }
        .sr-modal .modal-content { border-radius: 12px; }
        .sr-modal .modal-header { padding: 10px 14px; border-bottom: 1px solid #eaeef5; }
        .sr-modal .modal-body { padding: 12px 14px 14px; }
        .sr-modal-icon { width: 30px; height: 30px; border-radius: 8px; background: #EFF6FF; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .sr-modal-icon i { font-size: 14px; color: var(--icon-color, #0D6EFD); }
        .sr-modal-sub { display: block; font-size: 10.5px; font-weight: 400; color: #64748b; line-height: 1.3; }
        .sr-modal .form-label { display: flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; color: #334155; margin-bottom: 3px; flex-wrap: wrap; }
        .sr-modal .form-label i { font-size: 11px; color: var(--icon-color, #0D6EFD); }
        .sr-modal .form-control, .sr-modal .form-select { font-size: 11.5px; }
        .sr-modal textarea.form-control { resize: vertical; min-height: 52px; }
        .sr-counter { text-align: right; font-size: 9.5px; color: #94a3b8; margin-top: 2px; }
        .sr-types { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; margin-bottom: 12px; }
        .sr-type { display: flex; align-items: center; gap: 9px; text-align: left; padding: 8px 10px; border: 1px solid #dfe5f0 !important; border-radius: 10px; background: #fff; color: #334155; white-space: normal; }
        .sr-type .ic { width: 28px; height: 28px; border-radius: 8px; background: #EFF6FF; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .sr-type .ic i { font-size: 13px; color: var(--icon-color, #0D6EFD); }
        .sr-type strong { display: block; font-size: 11.5px; font-weight: 700; color: #0f172a; line-height: 1.25; }
        .sr-type small { display: block; font-size: 10px; color: #64748b; line-height: 1.3; }
        .sr-type:hover { border-color: #bcd3fb !important; background: #f8fbff; }
        .sr-type.active { border-color: #0D6EFD !important; background: #EFF6FF; box-shadow: 0 0 0 2px rgba(13, 110, 253, .12); }
        .sr-type.active .ic { background: #0D6EFD; }
        .sr-type.active .ic i { color: #fff; }
        .sr-myshift { display: flex; align-items: flex-start; gap: 6px; font-size: 10.5px; color: #1e3a8a; background: #EFF6FF; border: 1px solid #dbe6fb; border-radius: 8px; padding: 6px 9px; }
        .sr-myshift i { font-size: 11px; margin-top: 2px; color: var(--icon-color, #0D6EFD); }
        .sr-myshift.bad { color: #92400e; background: #fffbeb; border-color: #fde68a; }
        .sr-myshift.bad i { color: #d97706; }
        .sr-modal .sr-preview { margin-top: 10px; }
        .sr-modal .sr-preview:empty { display: none; }
        .sr-modal .sr-preview .pv-title { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #94a3b8; margin-bottom: 4px; }
        .sr-modal .sr-preview .pv-wrap { border: 1px solid #e5eaf2; border-radius: 10px; overflow: hidden; max-height: 200px; overflow-y: auto; }
        .sr-modal .sr-preview table { font-size: 11px; margin: 0; }
        .sr-modal .sr-preview thead th { font-size: 9.5px; padding: 6px 8px; background: #f8fafc; position: sticky; top: 0; }
        .sr-modal .sr-preview td { padding: 5px 8px; vertical-align: middle; }
        .sr-modal .sr-preview .was { color: #64748b; text-decoration: line-through; text-decoration-color: #cbd5e1; }
        .sr-modal .sr-preview .chg { color: #0D6EFD; font-weight: 600; }
        .sr-modal .msg-box { font-size: 11px; display: flex; gap: 6px; align-items: flex-start; }
        .sr-modal .msg-box i { margin-top: 2px; }
        /* Select2 in this modal ("For employee", "Swap with"): closed box like the other small fields,
           picked name on one line inside it (same fix as the asset modals' .emp-opt-select) */
        .sr-modal .select2-container { width: 100% !important; }
        .sr-modal .select2-container .select2-selection--single { height: 32px !important; min-height: 32px; padding: 0 28px 0 10px !important; display: flex; align-items: center; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; background-image: none; }
        .sr-modal .select2-container .select2-selection--single .select2-selection__rendered { padding: 0 !important; line-height: 30px !important; font-size: 11.5px; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; width: 100%; }
        .sr-modal .select2-container .select2-selection--single .select2-selection__placeholder { color: #94a3b8; }
        .sr-modal .select2-container .select2-selection--single .select2-selection__arrow { height: 30px !important; top: 1px !important; right: 6px !important; }
        .sr-modal .select2-container--focus .select2-selection--single,
        .sr-modal .select2-container--open .select2-selection--single { border-color: #86b7fe; box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .12); }
        /* dropdown (rendered inside the modal through dropdownParent) */
        .sr-dropdown { border-color: #dbe6fb !important; border-radius: 8px !important; overflow: hidden; box-shadow: 0 8px 24px rgba(15, 23, 42, .12); }
        .sr-dropdown .select2-search__field { font-size: 11.5px; padding: 5px 8px; border-radius: 6px; }
        .sr-dropdown .select2-results__option { padding: 6px 10px; font-size: 11.5px; color: #0f172a; }
        .sr-dropdown .select2-results__option--highlighted,
        .sr-dropdown .select2-results__option--highlighted[aria-selected] { background: #EFF6FF !important; color: #0f172a !important; }
        .sr-dropdown .select2-results__option[aria-disabled=true] { opacity: .55; }
        .sr-dropdown .select2-results__options { max-height: 240px; }
        .sr-opt-shift { font-size: 10px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sr-opt-shift b { display: inline-block; width: 7px; height: 7px; border-radius: 2px; margin-right: 4px; vertical-align: 0; }
        .sr-opt-shift .no { color: #b91c1c; font-weight: 600; }
        /* Shift Roster tab */
        .roster-week { color: var(--primary, #0D6EFD); text-transform: uppercase; letter-spacing: .5px; font-size: 13px; }
        .roster-search { width: 260px; }
        .roster-search .input-group-text { background: #fff; color: var(--icon-color, #0D6EFD); }
        @media (max-width: 576px) { .roster-search { width: 100%; } }
        .roster-table { font-size: 12px; min-width: 760px; }
        .roster-table th, .roster-table td { padding: 6px 8px; vertical-align: top; }
        .roster-table thead th { background: #f8fafc; text-align: center; white-space: nowrap; font-weight: 600; }
        .roster-table thead th .d { display: block; font-size: 10.5px; color: #64748b; font-weight: 500; }
        .roster-table thead th.today { background: var(--primary-light, #EFF6FF); color: var(--primary, #0D6EFD); }
        .roster-table td.today { background: #f8fbff; }
        .roster-table .emp-col { position: sticky; left: 0; background: #fff; z-index: 1; min-width: 170px; text-align: left; }
        .roster-table .emp-col .sr-sub { display: block; }
        .roster-table tr.me .emp-col { box-shadow: inset 3px 0 0 var(--primary, #0D6EFD); }
        .roster-cell { display: flex; flex-direction: column; gap: 3px; min-height: 34px; }
        .roster-shift { border-left: 3px solid var(--c, #0D6EFD); background: #f8fafc; border-radius: 6px; padding: 3px 6px; line-height: 1.25; }
        .roster-shift b { font-size: 11px; display: block; }
        .roster-shift span { font-size: 10.5px; color: #475569; }
        .roster-shift.extra { background: #fff7ed; }
        .roster-tag { font-size: 10.5px; font-weight: 600; border-radius: 4px; padding: 2px 6px; text-align: center; }
        .roster-tag.off { background: #f1f5f9; color: #475569; }
        .roster-tag.hol { background: #dbeafe; color: #1d4ed8; }
        .roster-tag.leave { background: #ede9fe; color: #6d28d9; }
        .roster-none { color: #cbd5e1; text-align: center; font-size: 11px; }
        .roster-legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: 11px; color: #64748b; }
        .roster-legend .lg { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
        .lg-off { background: #e2e8f0; } .lg-hol { background: #bfdbfe; } .lg-leave { background: #ddd6fe; } .lg-extra { background: #fed7aa; }
    </style>
@endsection

@section('content-area')
    <div class="sr-page">
        <x-ui.page-header class="content-area-header sticky-top" title="Shift Requests" :crumbs="[['label' => 'Shift']]">
            <x-slot:actions>
                <div class="hstack gap-2">
                    @if ($isApprover)
                        <a href="#" class="btn btn-light-brand btn-sm" id="exportBtn"><i class="feather-download me-1"></i>Export CSV</a>
                        <a href="{{ route('shift.roster') }}" class="btn btn-light-brand btn-sm"><i class="feather-grid me-1"></i>Roster</a>
                    @endif
                    @if ($settings->swap_enabled || $settings->change_enabled)
                        <a href="#" class="btn btn-primary btn-sm" id="newRequestBtn"><i class="feather-plus me-1"></i>New Request</a>
                    @endif
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="content-area-body">
            @php
                $hrs = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . ' h';
                // [icon, value, label, state] — state: '' normal, 'on' / 'off' for the switches.
                $rules = array_values(array_filter([
                    ['repeat', $settings->swap_enabled ? 'On' : 'Off', 'Shift swaps', $settings->swap_enabled ? 'on' : 'off'],
                    ['edit-2', $settings->change_enabled ? 'On' : 'Off', 'Shift changes', $settings->change_enabled ? 'on' : 'off'],
                    ['clock', $hrs($settings->min_notice_hours), 'Minimum notice', ''],
                    $workingTime->minRestHours ? ['moon', $hrs($workingTime->minRestHours), 'Rest between shifts', ''] : null,
                    $workingTime->maxDailyHours ? ['sun', $hrs($workingTime->maxDailyHours), 'Max hours a day', ''] : null,
                    $settings->max_requests_per_month ? ['hash', $settings->max_requests_per_month, 'Requests a month', ''] : null,
                    $settings->swap_enabled ? ['user-check', $hrs($settings->peer_response_hours), 'Colleague replies within', ''] : null,
                    ['check-circle', $settings->requires_approval ? 'Required' : 'Not needed', 'Manager / HR approval', ''],
                ]));
            @endphp
            <div class="sr-policy">
                <div class="sr-policy-title"><i class="feather-info"></i>Shift Request Rules</div>
                <div class="sr-policy-grid">
                    @foreach ($rules as [$icon, $value, $label, $state])
                        <div class="sr-rule {{ $state ? 'is-' . $state : '' }}">
                            <span class="sr-rule-icon"><i class="feather-{{ $icon }}"></i></span>
                            <span class="sr-rule-text"><strong>{{ $value }}</strong><small>{{ $label }}</small></span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Filters (shared filter card, same as the other list pages); hidden on the Shift Roster tab -->
            <x-ui.filter-card title="Filter Shift Requests" id="srFilterCard">
                <form class="filter-row" id="srFilter" onsubmit="return false">
                    <div class="filter-item search">
                        <div class="search-wrapper">
                            <i class="feather-search"></i>
                            <input type="text" id="f_search" placeholder="Search by request no, employee name or ID...">
                        </div>
                    </div>
                    <div class="filter-item">
                        <select id="f_status" aria-label="Status">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            @foreach (\App\Models\ShiftRequest::STATUS_LABELS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select id="f_type" aria-label="Type">
                            <option value="">All Types</option><option value="swap">Shift Swap</option><option value="change">Shift Change</option>
                        </select>
                    </div>
                    <div class="filter-item date-picker"><input type="date" id="f_from" title="Shift dates from" aria-label="From"></div>
                    <div class="filter-item date-picker"><input type="date" id="f_to" title="Shift dates to" aria-label="To"></div>
                    <div class="filter-item">
                        <a href="#" class="reset-btn filter-reset-icon" id="f_reset" title="Reset filters" aria-label="Reset filters"><i class="feather-refresh-cw"></i></a>
                    </div>
                </form>
            </x-ui.filter-card>

            <div class="card stretch stretch-full">
                <div class="card-header p-0">
                    <ul class="nav nav-tabs card-header-tabs m-0 px-2" role="tablist">
                        <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#" data-tab="mine">My Requests</a></li>
                        <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#" data-tab="to_me">Swaps Asked of Me @if ($counts['to_me'])<span class="count">{{ $counts['to_me'] }}</span>@endif</a></li>
                        @if ($isApprover)
                            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#" data-tab="approvals">Approvals @if ($counts['approvals'])<span class="count">{{ $counts['approvals'] }}</span>@endif</a></li>
                            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#" data-tab="all">All Requests</a></li>
                        @endif
                        <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#" data-tab="roster"><i class="feather-calendar me-1"></i>Shift Roster</a></li>
                    </ul>
                </div>
                <div class="card-body">
                    <!-- Shift Roster tab: 7-day grid (own row / team / everyone by role) -->
                    <div id="rosterPane" class="d-none">
                        <!-- Same Prev / Next / Today controls as the attendance calendars -->
                        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="rPrev"><i class="feather-chevron-left"></i> Prev</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="rNext">Next <i class="feather-chevron-right"></i></button>
                            <button type="button" class="btn btn-primary btn-sm" id="rToday"><i class="feather-clock me-1"></i>This Week</button>
                            <h6 class="m-0 ms-2 fw-bold roster-week" id="rWeekLabel"></h6>
                            @if ($isApprover)
                                <div class="input-group input-group-sm ms-auto roster-search">
                                    <span class="input-group-text"><i class="feather-search"></i></span>
                                    <input type="text" class="form-control" id="rSearch" placeholder="Search employee name or ID...">
                                </div>
                            @endif
                        </div>
                        <div class="table-responsive roster-wrap">
                            <table class="table table-bordered roster-table mb-0">
                                <thead id="rHead"></thead>
                                <tbody id="rBody"><tr><td class="text-center py-3 text-muted">Loading…</td></tr></tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                            <div class="roster-legend">
                                <span><i class="lg lg-off"></i>Week Off</span>
                                <span><i class="lg lg-hol"></i>Holiday</span>
                                <span><i class="lg lg-leave"></i>On Leave</span>
                                <span><i class="lg lg-extra"></i>Extra shift</span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="text-muted" style="font-size:11px" id="rInfo"></span>
                                <ul class="pagination pagination-sm mb-0" id="rPager"></ul>
                            </div>
                        </div>
                    </div>

                    <div id="requestsPane">

                    <div id="bulkBar" class="alert alert-secondary d-none align-items-center gap-2 py-1 px-2" style="font-size:12px">
                        <span><strong id="bulkCount">0</strong> selected</span>
                        <button class="btn btn-sm btn-success" id="bulkApprove"><i class="feather-check me-1"></i>Approve</button>
                        <button class="btn btn-sm btn-outline-danger" id="bulkReject"><i class="feather-x me-1"></i>Reject</button>
                    </div>

                    <x-ui.data-table>
                        <thead>
                            <tr>
                                <th style="width:28px" class="bulk-col d-none"><input type="checkbox" id="selectAll"></th>
                                <th>Request</th><th>Employee(s)</th><th>Shift dates</th><th>Change</th><th>Status</th><th>Raised</th><th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="srBody"><tr><td colspan="8" class="text-center py-3 text-muted">Loading…</td></tr></tbody>
                    </x-ui.data-table>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <span class="text-muted" style="font-size:11px" id="srInfo"></span>
                        <ul class="pagination pagination-sm mb-0" id="srPager"></ul>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    {{-- New request (swap with a colleague / change my shift; HR & admin may raise for an employee) --}}
    {{-- Redesigned 2026-12-03: app's small-modal header, card-style type picker, compact fields with icons,
         reason textarea + counter, "your shift" note and a styled before → after preview. Same field names / ids. --}}
    <div class="modal fade-scale sr-modal" id="newModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered sr-modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="mb-0 d-flex align-items-center gap-2">
                        <span class="sr-modal-icon"><i class="feather-shuffle"></i></span>
                        <span>
                            <span class="fs-14 fw-bold d-block">New Shift Request</span>
                            <span class="sr-modal-sub">Your manager approves it before the roster changes.</span>
                        </span>
                    </h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal"><i class="feather-x text-danger"></i></a>
                </div>
                <div class="modal-body">
                    <form id="newForm" autocomplete="off">
                        <div class="type-toggle sr-types" role="group">
                            @if ($settings->swap_enabled)
                                <button type="button" class="btn sr-type active" data-type="swap">
                                    <span class="ic"><i class="feather-repeat"></i></span>
                                    <span class="tx"><strong>Swap with a colleague</strong><small>Exchange shifts with someone on that day</small></span>
                                </button>
                            @endif
                            @if ($settings->change_enabled)
                                <button type="button" class="btn sr-type {{ $settings->swap_enabled ? '' : 'active' }}" data-type="change">
                                    <span class="ic"><i class="feather-edit-2"></i></span>
                                    <span class="tx"><strong>Change my shift</strong><small>Ask for a different shift</small></span>
                                </button>
                            @endif
                        </div>
                        <input type="hidden" name="type" id="n_type" value="{{ $settings->swap_enabled ? 'swap' : 'change' }}">

                        <div class="row g-2">
                            @if (in_array(Auth::user()->role, ['admin', 'hr'], true))
                                <div class="col-12">
                                    <label class="form-label" for="n_behalf"><i class="feather-user"></i>For employee <span class="text-muted fw-normal">(leave as Myself for your own request)</span></label>
                                    <select class="form-control" name="on_behalf_user_id" id="n_behalf">
                                        <option value="">Myself</option>
                                        @foreach ($directUsers as $u)<option value="{{ $u->id }}" data-name="{{ $u->name }}" data-empid="{{ $u->employee_id }}" data-email="{{ $u->email ?? '' }}">{{ $u->name }} ({{ $u->employee_id }}) {{ $u->email ?? '' }}</option>@endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="col-sm-6">
                                <label class="form-label" for="n_from"><i class="feather-calendar"></i>From date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control form-control-sm" name="start_date" id="n_from" min="{{ now()->toDateString() }}" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="n_to"><i class="feather-calendar"></i>To date <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="date" class="form-control form-control-sm" name="end_date" id="n_to" min="{{ now()->toDateString() }}">
                            </div>
                            <div class="col-12 swap-only">
                                <label class="form-label" for="n_colleague"><i class="feather-users"></i>Swap with <span class="text-danger">*</span></label>
                                <select class="form-control" name="counterpart_id" id="n_colleague"><option value="">Pick a date first</option></select>
                            </div>
                            <div class="col-12 change-only d-none">
                                <label class="form-label" for="n_shift"><i class="feather-clock"></i>Shift you want <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" name="to_shift_id" id="n_shift">
                                    <option value="">Select shift</option>
                                    @foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ \Carbon\Carbon::parse($s->start_time)->format('h:i A') }}–{{ \Carbon\Carbon::parse($s->end_time)->format('h:i A') }})</option>@endforeach
                                </select>
                            </div>
                            <div class="col-12 sr-myshift-wrap d-none">
                                <div class="sr-myshift"><i class="feather-info"></i><span id="n_myshift"></span></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="n_reason"><i class="feather-message-square"></i>Reason <span class="text-muted fw-normal">(optional — helps your manager decide)</span></label>
                                <textarea class="form-control form-control-sm" name="reason" id="n_reason" rows="2" maxlength="500" placeholder="e.g. Doctor's appointment in the morning"></textarea>
                                <div class="sr-counter"><span id="n_reason_n">0</span>/500</div>
                            </div>
                        </div>

                        <div class="sr-preview" id="n_preview"></div>

                        <div class="d-flex gap-2 pt-3 mt-2 border-top">
                            <button type="submit" class="btn btn-primary btn-sm" id="n_submit" disabled><i class="feather-send me-1"></i><span>Send Request</span></button>
                            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Request details + timeline --}}
    <div class="modal fade modal-custom" id="detailModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2"><h5 class="modal-title" style="font-size:15px" id="d_title">Shift Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body" id="d_body"><div class="text-muted">Loading…</div></div>
                <div class="modal-footer py-2" id="d_actions"></div>
            </div>
        </div>
    </div>

    {{-- Remarks / reason prompt for accept, decline, approve, reject, cancel, revert --}}
    <div class="modal fade modal-custom" id="actModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2"><h5 class="modal-title" style="font-size:15px" id="a_title"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <p class="mb-2" style="font-size:12px" id="a_text"></p>
                    <label class="form-label" id="a_label">Remarks</label>
                    <textarea class="form-control" id="a_remarks" rows="2" maxlength="500"></textarea>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" id="a_go">Confirm</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script>
        $(function () {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 4000 };
            const csrf = $('meta[name="csrf-token"]').attr('content');
            const esc = s => $('<div>').text(s ?? '').html();
            const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
            const urls = {
                data: "{{ route('shift.requests.data') }}",
                show: id => "{{ url('shift/requests') }}/" + id,
                act: (id, a) => "{{ url('shift/requests') }}/" + id + '/' + a,
                preview: "{{ route('shift.requests.preview') }}",
                store: "{{ route('shift.requests.store') }}",
                candidates: "{{ route('shift.requests.candidates') }}",
                bulk: "{{ route('shift.requests.bulk-decide') }}",
                export: "{{ $isApprover ? route('shift.requests.export') : '' }}",
            };
            let tab = 'mine', page = 1;

            /* ---------------- list ---------------- */
            const chip = s => s ? '<span class="sr-chip" style="--c:' + esc(s.color_code || '#4f46e5') + '">' + esc(s.name) + '</span>' : '<span class="text-muted">No shift</span>';
            function people(r) {
                const p = r => r ? esc(r.name) + ' <span class="sr-sub">' + esc(r.employee_id || '') + '</span>' : '';
                return p(r.requester) + (r.counterpart ? '<div class="sr-sub"><i class="feather-repeat"></i> ' + p(r.counterpart) + '</div>' : '')
                    + (r.on_behalf ? '<div class="sr-sub">raised by ' + esc(r.created_by) + '</div>' : '');
            }
            function actions(r) {
                let h = '<div class="row-actions d-inline-flex gap-1">';
                h += '<a href="#" class="action-btn" data-open="' + r.id + '" title="Details & history"><i class="feather-eye"></i></a>';
                if (r.can.respond) h += '<a href="#" class="action-btn approve" data-act="accept" data-id="' + r.id + '" title="Accept swap"><i class="feather-check"></i></a><a href="#" class="action-btn reject" data-act="decline" data-id="' + r.id + '" title="Decline swap"><i class="feather-x"></i></a>';
                if (r.can.decide) h += '<a href="#" class="action-btn approve" data-act="approve" data-id="' + r.id + '" title="Approve"><i class="feather-check-circle"></i></a><a href="#" class="action-btn reject" data-act="reject" data-id="' + r.id + '" title="Reject"><i class="feather-x-circle"></i></a>';
                if (r.can.cancel) h += '<a href="#" class="action-btn warning" data-act="cancel" data-id="' + r.id + '" title="Cancel request"><i class="feather-slash"></i></a>';
                if (r.can.revert) h += '<a href="#" class="action-btn warning" data-act="revert" data-id="' + r.id + '" title="Revert"><i class="feather-rotate-ccw"></i></a>';
                return h + '</div>';
            }
            function load() {
                const bulk = tab === 'approvals';
                $('.bulk-col').toggleClass('d-none', !bulk);
                $('#bulkBar').addClass('d-none').removeClass('d-flex');
                $('#srBody').html('<tr><td colspan="8" class="text-center py-3 text-muted">Loading…</td></tr>');
                $.get(urls.data, { tab, page, status: $('#f_status').val(), type: $('#f_type').val(), from: $('#f_from').val(), to: $('#f_to').val(), search: $('#f_search').val() }, r => {
                    if (!r.data.length) {
                        $('#srBody').html('<tr><td colspan="8" class="text-center py-4 text-muted"><i class="feather-inbox d-block mb-1" style="font-size:20px"></i>' +
                            ({ mine: 'You have no shift requests yet.', to_me: 'No colleague has asked you for a swap.', approvals: 'Nothing is waiting for your approval.', all: 'No shift requests match these filters.' }[tab]) + '</td></tr>');
                    } else {
                        $('#srBody').html(r.data.map(x => '<tr>' +
                            '<td class="bulk-col ' + (bulk ? '' : 'd-none') + '">' + (x.can.decide ? '<input type="checkbox" class="row-sel" value="' + x.id + '">' : '') + '</td>' +
                            '<td><span class="sr-no" data-open="' + x.id + '">' + esc(x.request_no) + '</span><div class="sr-sub">' + esc(x.type_label) + (x.mode === 'direct' ? ' · direct' : '') + '</div></td>' +
                            '<td>' + people(x) + '</td>' +
                            '<td>' + esc(x.dates_label) + (x.expires_at ? '<div class="sr-sub">decide by ' + esc(x.expires_at) + '</div>' : '') + '</td>' +
                            '<td>' + chip(x.from_shift) + '<span class="sr-arrow">→</span>' + chip(x.to_shift) + '</td>' +
                            '<td><span class="badge ' + esc(x.status_badge) + '">' + esc(x.status_label) + '</span></td>' +
                            '<td><span class="sr-sub">' + esc(x.created_at) + '</span></td>' +
                            '<td class="text-end">' + actions(x) + '</td></tr>').join(''));
                    }
                    const p = r.pagination;
                    $('#srInfo').text(p.total ? 'Showing ' + p.from + '–' + p.to + ' of ' + p.total : '');
                    const $ul = $('#srPager').empty();
                    if (p.last_page > 1) {
                        for (let i = 1; i <= p.last_page; i++) {
                            if (i === 1 || i === p.last_page || Math.abs(i - p.current_page) <= 2) $ul.append('<li class="page-item ' + (i === p.current_page ? 'active' : '') + '"><a class="page-link" href="#" data-pg="' + i + '">' + i + '</a></li>');
                        }
                    }
                }).fail(x => $('#srBody').html('<tr><td colspan="8" class="text-center text-danger py-3">' + esc(x.responseJSON?.message || 'Failed to load requests.') + '</td></tr>'));
            }
            $('[data-tab]').on('click', function (e) {
                e.preventDefault(); tab = $(this).data('tab'); page = 1; $('[data-tab]').removeClass('active'); $(this).addClass('active');
                const isRoster = tab === 'roster';
                $('#rosterPane').toggleClass('d-none', !isRoster);
                $('#requestsPane, #srFilterCard').toggleClass('d-none', isRoster);
                isRoster ? loadRoster() : load();
            });

            /* ---------------- shift roster tab ---------------- */
            const rosterUrl = "{{ route('shift.requests.roster') }}";
            const thisMonday = () => moment().isoWeekday(1).format('YYYY-MM-DD');
            let rStart = thisMonday(), rPage = 1;
            function rosterCell(day) {
                const tags = [];
                if (day.holiday) tags.push('<div class="roster-tag hol">' + esc(day.holiday) + '</div>');
                if (day.leave) tags.push('<div class="roster-tag leave">On Leave</div>');
                if (day.week_off) tags.push('<div class="roster-tag off">Week Off</div>');
                const shifts = day.shifts.map(s => '<div class="roster-shift' + (s.extra ? ' extra' : '') + '" style="--c:' + esc(s.color) + '">'
                    + '<b>' + esc(s.name) + (s.extra ? ' <small class="text-warning">+ extra</small>' : '') + '</b>'
                    + '<span>' + esc(s.time) + (s.overnight ? ' (+1)' : '') + '</span></div>');
                const html = tags.concat(shifts).join('');
                return '<div class="roster-cell">' + (html || '<div class="roster-none">—</div>') + '</div>';
            }
            function loadRoster() {
                $('#rBody').html('<tr><td class="text-center py-3 text-muted">Loading…</td></tr>');
                $.get(rosterUrl, { start: rStart, page: rPage, search: $('#rSearch').val() || '' }, r => {
                    const first = r.dates[0], last = r.dates[r.dates.length - 1];
                    $('#rWeekLabel').text(moment(first.date).format('DD MMM') + ' – ' + moment(last.date).format('DD MMM YYYY'));
                    $('#rHead').html('<tr><th class="emp-col">Employee</th>' + r.dates.map(d =>
                        '<th class="' + (d.today ? 'today' : '') + '">' + esc(d.day) + '<span class="d">' + esc(d.label) + '</span></th>').join('') + '</tr>');
                    $('#rBody').html(r.rows.length ? r.rows.map(row => '<tr class="' + (row.is_me ? 'me' : '') + '">'
                        + '<td class="emp-col"><strong>' + esc(row.name) + (row.is_me ? ' <span class="sr-sub d-inline">(You)</span>' : '') + '</strong><span class="sr-sub">' + esc(row.employee_id || '') + '</span></td>'
                        + r.dates.map(d => '<td class="' + (d.today ? 'today' : '') + '">' + rosterCell(row.days[d.date]) + '</td>').join('')
                        + '</tr>').join('')
                        : '<tr><td colspan="8" class="text-center py-4 text-muted">No employees found.</td></tr>');
                    const p = r.pagination;
                    $('#rInfo').text(p.total > 1 ? 'Showing ' + p.from + '–' + p.to + ' of ' + p.total : '');
                    const $ul = $('#rPager').empty();
                    if (p.last_page > 1) {
                        for (let i = 1; i <= p.last_page; i++) {
                            if (i === 1 || i === p.last_page || Math.abs(i - p.current_page) <= 2) $ul.append('<li class="page-item ' + (i === p.current_page ? 'active' : '') + '"><a class="page-link" href="#" data-rpg="' + i + '">' + i + '</a></li>');
                        }
                    }
                }).fail(x => $('#rBody').html('<tr><td class="text-center text-danger py-3">' + esc(x.responseJSON?.message || 'Failed to load the roster.') + '</td></tr>'));
            }
            $('#rPrev').on('click', () => { rStart = moment(rStart).subtract(7, 'days').format('YYYY-MM-DD'); loadRoster(); });
            $('#rNext').on('click', () => { rStart = moment(rStart).add(7, 'days').format('YYYY-MM-DD'); loadRoster(); });
            $('#rToday').on('click', () => { rStart = thisMonday(); loadRoster(); });
            $(document).on('click', '#rPager .page-link', function (e) { e.preventDefault(); rPage = +$(this).data('rpg'); loadRoster(); });
            let rTimer; $('#rSearch').on('input', () => { clearTimeout(rTimer); rTimer = setTimeout(() => { rPage = 1; loadRoster(); }, 400); });
            $(document).on('click', '#srPager .page-link', function (e) { e.preventDefault(); page = +$(this).data('pg'); load(); });
            $('#f_status,#f_type,#f_from,#f_to').on('change', () => { page = 1; load(); });
            let sTimer; $('#f_search').on('input', () => { clearTimeout(sTimer); sTimer = setTimeout(() => { page = 1; load(); }, 400); });
            $('#f_reset').on('click', e => { e.preventDefault(); $('#srFilter')[0].reset(); page = 1; load(); });
            $('#exportBtn').on('click', e => { e.preventDefault(); window.location = urls.export + '?' + $.param({ status: $('#f_status').val(), type: $('#f_type').val(), from: $('#f_from').val(), to: $('#f_to').val() }); });

            /* ---------------- bulk approve ---------------- */
            const selected = () => $('.row-sel:checked').map((i, el) => +el.value).get();
            $(document).on('change', '.row-sel', () => { const n = selected().length; $('#bulkCount').text(n); $('#bulkBar').toggleClass('d-none', !n).toggleClass('d-flex', !!n); });
            $('#selectAll').on('change', function () { $('.row-sel').prop('checked', this.checked).first().trigger('change'); });
            function bulk(action) {
                const ids = selected(); if (!ids.length) return;
                $.ajax({ url: urls.bulk, type: 'POST', data: { ids, action }, headers: { 'X-CSRF-TOKEN': csrf },
                    success: r => { toastr.success(r.message); load(); }, error: x => { toastr.error(x.responseJSON?.message || 'Failed'); load(); } });
            }
            $('#bulkApprove').on('click', () => bulk('approved'));
            $('#bulkReject').on('click', () => bulk('rejected'));

            /* ---------------- details ---------------- */
            function openDetail(id) {
                $('#d_body').html('<div class="text-muted">Loading…</div>'); $('#d_actions').empty();
                modal('detailModal').show();
                $.get(urls.show(id), r => {
                    const d = r.data;
                    $('#d_title').text(d.request_no + ' · ' + d.type_label);
                    let h = '<table class="table table-borderless sr-kv mb-2"><tbody>' +
                        '<tr><td>Status</td><td><span class="badge ' + esc(d.status_badge) + '">' + esc(d.status_label) + '</span>' + (d.expires_at ? ' <span class="sr-sub">decide by ' + esc(d.expires_at) + '</span>' : '') + '</td></tr>' +
                        '<tr><td>Employee</td><td>' + esc(d.requester?.name) + '</td></tr>' +
                        (d.counterpart ? '<tr><td>Swap with</td><td>' + esc(d.counterpart.name) + '</td></tr>' : '') +
                        '<tr><td>Raised</td><td>' + esc(d.created_at) + ' by ' + esc(d.created_by) + (d.mode === 'direct' ? ' (direct change, no request)' : '') + (d.channel === 'mobile' ? ' · mobile app' : '') + '</td></tr>' +
                        (d.reason ? '<tr><td>Reason</td><td>' + esc(d.reason) + '</td></tr>' : '') +
                        (d.peer_remarks ? '<tr><td>Colleague said</td><td>' + esc(d.peer_remarks) + '</td></tr>' : '') +
                        (d.decided_by ? '<tr><td>Decided</td><td>' + esc(d.decided_by) + ' · ' + esc(d.decided_at) + (d.approver_remarks ? ' — ' + esc(d.approver_remarks) : '') + '</td></tr>' : '') +
                        '</tbody></table>';
                    h += '<h6 style="font-size:12px">Shifts</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Employee</th><th>Date</th><th>Was</th><th>Becomes</th></tr></thead><tbody>' +
                        d.items.map(i => '<tr><td>' + esc(i.user_name) + '</td><td>' + esc(i.date_label) + '</td><td>' + esc(i.from ? i.from.name + ' · ' + i.from.time : 'No shift') + '</td><td class="text-primary fw-semibold">' + esc(i.to ? i.to.name + ' · ' + i.to.time : '—') + '</td></tr>').join('') +
                        '</tbody></table></div>';
                    h += '<h6 style="font-size:12px" class="mt-2">History</h6><ul class="sr-timeline">' + d.events.map(e => '<li><strong>' + esc(e.label) + '</strong>' +
                        '<div class="meta">' + esc(e.actor) + (e.actor_role ? ' (' + esc(e.actor_role) + ')' : '') + ' · ' + esc(e.at) + (e.channel !== 'web' ? ' · ' + esc(e.channel) : '') + (e.ip ? ' · IP ' + esc(e.ip) : '') + '</div>' +
                        (e.remarks ? '<div class="meta">“' + esc(e.remarks) + '”</div>' : '') + '</li>').join('') + '</ul>';
                    $('#d_body').html(h);
                    const b = (act, cls, label) => '<button class="btn btn-sm ' + cls + '" data-act="' + act + '" data-id="' + d.id + '">' + label + '</button>';
                    $('#d_actions').html((d.can.respond ? b('decline', 'btn-outline-danger', 'Decline') + b('accept', 'btn-success', 'Accept swap') : '') +
                        (d.can.decide ? b('reject', 'btn-outline-danger', 'Reject') + b('approve', 'btn-success', 'Approve') : '') +
                        (d.can.cancel ? b('cancel', 'btn-outline-warning', 'Cancel request') : '') +
                        (d.can.revert ? b('revert', 'btn-outline-warning', 'Revert') : '') +
                        '<button class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>');
                }).fail(x => $('#d_body').html('<div class="text-danger">' + esc(x.responseJSON?.message || 'Request not found.') + '</div>'));
            }
            $(document).on('click', '[data-open]', function (e) { e.preventDefault(); openDetail($(this).data('open')); });

            /* ---------------- actions ---------------- */
            const ACTS = {
                accept: { title: 'Accept swap', text: 'You will work the shift(s) shown once the swap is approved.', label: 'Message (optional)', url: 'respond', data: r => ({ accept: 1, remarks: r }), cls: 'btn-success' },
                decline: { title: 'Decline swap', text: 'Your colleague will be told you declined.', label: 'Message (optional)', url: 'respond', data: r => ({ accept: 0, remarks: r }), cls: 'btn-danger' },
                approve: { title: 'Approve request', text: 'The shifts are updated as soon as you approve.', label: 'Remarks (optional)', url: 'decide', data: r => ({ action: 'approved', remarks: r }), cls: 'btn-success' },
                reject: { title: 'Reject request', text: 'The employees keep their current shifts.', label: 'Reason', url: 'decide', data: r => ({ action: 'rejected', remarks: r }), cls: 'btn-danger', required: true },
                cancel: { title: 'Cancel request', text: 'The request is withdrawn; nothing changes.', label: 'Remarks (optional)', url: 'cancel', data: r => ({ remarks: r }), cls: 'btn-warning' },
                revert: { title: 'Revert change', text: 'Every day of this request goes back to the shift it had before. Both employees are notified.', label: 'Reason', url: 'revert', data: r => ({ reason: r }), cls: 'btn-warning', required: true },
            };
            let pending = null;
            $(document).on('click', '[data-act]', function (e) {
                e.preventDefault();
                const a = ACTS[$(this).data('act')]; pending = { a, id: $(this).data('id') };
                $('#a_title').text(a.title); $('#a_text').text(a.text); $('#a_label').html(esc(a.label) + (a.required ? ' <span class="text-danger">*</span>' : ''));
                $('#a_remarks').val(''); $('#a_go').attr('class', 'btn btn-sm ' + a.cls).text(a.title).prop('disabled', false);
                modal('actModal').show();
            });
            $('#a_go').on('click', function () {
                if (!pending) return;
                const remarks = $('#a_remarks').val().trim();
                if (pending.a.required && !remarks) { toastr.warning('Please enter the ' + pending.a.label.toLowerCase() + '.'); return; }
                $(this).prop('disabled', true);
                $.ajax({ url: urls.act(pending.id, pending.a.url), type: 'POST', data: pending.a.data(remarks), headers: { 'X-CSRF-TOKEN': csrf },
                    success: r => { modal('actModal').hide(); bootstrap.Modal.getInstance(document.getElementById('detailModal'))?.hide(); toastr.success(r.message); load(); },
                    error: x => { $(this).prop('disabled', false); toastr.error(x.responseJSON?.message || 'Failed'); }
                });
            });

            /* ---------------- new request ---------------- */
            // colleague picker: initials + name (ID) + their shift that day (or why they can't swap)
            $('#n_colleague').select2({
                width: '100%', dropdownParent: $('#newModal'), placeholder: 'Pick a colleague', dropdownCssClass: 'sr-dropdown',
                templateResult: function (item) {
                    if (!item.id) return item.text;
                    const d = $(item.element).data(), name = String(d.name || item.text);
                    const $row = $('<span class="emp-opt"><span class="emp-opt-avatar"></span><span class="emp-opt-text"><span class="emp-opt-name"></span><span class="sr-opt-shift"></span></span></span>');
                    $row.find('.emp-opt-avatar').text(name.split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA');
                    $row.find('.emp-opt-name').text(name + (d.empid ? ' (' + d.empid + ')' : ''));
                    const $s = $row.find('.sr-opt-shift');
                    if (d.shift) $s.append($('<b>').css('background', d.color || '#4f46e5'), document.createTextNode(d.shift + ' · ' + d.time));
                    else $s.text('No shift that day');
                    if (item.disabled) $s.append(' ', $('<span class="no">').text('— can\'t swap'));
                    return $row;
                },
                templateSelection: function (item) {
                    if (!item.id) return item.text;
                    const d = $(item.element).data();
                    return (d.name || item.text) + (d.shift ? ' — ' + d.shift + ' (' + d.time + ')' : '');
                },
            });
            // employee picker: initials + name (ID) + email — same as the other "for employee" pickers
            $('#n_behalf').select2({
                width: '100%', dropdownParent: $('#newModal'), dropdownCssClass: 'emp-opt-dropdown sr-dropdown',
                templateResult: function (item) {
                    if (!item.id) return item.text;
                    const d = $(item.element).data(), name = String(d.name || '');
                    const $row = $('<span class="emp-opt"><span class="emp-opt-avatar"></span><span class="emp-opt-text"><span class="emp-opt-name"></span><span class="emp-opt-email"></span></span></span>');
                    $row.find('.emp-opt-avatar').text(name.split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA');
                    $row.find('.emp-opt-name').text(name + (d.empid ? ' (' + d.empid + ')' : ''));
                    $row.find('.emp-opt-email').text(d.email || '');
                    return $row;
                },
                templateSelection: function (item) {
                    if (!item.id) return item.text;
                    const d = $(item.element).data();
                    return d.name + (d.empid ? ' (' + d.empid + ')' : '');
                },
            });
            const nType = () => $('#n_type').val();
            const fmtDay = v => v ? new Date(v + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short' }) : '';
            const myShift = (text, bad) => {
                $('#n_myshift').text(text || '');
                $('.sr-myshift').toggleClass('bad', !!bad);
                $('.sr-myshift-wrap').toggleClass('d-none', !text);
            };
            $('#n_reason').on('input', function () { $('#n_reason_n').text(this.value.length); });
            $('.type-toggle .btn').on('click', function () {
                $('.type-toggle .btn').removeClass('active'); $(this).addClass('active');
                $('#n_type').val($(this).data('type'));
                $('.swap-only').toggleClass('d-none', nType() !== 'swap'); $('.change-only').toggleClass('d-none', nType() !== 'change');
                if (nType() !== 'swap') myShift(''); else loadColleagues();
                runPreview();
            });
            $('#newRequestBtn').on('click', e => {
                e.preventDefault();
                $('#newForm')[0].reset(); $('#n_preview').empty(); myShift(''); $('#n_reason_n').text(0); $('#n_submit').prop('disabled', true);
                $('#n_colleague').html('<option value="">Pick a date first</option>').trigger('change.select2');
                $('#n_behalf').val('').trigger('change.select2');
                $('.type-toggle .btn.active').trigger('click');
                modal('newModal').show();
            });
            function loadColleagues() {
                if (nType() !== 'swap' || !$('#n_from').val()) return;
                $.get(urls.candidates, { date: $('#n_from').val(), on_behalf_user_id: $('#n_behalf').val() || '' }, r => {
                    const d = r.data;
                    myShift(d.my_shift ? 'Shift on ' + fmtDay($('#n_from').val()) + ': ' + d.my_shift.name + ' (' + d.my_shift.time + ')' : 'No shift on ' + fmtDay($('#n_from').val()) + ' — only working days can be swapped.', !d.my_shift);
                    const keep = $('#n_colleague').val();
                    $('#n_colleague').empty().append('<option value="">Pick a colleague</option>', d.colleagues.map(c =>
                        $('<option>', { value: c.id, disabled: !c.can_swap,
                            text: c.name + ' (' + (c.employee_id || '') + ') — ' + (c.shift ? c.shift.name + ' ' + c.shift.time : 'no shift') })
                            .attr({ 'data-name': c.name, 'data-empid': c.employee_id || '', 'data-shift': c.shift ? c.shift.name : '',
                                    'data-time': c.shift ? c.shift.time : '', 'data-color': c.shift ? c.shift.color : '' })));
                    $('#n_colleague').val(keep).trigger('change.select2');
                });
            }
            let pTimer;
            function runPreview() {
                clearTimeout(pTimer);
                const ready = $('#n_from').val() && (nType() === 'swap' ? $('#n_colleague').val() : $('#n_shift').val());
                if (!ready) { $('#n_preview').empty(); $('#n_submit').prop('disabled', true); return; }
                pTimer = setTimeout(() => {
                    $('#n_submit').prop('disabled', true);
                    $('#n_preview').html('<div class="pv-title"><i class="feather-loader me-1"></i>Checking…</div>');
                    $.ajax({ url: urls.preview, type: 'POST', data: $('#newForm').serialize() + '&mode=request', headers: { 'X-CSRF-TOKEN': csrf },
                        success: r => $('#n_submit').prop('disabled', !renderPreview(r.data)),
                        error: x => renderPreview({ errors: x.responseJSON?.errors ? (Array.isArray(x.responseJSON.errors) ? x.responseJSON.errors : Object.values(x.responseJSON.errors).flat()) : [x.responseJSON?.message || 'Could not check this request.'] })
                    });
                }, 250);
            }
            function renderPreview(r) {
                let h = '';
                (r.errors || []).forEach(e => h += '<div class="msg-box err"><i class="feather-x-circle"></i><span>' + esc(e) + '</span></div>');
                (r.warnings || []).forEach(w => h += '<div class="msg-box warn"><i class="feather-alert-triangle"></i><span>' + esc(w) + '</span></div>');
                if (r.items?.length) h += '<div class="pv-title">What changes (' + r.items.length + ')</div><div class="pv-wrap"><table class="table table-sm"><thead><tr><th>Employee</th><th>Date</th><th>Now</th><th>After</th></tr></thead><tbody>' +
                    r.items.map(i => '<tr><td>' + esc(i.user_name) + '</td><td>' + esc(i.date_label) + '</td><td class="was">' + esc(i.from ? i.from.name : 'No shift') + '</td><td class="chg"><i class="feather-arrow-right me-1"></i>' + esc(i.to ? i.to.name + ' · ' + i.to.time : '—') + '</td></tr>').join('') + '</tbody></table></div>';
                $('#n_preview').html(h);
                return !(r.errors || []).length && (r.items || []).length > 0;
            }
            $('#n_from').on('change', () => { if (!$('#n_to').val() || $('#n_to').val() < $('#n_from').val()) $('#n_to').val(''); loadColleagues(); runPreview(); });
            $('#n_behalf').on('change', () => { loadColleagues(); runPreview(); });
            $('#n_to,#n_colleague,#n_shift').on('change', runPreview);
            $('#newForm').on('submit', function (e) {
                e.preventDefault();
                const $b = $('#n_submit').prop('disabled', true);
                $b.find('span').text('Sending…');
                $.ajax({ url: urls.store, type: 'POST', data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': csrf },
                    success: r => { modal('newModal').hide(); toastr.success(r.message); tab = 'mine'; $('[data-tab="mine"]').trigger('click'); },
                    error: x => { $b.prop('disabled', false); toastr.error(x.responseJSON?.message || 'Request failed'); },
                    complete: () => $b.find('span').text('Send Request')
                });
            });

            // ?tab=approvals (dashboard links) opens that tab; otherwise My Requests.
            const startTab = new URLSearchParams(location.search).get('tab');
            if (startTab && $('[data-tab="' + startTab + '"]').length) $('[data-tab="' + startTab + '"]').trigger('click');
            else load();
            const openId = new URLSearchParams(location.search).get('open');
            if (openId) openDetail(openId);
        });
    </script>
@endsection
