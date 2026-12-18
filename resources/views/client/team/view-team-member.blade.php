@extends('client.layout.master')

@section('style')
    <style>
        /* Shift column — same chip as the Shift roster (client/shift/roster.blade.php). */
        .shift-chip { display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 10px; font-weight: 600;
            color: #1e293b; border-left: 3px solid #4f46e5; background: #4f46e522; line-height: 1.25; white-space: nowrap; }
        .shift-chip .t { display: block; font-weight: 500; font-size: 9px; color: #475569; }
        .shift-chip.shift-chip-extra { margin-top: 3px; border-left-style: dashed; }
        .chip-unassigned { color: #cbd5e1; }
        /* ==================== MODERN STATS CARDS ==================== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 10px;
            margin-bottom: 16px;
        }

        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
            position: relative;
            overflow: hidden;
            cursor: default;
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .stats-card:hover::before {
            opacity: 1;
        }

        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px -8px rgba(0, 0, 0, 0.1);
            border-color: #d1d5db;
        }

        .stats-card.total-card::before {
            background: linear-gradient(90deg, var(--primary), var(--primary-mid));
        }

        .stats-card.present-card::before {
            background: var(--success);
        }

        .stats-card.absent-card::before {
            background: var(--danger);
        }

        .stats-card.leave-card::before {
            background: var(--warning);
        }

        .stats-card.holiday-card::before {
            background: var(--purple);
        }

        .stats-card.weekoff-card::before {
            background: var(--warning);
        }

        .stats-icon-wrapper {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: all 0.3s ease;
        }

        .stats-card:hover .stats-icon-wrapper {
            transform: scale(1.05);
        }

        .total-card .stats-icon-wrapper {
            background: var(--primary-light);
        }

        .total-card .stats-icon-wrapper i {
            color: var(--icon-color, #0D6EFD);
            font-size: 15px;
        }

        .present-card .stats-icon-wrapper {
            background: var(--success-light);
        }

        .present-card .stats-icon-wrapper i {
            color: var(--success);
            font-size: 15px;
        }

        .absent-card .stats-icon-wrapper {
            background: var(--danger-light);
        }

        .absent-card .stats-icon-wrapper i {
            color: var(--danger);
            font-size: 15px;
        }

        .leave-card .stats-icon-wrapper {
            background: var(--warning-light);
        }

        .leave-card .stats-icon-wrapper i {
            color: var(--warning);
            font-size: 15px;
        }

        .holiday-card .stats-icon-wrapper {
            background: var(--purple-light);
        }

        .holiday-card .stats-icon-wrapper i {
            color: var(--purple);
            font-size: 15px;
        }

        .weekoff-card .stats-icon-wrapper {
            background: var(--warning-light);
        }

        .weekoff-card .stats-icon-wrapper i {
            color: var(--warning);
            font-size: 15px;
        }

        .stats-content {
            flex: 1;
            min-width: 0;
        }

        .stats-amount-main {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
            margin-bottom: 1px;
            letter-spacing: -0.5px;
        }

        .stats-label {
            font-size: 10.5px;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0;
        }




        .card-body {
            padding: 0;
        }








        .table-responsive {
            border-radius: 0 0 12px 12px;
        }


        /* Badges */
        .badge {
            padding: 4px 10px;
            font-weight: 600;
            font-size: 10px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .badge-present {
            background: #d1fae5 !important;
            color: #065f46;
            border-color: #a7f3d0;
        }

        .badge-absent {
            background: #fee2e2 !important;
            color: #991b1b;
            border-color: #fecaca;
        }

        .badge-on_leave {
            background: #fef3c7 !important;
            color: #92400e;
            border-color: #fde68a;
        }

        .badge-holiday {
            background: #dbeafe !important;
            color: var(--primary);
            border-color: #bfdbfe;
        }

        .badge-week_off {
            background: #ede9fe !important;
            color: #5b21b6;
            border-color: #ddd6fe;
        }

        .badge-checked_in_only {
            background: #fef3c7 !important;
            color: #92400e;
            border-color: #fde68a;
        }

        .badge-not_started {
            background: #f1f5f9 !important;
            color: #475569;
            border-color: #e2e8f0;
        }

        .badge-halfday {
            background: #fef3c7 !important;
            color: #92400e;
            border-color: #fde68a;
        }

        .badge-first_half {
            background: #fef3c7 !important;
            color: #92400e;
            border-color: #fde68a;
        }

        .badge-second_half {
            background: #fef3c7 !important;
            color: #92400e;
            border-color: #fde68a;
        }

        .status-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .status-dot.present {
            background: #10b981;
        }

        .status-dot.absent {
            background: #ef4444;
        }

        .status-dot.not_started {
            background: #94a3b8;
        }

        .status-dot.on_leave {
            background: #f59e0b;
        }

        .status-dot.holiday {
            background: #3b82f6;
        }

        .status-dot.week_off {
            background: #8b5cf6;
        }

        .status-dot.checked_in_only {
            background: #f59e0b;
        }

        .status-dot.halfday {
            background: #f59e0b;
        }

        .status-dot.first_half {
            background: #f59e0b;
        }

        .status-dot.second_half {
            background: #f59e0b;
        }







        /* ==================== MODAL STYLES ==================== */
        .modal-content {
            border: none;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            border-bottom: 1px solid #f1f5f9;
            padding: 18px 24px;
            background: #fafbfc;
            border-radius: 16px 16px 0 0;
        }

        .modal-header .modal-title {
            font-weight: 600;
            font-size: 11.5px;
            color: #0f172a;
        }

        .modal-body {
            padding: 24px;
        }

        .modal-footer {
            border-top: 1px solid #f1f5f9;
            padding: 16px 24px;
            background: #fafbfc;
            border-radius: 0 0 16px 16px;
        }

        .form-label {
            font-weight: 600;
            font-size: 11.5px;
            color: #334155;
            margin-bottom: 6px;
        }

        .form-label .required {
            color: #ef4444;
            margin-left: 2px;
        }

        .form-control {
            border-radius: 10px;
            border: 1.5px solid #e2e8f0;
            padding: 10px 14px;
            font-size: 11.5px;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(13, 110, 253, 0.18);
        }

        .form-control.is-invalid {
            border-color: #ef4444;
        }

        .form-control.is-invalid:focus {
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.08);
        }

        .invalid-feedback {
            font-size: 12px;
            color: #ef4444;
            margin-top: 4px;
        }

        /* Employee Info Card */
        .employee-name-link { color: inherit; text-decoration: none; }
        .employee-name-link:hover { color: #0D6EFD; text-decoration: underline; }

        .employee-info-card {
            background: #fff;
            border-radius: 12px;
            border: 1px solid #DBEAFE;
            overflow: hidden;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04);
        }

        .employee-info-card .eic-top {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            background: #EFF6FF;
            border-bottom: 1px solid #DBEAFE;
        }

        .employee-info-card .avatar-lg {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #0D6EFD;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
            letter-spacing: .3px;
            text-transform: uppercase;
            flex-shrink: 0;
            border: 2px solid #fff;
            box-shadow: 0 0 0 1px #BFDBFE;
        }

        .employee-info-card .info {
            min-width: 0;
            flex: 1;
        }

        .employee-info-card .info h6 {
            margin-bottom: 2px;
            font-weight: 700;
            color: #0f172a;
            font-size: 13.5px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .employee-info-card .info p {
            margin-bottom: 0;
            font-size: 11px;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
        }

        .employee-info-card .info p > span:last-child {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .employee-info-card .eic-id {
            background: #fff;
            color: #0D6EFD;
            border: 1px solid #BFDBFE;
            font-weight: 600;
            font-size: 10.5px;
            padding: 0 7px;
            border-radius: 5px;
            flex-shrink: 0;
        }

        .employee-info-card .eic-date {
            flex-shrink: 0;
            font-size: 11px;
            font-weight: 600;
            color: #0D6EFD;
            background: #fff;
            border: 1px solid #BFDBFE;
            padding: 3px 9px;
            border-radius: 20px;
            white-space: nowrap;
        }

        .employee-info-card .eic-times {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
        }

        .employee-info-card .eic-times > div {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            min-width: 0;
        }

        .employee-info-card .eic-times > div + div {
            border-left: 1px solid #eef2f7;
        }

        .employee-info-card .eic-icon {
            width: 26px;
            height: 26px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            flex-shrink: 0;
            background: #f1f5f9;
            color: #94a3b8;
        }

        .employee-info-card .eic-icon.in { background: #DCFCE7; color: #16A34A; }
        .employee-info-card .eic-icon.out { background: #FEE2E2; color: #DC2626; }
        .employee-info-card .eic-icon.hrs { background: #EFF6FF; color: #0D6EFD; }

        .employee-info-card .eic-label {
            display: block;
            font-size: 10px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .3px;
            line-height: 1.3;
        }

        .employee-info-card .eic-value {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .employee-info-card .eic-value.is-empty { color: #94a3b8; font-weight: 500; }
        .employee-info-card .eic-value.is-open { color: #B45309; }
        .employee-info-card .eic-times .min-w-0 { min-width: 0; }
        .employee-info-card .eic-top:last-child { border-bottom: 0; }

        /* Shift Info Card */
        .shift-info-card {
            background: #EFF6FF;
            border-radius: 10px;
            padding: 8px 12px;
            border: 1px solid #DBEAFE;
        }

        .shift-info-card .shift-label {
            color: #64748b;
            font-size: 11px;
            font-weight: 500;
        }

        .shift-info-card .shift-value {
            font-weight: 600;
            color: #0f172a;
            font-size: 11.5px;
        }

        .shift-badge {
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
        }

        .shift-badge.overnight {
            background: #fef3c7;
            color: #92400e;
        }

        .shift-badge.regular {
            background: #dbeafe;
            color: var(--primary);
        }

        .shift-badge.no-shift {
            background: #fee2e2;
            color: #991b1b;
        }

        .admin-badge {
            background: #dbeafe;
            color: var(--primary);
            font-size: 10px;
            padding: 2px 10px;
            border-radius: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .badge-info-custom {
            background: var(--primary-light) !important;
            color: var(--primary) !important;
            font-weight: 600 !important;
            padding: 4px 12px !important;
            border-radius: 16px !important;
            border: 1px solid var(--border-focus) !important;
            font-size: 11px !important;
        }

        /* Empty State */
        .empty-state {
            padding: 40px 20px;
            text-align: center;
        }

        .empty-state i {
            font-size: 56px;
            color: #d1d5db;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .empty-state h4 {
            color: #0f172a;
            font-size: 11.5px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .empty-state p {
            color: #64748b;
            font-size: 11.5px;
            margin-bottom: 0;
        }

        /* ==================== TOAST CUSTOMIZATIONS ==================== */
        #toast-container>div {
            opacity: 1 !important;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15) !important;
            border-radius: 10px !important;
            padding: 14px 16px 14px 50px !important;
            background-position: 16px center !important;
            background-repeat: no-repeat !important;
            background-size: 20px !important;
            width: auto !important;
            max-width: 350px !important;
        }

        #toast-container>div:hover {
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.2) !important;
        }

        .toast-success {
            background-color: #10b981 !important;
        }

        .toast-error {
            background-color: #ef4444 !important;
        }

        .toast-warning {
            background-color: #f59e0b !important;
        }

        .toast-info {
            background-color: var(--primary) !important;
        }

        /* Mark Attendance drawer: titled sections, compact fields, worked-hours preview (2026-12-16) */
        #markAttendanceDrawer .mad-section {
            font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .4px;
            margin: 14px 0 8px; padding-bottom: 4px; border-bottom: 1px solid #eef2f7;
        }
        #markAttendanceDrawer .mad-section:first-child { margin-top: 2px; }
        #markAttendanceDrawer .form-label { font-size: 11.5px; font-weight: 600; color: #334155; margin-bottom: 3px; }
        /* field-label icons: small, in line with the label text */
        #markAttendanceDrawer .form-label > i, #bulkMarkDrawer .form-label > i { font-size: 10.5px !important; line-height: 1; vertical-align: -1px; margin-right: 3px !important; opacity: .9; }
        #markAttendanceDrawer .form-control { font-size: 12px; }
        #markAttendanceDrawer .attendance-status-select { padding: 7px 12px; font-size: 12px; border-radius: 8px; }
        #markAttendanceDrawer .row.g-3 { --bs-gutter-y: .6rem; --bs-gutter-x: .75rem; }
        #markAttendanceDrawer .form-check-label { font-size: 12px !important; color: #334155; }
        #markAttendanceDrawer .mad-marked-by {
            background: var(--primary-light); border: 1px solid var(--border-focus); color: var(--primary);
            padding: 6px 10px; font-size: 11.5px; border-radius: 8px; margin-top: 8px;
        }
        .mad-worked { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; font-size: 12px;
            padding: 6px 10px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; color: #334155; }
        .mad-worked strong { color: #0f172a; font-size: 13px; }
        .mad-worked .mad-tag { font-size: 10.5px; font-weight: 600; padding: 1px 8px; border-radius: 10px; }
        .mad-worked .mad-tag.late, .mad-worked .mad-tag.early { background: #FEF3C7; color: #92400E; }
        .mad-worked .mad-tag.ok { background: #DCFCE7; color: #166534; }
        .mad-worked.is-error { background: #FEF2F2; border-color: #FECACA; color: #B91C1C; }
        .mad-worked.is-warn { background: #FFFBEB; border-color: #FDE68A; color: #92400E; }

        /* Half Day Status Select Custom Styles */
        .attendance-status-select {
            width: 100%;
            padding: 10px 14px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 11.5px;
            background: white;
            transition: all 0.3s ease;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2364748b' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            cursor: pointer;
        }

        .attendance-status-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(13, 110, 253, 0.18);
            outline: none;
        }











        /* Responsive Pagination */
        @media (max-width: 768px) {



        }

        @media (max-width: 480px) {
            .pagination .page-item.hide-mobile {
                display: none;
            }
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }


            .employee-info {
                min-width: 100px;
            }

            .employee-avatar {
                width: 28px;
                height: 28px;
                font-size: 10px;
            }

            .employee-name-text {
                font-size: 11px;
            }

            .employee-email-text {
                font-size: 8px;
            }


            .modal-dialog {
                margin: 10px;
            }

        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 8px;
            }

            .stats-card {
                padding: 12px 14px;
                gap: 10px;
            }

            .stats-icon-wrapper {
                width: 36px;
                height: 36px;
            }

            .stats-icon-wrapper i {
                font-size: 18px !important;
            }

            .stats-amount-main {
                font-size: 11.5px;
            }

            .stats-label {
                font-size: 9px;
            }
        }
        /* Break column (alternating punches: Out → next In) */
        .brk-total { display: inline-flex; align-items: center; gap: 4px; font-weight: 600; font-size: 12px; color: #0B5ED7; background: #EFF6FF; border-radius: 6px; padding: 2px 8px; cursor: help; white-space: nowrap; }
        .brk-total i { font-size: 11px; }
        .brk-count, .brk-span { font-size: 10.5px; color: #94a3b8; margin-top: 2px; white-space: nowrap; }
        .brk-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 10px; font-weight: 600; border-radius: 999px; padding: 2px 8px; margin-top: 3px; white-space: nowrap; text-decoration: none; }
        .brk-badge--now { background: #0D6EFD; color: #fff; }
        .brk-badge--warn { background: #fef3c7; color: #92400e; }
        .brk-badge--warn:hover { background: #fde68a; color: #78350f; }
    </style>
@endsection

@section('content-area')
    <x-ui.page-header title="Team Attendance" />

    <div class="main-content" style="padding: 20px !important;">
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stats-card total-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-users"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['total'] ?? 0 }}</div>
                    <div class="stats-label">Total Team</div>
                </div>
            </div>
            <div class="stats-card present-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-check-circle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['present'] ?? 0 }}</div>
                    <div class="stats-label">Present</div>
                </div>
            </div>
            <div class="stats-card absent-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-x-circle"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['absent'] ?? 0 }}</div>
                    <div class="stats-label">Absent</div>
                </div>
            </div>
            <div class="stats-card leave-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-calendar"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['on_leave'] ?? 0 }}</div>
                    <div class="stats-label">On Leave</div>
                </div>
            </div>
            <div class="stats-card holiday-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-home"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['holiday'] ?? 0 }}</div>
                    <div class="stats-label">Holiday</div>
                </div>
            </div>
            <div class="stats-card weekoff-card">
                <div class="stats-icon-wrapper">
                    <i class="feather-sun"></i>
                </div>
                <div class="stats-content">
                    <div class="stats-amount-main">{{ $statusCount['weekoff'] ?? 0 }}</div>
                    <div class="stats-label">Week Off</div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-wrapper">
            <div class="filter-header">
                <div class="filter-title">
                    <i class="feather-filter"></i>
                    Filter Team Members
                </div>
                @if (request()->hasAny(['date', 'status', 'search', 'branch_id']))
                    <a href="{{ route('team.index') }}" class="reset-btn"
                        style="height: auto; padding: 4px 12px; font-size: 12px;">
                        <i class="feather-x"></i> Clear Filters
                    </a>
                @endif
            </div>

            <form action="{{ route('team.index') }}" method="GET" id="filterForm">
                <div class="filter-row">
                    <div class="filter-item search">
                        <div class="search-wrapper">
                            <i class="feather-search"></i>
                            <input type="text" name="search" placeholder="Search by name, ID, email..."
                                value="{{ request('search') }}">
                        </div>
                    </div>

                    <div class="filter-item date-picker">
                        <input type="date" name="date" value="{{ request('date', date('Y-m-d')) }}"
                            max="{{ date('Y-m-d') }}" onchange="this.form.submit()">
                    </div>

                    <div class="filter-item status-filter">
                        <select name="status" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="present" {{ request('status') == 'present' ? 'selected' : '' }}>✅ Present
                            </option>
                            <option value="absent" {{ request('status') == 'absent' ? 'selected' : '' }}>❌ Absent</option>
                            <option value="on_leave" {{ request('status') == 'on_leave' ? 'selected' : '' }}>🏖️ On Leave
                            </option>
                            <option value="holiday" {{ request('status') == 'holiday' ? 'selected' : '' }}>🎉 Holiday
                            </option>
                            <option value="week_off" {{ request('status') == 'week_off' ? 'selected' : '' }}>📅 Week Off
                            </option>
                            <option value="halfday" {{ request('status') == 'halfday' ? 'selected' : '' }}>📅 Halfday
                            </option>
                            <option value="checked_in_only" {{ request('status') == 'checked_in_only' ? 'selected' : '' }}>
                                ⏳ Checked In Only</option>

                        </select>
                    </div>

                    <div class="filter-item branch-filter">
                        <select name="branch_id" onchange="this.form.submit()">
                            <option value="">All Branches</option>
                            @foreach ($allBranches as $branch)
                                <option value="{{ $branch->id }}"
                                    {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item branch-filter">
                        <select name="department_id" onchange="this.form.submit()">
                            <option value="">All Departments</option>
                            @foreach ($allDepartments as $department)
                                <option value="{{ $department->id }}"
                                    {{ request('department_id') == $department->id ? 'selected' : '' }}>
                                    {{ $department->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item branch-filter">
                        <select name="designation_id" onchange="this.form.submit()">
                            <option value="">All Designations</option>
                            @foreach ($allDesignations as $designation)
                                <option value="{{ $designation->id }}"
                                    {{ request('designation_id') == $designation->id ? 'selected' : '' }}>
                                    {{ $designation->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item">
                        <a href="{{ route('team.index') }}" class="reset-btn filter-reset-icon" title="Reset filters" aria-label="Reset filters"><i class="feather-refresh-cw"></i></a>
                    </div>
                </div>
            </form>
        </div>

        @php
            // Admin / HR / Manager (own reportees) may mark attendance — one employee
            // (row button) or several at once (checkboxes + bulk bar).
            $canBulkMark = app(\App\Services\RbacService::class)->can(auth()->user(), 'attendance', 'edit');
        @endphp

        @if ($canBulkMark)
            <!-- Bulk bar: shown while one or more employees are ticked -->
            <div id="bulkBar" class="alert alert-secondary d-none align-items-center gap-2 py-2 px-2 flex-wrap mb-2">
                <span><strong id="bulkCount">0</strong> selected</span>
                <button type="button" class="btn btn-sm btn-primary" id="openBulkMark">
                    <i class="feather-edit-2 me-1"></i> Mark attendance
                </button>
                <button type="button" class="btn btn-sm btn-light ms-auto" id="clearSel">Clear</button>
            </div>
        @endif

        <!-- Team Members Table -->
        <div class="row">
            <div class="col-lg-12">
                <div class="card stretch stretch-full">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table" id="teamTable">
                                <thead>
                                    <tr>
                                        @if ($canBulkMark)
                                            <th style="width:28px"><input type="checkbox" id="selectAll" title="Select all on this page"></th>
                                        @endif
                                        <th width="40">#</th>
                                        <th>Employee</th>
                                        <th>Designation</th>
                                        <th>Department</th>
                                        <th>Branch</th>
                                        <th>Shift</th>
                                        <th>Status</th>
                                        <th>Punch In</th>
                                        <th>Punch Out</th>
                                        <th>Total Hours</th>
                                        @if ($breaksEnabled ?? false)
                                            <th title="Time between an Out punch and the next In punch">Break</th>
                                        @endif
                                        <th width="120">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($teamData as $index => $member)
                                        @php
                                            $status = strtolower($member->status ?? 'absent');
                                            $statusClass = match ($status) {
                                                'present' => 'badge-present',
                                                'absent' => 'badge-absent',
                                                'on_leave',
                                                'first half leave',
                                                'second half leave',
                                                'full day leave'
                                                    => 'badge-on_leave',
                                                'halfday' => 'badge-halfday',
                                                'first_half' => 'badge-first_half',
                                                'second_half' => 'badge-second_half',
                                                'holiday' => 'badge-holiday',
                                                'week_off', 'week off' => 'badge-week_off',
                                                'checked in only' => 'badge-checked_in_only',
                                                default => 'badge-secondary',
                                            };
                                            $statusLabel = match ($status) {
                                                'present' => 'Present',
                                                'absent' => 'Absent',
                                                'on_leave' => 'On Leave',
                                                'first half leave' => 'First Half Leave',
                                                'second half leave' => 'Second Half Leave',
                                                'full day leave' => 'Full Day Leave',
                                                'halfday' => 'Half Day',
                                                'first_half' => 'First Half',
                                                'second_half' => 'Second Half',
                                                'holiday' => 'Holiday',
                                                'week_off', 'week off' => 'Week Off',
                                                'checked in only' => 'Checked In Only',
                                                default => ucfirst($status),
                                            };
                                            $statusDot = match ($status) {
                                                'present' => 'present',
                                                'absent' => 'absent',
                                                'on_leave',
                                                'first half leave',
                                                'second half leave',
                                                'full day leave'
                                                    => 'on_leave',
                                                'halfday' => 'halfday',
                                                'first_half' => 'first_half',
                                                'second_half' => 'second_half',
                                                'holiday' => 'holiday',
                                                'week_off', 'week off' => 'week_off',
                                                'checked in only' => 'checked_in_only',
                                                default => 'absent',
                                            };
                                            $isAbsent = $status == 'absent';
                                            $isAdmin =
                                                app(\App\Services\RbacService::class)->scopeFor(
                                                    auth()->user(),
                                                    'attendance',
                                                    'edit',
                                                ) === 'company';
                                            // Managers may mark their own reportees; the roster is already
                                            // filtered to reporting_head, and MarkAttendanceRequest re-checks.
                                            $canMarkAttendance = app(\App\Services\RbacService::class)->can(
                                                auth()->user(),
                                                'attendance',
                                                'edit',
                                            );

                                            // Calculate serial number with pagination
                                            $serialNumber =
                                                ($teamData->currentPage() - 1) * $teamData->perPage() +
                                                $loop->index +
                                                1;
                                        @endphp
                                        <tr>
                                            @if ($canBulkMark)
                                                <td><input type="checkbox" class="row-sel" value="{{ $member->id }}"
                                                        data-name="{{ $member->name }}" data-emp="{{ $member->employee_id }}"></td>
                                            @endif
                                            <td>{{ $serialNumber }}</td>
                                            <td class="position-relative">
                                                <div class="employee-info">
                                                    <div class="employee-avatar">
                                                        {{ strtoupper(substr($member->name ?? 'N/A', 0, 2)) }}
                                                    </div>
                                                    <div class="employee-details">
                                                        <div class="employee-name-text"><a href="{{ route('team.member-detail', ['id' => encrypt($member->id)]) }}" class="employee-name-link stretched-link" title="View Member">{{ $member->name ?? 'N/A' }}</a>
                                                            <small>( {{ $member->employee_id ?? 'N/A' }} )</small>
                                                        </div>
                                                        <div class="employee-email-text">
                                                            {{ $member->email ?? 'N/A' }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>{{ $member->designation ?? 'N/A' }}</td>
                                            <td>{{ $member->department ?? 'N/A' }}</td>
                                            <td>{{ $member->branch ?? 'N/A' }}</td>
                                            <td>
                                                {{-- Same chip as the Shift roster: colour bar, name, time; dashed "+" for an additional shift. --}}
                                                @forelse ($member->shifts ?? [] as $dayShift)
                                                    <div><span class="shift-chip {{ $dayShift->extra ? 'shift-chip-extra' : '' }}" @if ($dayShift->extra) title="Additional shift" @endif
                                                        style="border-left-color: {{ $dayShift->color }}; background: {{ $dayShift->color }}22;">
                                                        {{ $dayShift->extra ? '+ ' : '' }}{{ $dayShift->name }}
                                                        <span class="t">{{ $dayShift->time }}</span>
                                                    </span></div>
                                                @empty
                                                    <span class="chip-unassigned">&mdash;</span>
                                                @endforelse
                                            </td>
                                            @php
                                                // Per-shift lines only once a shift was punched; otherwise the day badge (Absent / Leave / Holiday ...).
                                                $multiShiftWorked = ($member->shift_sessions ?? collect())->contains(fn ($s) => $s->in);
                                            @endphp
                                            <td>
                                                @if ($multiShiftWorked)
                                                    {{-- 2+ shifts: each shift's own status, in line with its clock in / out. --}}
                                                    @foreach ($member->shift_sessions as $session)
                                                        @php
                                                            [$sessionClass, $sessionDot, $sessionLabel] = match ($session->state) {
                                                                'present' => ['badge-present', 'present', 'Present'],
                                                                'checked_in' => ['badge-checked_in_only', 'checked_in_only', 'Checked In'],
                                                                default => $currentDate < now()->toDateString()
                                                                    ? ['badge-absent', 'absent', 'Absent']
                                                                    : ['badge-not_started', 'not_started', 'Not started'],
                                                            };
                                                        @endphp
                                                        <div class="text-nowrap {{ $loop->first ? 'mb-1' : 'mt-2' }}">
                                                            @if ($session->is_extra ?? false)
                                                                <span class="badge bg-light text-primary border fs-10" title="Paid as overtime / extra working day per company policy">Extra</span>
                                                            @endif
                                                            <span class="badge {{ $sessionClass }}"><span class="status-dot {{ $sessionDot }}"></span>{{ $sessionLabel }}</span>
                                                        </div>
                                                    @endforeach
                                                @else
                                                <span class="badge {{ $statusClass }}">
                                                    <span class="status-dot {{ $statusDot }}"></span>
                                                    {{ $statusLabel }}
                                                </span>
                                                @endif
                                            </td>
                                            @if ($multiShiftWorked)
                                                {{-- 2+ shifts worked: one line per shift. --}}
                                                @foreach (['in', 'out'] as $side)
                                                    <td>
                                                        @foreach ($member->shift_sessions as $session)
                                                            <div class="text-nowrap {{ $loop->first ? 'mb-1' : 'mt-2' }}">
                                                                @if ($session->{$side})
                                                                    <span style="font-weight: 500; color: #0f172a;">{{ $session->{$side}->format('d M Y, h:i A') }}</span>
                                                                @else
                                                                    <span class="text-muted">{{ $side === 'out' && $session->in ? 'ongoing' : '—' }}</span>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </td>
                                                @endforeach
                                            @else
                                            <td>
                                                @if ($member->punch_in)
                                                    <span style="font-weight: 500; color: #0f172a;">
                                                        {{ \Carbon\Carbon::parse($member->punch_in)->format('d M Y, h:i A') }}
                                                    </span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($member->punch_out)
                                                    <span style="font-weight: 500; color: #0f172a;">
                                                        {{ \Carbon\Carbon::parse($member->punch_out)->format('d M Y, h:i A') }}
                                                    </span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            @endif
                                            <td>
                                                @if ($member->punch_in && $member->punch_out)
                                                    @php
                                                        $clockIn = \Carbon\Carbon::parse($member->punch_in);
                                                        $clockOut = \Carbon\Carbon::parse($member->punch_out);
                                                        $diff = $clockIn->diff($clockOut);
                                                        $hours = $diff->h + $diff->i / 60;
                                                    @endphp
                                                    <span style="font-weight: 600; color: var(--primary);">
                                                        {{ $member->total_hours }} hrs
                                                    </span>
                                                    @if (($breaksEnabled ?? false) && ($member->break['break_count'] ?? 0) > 0 && $member->break['span_minutes'])
                                                        <div class="brk-span">In office {{ intdiv($member->break['span_minutes'], 60) }}h {{ str_pad($member->break['span_minutes'] % 60, 2, '0', STR_PAD_LEFT) }}m</div>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            @if ($breaksEnabled ?? false)
                                                @php
                                                    $brk = $member->break ?? null;
                                                    $fmtMin = fn ($m) => $m >= 60 ? intdiv($m, 60) . 'h ' . str_pad($m % 60, 2, '0', STR_PAD_LEFT) . 'm' : $m . ' min';
                                                    $brkTip = $brk ? collect($brk['breaks'])->map(fn ($b) => \Carbon\Carbon::parse($b['start'])->format('h:i A') . ' – ' . \Carbon\Carbon::parse($b['end'])->format('h:i A') . ' · ' . $fmtMin($b['minutes']))->implode("\n") : '';
                                                @endphp
                                                <td>
                                                    @if ($brk && $brk['break_count'] > 0)
                                                        <span class="brk-total" title="{{ $brkTip }}">
                                                            <i class="feather-coffee"></i> {{ $fmtMin($brk['break_minutes']) }}
                                                        </span>
                                                        <div class="brk-count">{{ $brk['break_count'] }} {{ \Illuminate\Support\Str::plural('break', $brk['break_count']) }}</div>
                                                    @elseif (! ($brk['on_break_since'] ?? null))
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                    @if ($brk['on_break_since'] ?? null)
                                                        <span class="brk-badge brk-badge--now" title="Last punch was an Out">
                                                            On break · since {{ \Carbon\Carbon::parse($brk['on_break_since'])->format('h:i A') }}
                                                        </span>
                                                    @endif
                                                    @if ($brk['needs_review'] ?? false)
                                                        <a href="{{ route('team.member-detail', ['id' => encrypt($member->id)]) }}" class="brk-badge brk-badge--warn"
                                                            title="A punch is missing (e.g. Out, Out). Breaks may be wrong until the punches are fixed.">
                                                            <i class="feather-alert-triangle"></i> Check punches
                                                        </a>
                                                    @endif
                                                </td>
                                            @endif
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <!-- View Button -->
                                                    <a href="{{ route('team.member-detail', ['id' => encrypt($member->id)]) }}"
                                                        class="action-btn view-btn" title="View Member">
                                                        <i class="feather-eye"></i>
                                                    </a>

                                                    <!-- Mark Attendance Button - Admin / HR / Manager (own reportees) -->
                                                    @if ($canMarkAttendance)
                                                        <button type="button" class="action-btn mark-btn"
                                                            onclick="openMarkAttendanceModal({{ $member->id }}, '{{ $member->name }}', '{{ $member->employee_id }}', '{{ $member->designation ?? 'N/A' }}', '{{ $member->punch_in ? \Carbon\Carbon::parse($member->punch_in)->format('H:i') : '' }}', '{{ $member->punch_out ? \Carbon\Carbon::parse($member->punch_out)->format('H:i') : '' }}')"
                                                            title="Mark Attendance">
                                                            <i class="feather-edit-2"></i>
                                                        </button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ ($canBulkMark ? 12 : 11) + (($breaksEnabled ?? false) ? 1 : 0) }}" class="text-center py-5">
                                                <div class="empty-state">
                                                    <i class="feather-users"></i>
                                                    <h4>No Team Members Found</h4>
                                                    <p>No team members available for the selected date.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if ($teamData->count() > 0)
                        <x-ui.pagination-footer :paginator="$teamData" label="members" />
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    <!-- Mark Attendance Drawer -->
    <x-ui.drawer id="markAttendanceDrawer" title="Mark Attendance" width="480px">
                    <!-- Employee Info -->
                    <div class="employee-info-card mb-3">
                        <div class="eic-top">
                            <div class="avatar-lg" id="modalEmployeeAvatar">
                                {{-- Dynamic --}}
                            </div>
                            <div class="info">
                                <h6 id="modalEmployeeName">Employee Name</h6>
                                <p>
                                    <span class="eic-id" id="modalEmployeeId">ID</span>
                                    <span id="modalEmployeeDesignation" title="Designation">Designation</span>
                                </p>
                            </div>
                            <span class="eic-date">
                                <i class="feather-calendar me-1"></i><span id="modalMarkDateLabel">{{ \Carbon\Carbon::parse(request('date', date('Y-m-d')))->format('d M Y') }}</span>
                            </span>
                        </div>
                        {{-- What is recorded for the day right now (hours worked filled by updateRecordedCard()) --}}
                        <div class="eic-times">
                            <div>
                                <span class="eic-icon in"><i class="feather-log-in"></i></span>
                                <span class="min-w-0">
                                    <span class="eic-label">Clock in</span>
                                    <span class="eic-value" id="modalRecordedIn">—</span>
                                </span>
                            </div>
                            <div>
                                <span class="eic-icon out"><i class="feather-log-out"></i></span>
                                <span class="min-w-0">
                                    <span class="eic-label">Clock out</span>
                                    <span class="eic-value" id="modalRecordedOut">—</span>
                                </span>
                            </div>
                            <div>
                                <span class="eic-icon hrs"><i class="feather-clock"></i></span>
                                <span class="min-w-0">
                                    <span class="eic-label">Worked</span>
                                    <span class="eic-value" id="modalRecordedHours">—</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Shift Info -->
                    <div class="shift-info-card mb-3" id="shiftInfoCard">
                        <!-- 2+ shifts that day: pick the one being marked (one shift = fixed, no picker) -->
                        <div class="mb-2" id="modalShiftPickWrap" style="display: none;">
                            <label class="shift-label d-block mb-1" for="modalShiftPick">Mark attendance for shift <span class="required">*</span></label>
                            <select class="form-control form-control-sm" id="modalShiftPick"></select>
                        </div>
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <div>
                                <span class="shift-label">Shift:</span>
                                <span class="shift-value" id="modalShiftName">Loading...</span>
                            </div>
                            <div>
                                <span class="shift-label">Start:</span>
                                <span class="shift-value" id="modalShiftStart">--:--</span>
                            </div>
                            <div>
                                <span class="shift-label">End:</span>
                                <span class="shift-value" id="modalShiftEnd">--:--</span>
                            </div>
                            <div>
                                <span class="shift-badge regular" id="modalShiftType">☀️ Regular Shift</span>
                            </div>
                        </div>
                        <div class="mt-2 small text-muted" id="shiftNote" style="display: none;">
                            <i class="feather-info me-1"></i>
                            <span id="shiftNoteText"></span>
                        </div>
                    </div>

                    <form id="markAttendanceForm" method="POST">
                        @csrf
                        <input type="hidden" name="user_id" id="markUserId">
                        <input type="hidden" name="user_shift_id" id="markUserShiftId">

                        <div class="mad-section">Status &amp; dates</div>
                        <!-- Attendance Status, then the day to mark + optional range end side by side -->
                        <div class="row g-3 mb-1">
                        <div class="col-12">
                            <label class="form-label">
                                <i class="feather-check-circle me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                Attendance Status <span class="required">*</span>
                            </label>
                            <select class="attendance-status-select form-control" name="status" id="attendanceStatus">
                                <option value="present">✅ Present (Full Day)</option>
                                <option value="half_day">🌓 Half Day</option>
                                <option value="first_half_leave">🌅 First Half Leave (Morning)</option>
                                <option value="second_half_leave">🌇 Second Half Leave (Afternoon)</option>
                                <option value="on_leave">📅 On Leave (Full Day)</option>
                                <option value="absent">❌ Absent</option>
                                <option value="holiday">🎉 Holiday</option>
                                <option value="weekoff">🛌 Week Off</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- The day being marked: any past day or today (loads that day's shift + recorded times) -->
                        <div class="col-md-6">
                            <label class="form-label" for="attendanceDate">
                                <i class="feather-calendar me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                Date <span class="required">*</span>
                            </label>
                            <input type="date" class="form-control" name="date" id="attendanceDate"
                                value="{{ request('date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Optional date range: apply the same status from `date` through `end_date` -->
                        <div class="col-md-6">
                            <label class="form-label">
                                <i class="feather-calendar me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                Apply through <span class="text-muted" style="font-size: 11px;"
                                    title="Leave blank for a single day">(optional)</span>
                            </label>
                            <input type="date" class="form-control" name="end_date" id="attendanceEndDate"
                                value="{{ request('date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}">
                            <div class="invalid-feedback"></div>
                        </div>
                        </div>

                        <div class="row g-3" id="clockTimeFields">
                            <div class="col-12"><div class="mad-section mb-0">Time</div></div>
                            <div class="col-md-6">
                                <label class="form-label">
                                    <i class="feather-clock me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                    Clock In Time <span class="required">*</span>
                                </label>
                                <input type="time" class="form-control" name="clock_in" id="clockInTime">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">
                                    <i class="feather-clock me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                    Clock Out Time <span class="required" id="clockOutRequiredMark">*</span>
                                </label>
                                <input type="time" class="form-control" name="clock_out" id="clockOutTime">
                                <div class="invalid-feedback"></div>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-4">
                                <!-- Clock-in only: the employee forgot to clock in and is still working -->
                                <div class="form-check mb-0" id="stillWorkingField"
                                    title="Employee is still working — saves the clock-in and leaves the day open (today only)">
                                    <input class="form-check-input" type="checkbox" id="stillWorking">
                                    <label class="form-check-label" for="stillWorking" style="font-size: 12.5px;">
                                        Clock in only
                                    </label>
                                </div>
                                <!-- Clock-out only: shown when the employee clocked in and has no clock-out -->
                                <div class="form-check mb-0" id="clockOutOnlyField" style="display: none;"
                                    title="Employee forgot to clock out — keeps their clock-in and adds the clock-out">
                                    <input class="form-check-input" type="checkbox" id="clockOutOnly">
                                    <label class="form-check-label" for="clockOutOnly" style="font-size: 12.5px;">
                                        Clock out only
                                    </label>
                                </div>
                                <!-- The clock-out falls on the next calendar day (e.g. 06:30 → 09:00 next morning) -->
                                <div class="form-check mb-0" title="The employee left the next day — e.g. clock in 06:30, clock out 09:00 the next morning">
                                    <input class="form-check-input" type="checkbox" name="clock_out_next_day" value="1" id="clockOutNextDay">
                                    <label class="form-check-label" for="clockOutNextDay" style="font-size: 12.5px;">
                                        Clock-out is on the next day
                                    </label>
                                </div>
                            </div>
                            <!-- Live check of the times: worked hours, late / left early against the shift -->
                            <div class="col-12">
                                <div class="mad-worked" id="markWorkedPreview" style="display: none;" aria-live="polite"></div>
                            </div>
                        </div>

                        <div id="leaveTypeField" style="display: none;">
                            <div class="mad-section">Leave</div>
                            <label class="form-label">
                                <i class="feather-calendar me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                Leave Type <span class="required">*</span>
                            </label>
                            <select class="form-control" name="leave_type_id" id="leaveTypeId">
                                <option value="">-- Select leave type --</option>
                                @foreach ($leaveTypes ?? [] as $lt)
                                    <option value="{{ $lt->id }}">{{ $lt->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                            <small class="text-muted" style="font-size: 11px; display: block; margin-top: 4px;">
                                <i class="feather-info me-1"></i>
                                An approved leave will be created and the employee's balance deducted
                                (loss of pay if the balance is short).
                            </small>
                        </div>

                        <div>
                            <div class="mad-section">Notes</div>
                            <label class="form-label">
                                <i class="feather-message-square me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                                Remarks
                            </label>
                            <textarea class="form-control" name="remarks" id="attendanceRemarks" rows="2"
                                placeholder="e.g., Admin marked attendance for {{ \Carbon\Carbon::parse(request('date', date('Y-m-d')))->format('d M Y') }}"></textarea>
                        </div>

                        <div class="mad-marked-by">
                            <i class="feather-shield me-1"></i>
                            Marked by <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->role }})
                        </div>
                    </form>

                    <!-- Recent changes (audit trail) -->
                    <div class="mt-3">
                        <button type="button" class="btn btn-link p-0" style="font-size: 12px; text-decoration: none;"
                            onclick="toggleAttendanceLog()">
                            <i class="feather-clock me-1" id="attendanceLogToggleIcon"></i>
                            <span id="attendanceLogToggleText">Show recent changes</span>
                        </button>
                        <div id="attendanceLogPanel" style="display: none; margin-top: 8px;">
                            <div id="attendanceLogBody" style="max-height: 220px; overflow-y: auto; font-size: 12px;">
                                <div class="text-muted">Loading…</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-3">
                        <button type="button" class="btn btn-primary btn-sm" id="markAttendanceSubmitBtn"
                            onclick="submitMarkAttendance()">
                            <i class="feather-check me-1"></i> Mark Attendance
                        </button>
                        <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">
                            <i class="feather-x me-1"></i> Cancel
                        </button>
                    </div>
    </x-ui.drawer>

    @php $canBulkMark = $canBulkMark ?? app(\App\Services\RbacService::class)->can(auth()->user(), 'attendance', 'edit'); @endphp
    @if ($canBulkMark)
    <!-- Bulk Mark Attendance Drawer: same status for every ticked employee -->
    <x-ui.drawer id="bulkMarkDrawer" title="Mark Attendance — Selected Employees" width="480px">
        <div class="employee-info-card mb-3">
            <div class="eic-top">
                <div class="info">
                    <h6><span id="bulkMarkCount">0</span> employees selected</h6>
                    <p class="mb-0" id="bulkMarkNames" style="font-size: 12px; max-height: 66px; overflow-y: auto;"></p>
                </div>
                <span class="eic-date">
                    <i class="feather-calendar me-1"></i>{{ \Carbon\Carbon::parse(request('date', date('Y-m-d')))->format('d M Y') }}
                </span>
            </div>
        </div>

        <form id="bulkMarkForm">
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="feather-check-circle me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                        Attendance Status <span class="required">*</span>
                    </label>
                    <select class="attendance-status-select form-control" name="status" id="bulkStatus">
                        <option value="present">✅ Present (Full Day)</option>
                        <option value="half_day">🌓 Half Day</option>
                        <option value="first_half_leave">🌅 First Half Leave (Morning)</option>
                        <option value="second_half_leave">🌇 Second Half Leave (Afternoon)</option>
                        <option value="on_leave">📅 On Leave (Full Day)</option>
                        <option value="absent">❌ Absent</option>
                        <option value="holiday">🎉 Holiday</option>
                        <option value="weekoff">🛌 Week Off</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">
                        <i class="feather-calendar me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                        Apply through <span class="text-muted" style="font-size: 11px;">(optional)</span>
                    </label>
                    <input type="date" class="form-control" name="end_date" id="bulkEndDate"
                        value="{{ request('date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}">
                </div>
            </div>

            <div id="bulkClockFields">
                <div class="form-check mb-2" id="bulkShiftTimesField"
                    title="Each employee gets their own shift start and end time for the day">
                    <input class="form-check-input" type="checkbox" id="bulkUseShiftTimes" name="use_shift_times" value="1" checked>
                    <label class="form-check-label" for="bulkUseShiftTimes" style="font-size: 12.5px;">
                        Use each employee's shift timings
                    </label>
                </div>
                <div class="row g-3" id="bulkTimeInputs">
                    <div class="col-md-6">
                        <label class="form-label">
                            <i class="feather-clock me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                            Clock In Time <span class="required">*</span>
                        </label>
                        <input type="time" class="form-control" name="clock_in" id="bulkClockIn">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">
                            <i class="feather-clock me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                            Clock Out Time <span class="required">*</span>
                        </label>
                        <input type="time" class="form-control" name="clock_out" id="bulkClockOut">
                    </div>
                    <div class="col-12">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="clock_out_next_day" value="1" id="bulkNextDay">
                            <label class="form-check-label" for="bulkNextDay" style="font-size: 12.5px;">
                                Clock-out is on the next day
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-3" id="bulkLeaveTypeField" style="display: none;">
                <label class="form-label">
                    <i class="feather-calendar me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                    Leave Type <span class="required">*</span>
                </label>
                <select class="form-control" name="leave_type_id" id="bulkLeaveTypeId">
                    <option value="">-- Select leave type --</option>
                    @foreach ($leaveTypes ?? [] as $lt)
                        <option value="{{ $lt->id }}">{{ $lt->name }}</option>
                    @endforeach
                </select>
                <small class="text-muted" style="font-size: 11px; display: block; margin-top: 4px;">
                    <i class="feather-info me-1"></i>
                    An approved leave is created for each employee and their balance deducted
                    (loss of pay if the balance is short).
                </small>
            </div>

            <div class="mt-3">
                <label class="form-label">
                    <i class="feather-message-square me-1" style="color: var(--icon-color, #0D6EFD);"></i>
                    Remarks
                </label>
                <textarea class="form-control" name="remarks" id="bulkRemarks" rows="2"
                    placeholder="e.g., Office closed — marked for all selected employees"></textarea>
            </div>

            <div class="mt-2">
                <div class="alert alert-info"
                    style="background: var(--primary-light); border-color: var(--border-focus); color: var(--primary); padding: 8px 12px; font-size: 12px; border-radius: 8px;">
                    <i class="feather-shield me-1"></i>
                    Replaces whatever is recorded for these employees on the selected day(s).
                    Marked by <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->role }}).
                </div>
            </div>
        </form>

        <!-- Result of the last submit: who could not be marked and why -->
        <div id="bulkMarkResult" class="mt-2" style="display: none; font-size: 12px;"></div>

        <div class="d-flex gap-2 mt-3">
            <button type="button" class="btn btn-primary btn-sm" id="bulkMarkSubmitBtn" onclick="submitBulkMark()">
                <i class="feather-check me-1"></i> Mark <span id="bulkMarkBtnCount">0</span> employees
            </button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">
                <i class="feather-x me-1"></i> Cancel
            </button>
        </div>
    </x-ui.drawer>
    @endif
@endsection

@section('script-area')
    <script>
        $(document).ready(function() {
            // Auto-submit on date change
            $('#filterForm input[name="date"]').on('change', function() {
                $('#filterForm').submit();
            });

            // Auto-submit the LIST FILTER on status change (scoped to the filter
            // form so it does not fire for the mark-attendance modal's own
            // status select, which also uses name="status").
            $('#filterForm select[name="status"]').on('change', function() {
                $('#filterForm').submit();
            });

            // Debounced live search, matching the employee list page's pattern.
            let searchTimeout;
            $('#filterForm input[name="search"]').on('keyup', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    $('#filterForm').submit();
                }, 500);
            });

            // Toastr options
            toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": "toast-top-right",
                "timeOut": "5000",
                "extendedTimeOut": "2000",
                "showMethod": "fadeIn",
                "hideMethod": "fadeOut",
                "tapToDismiss": true,
                "showDuration": 300,
                "hideDuration": 1000,
                "closeHtml": '<button>&times;</button>'
            };
        });

        /**
         * Open the Mark Attendance drawer with employee details.
         * punchIn / punchOut (HH:MM, may be empty) are the times already
         * recorded for the day — they are shown as they are, so changing only
         * one of them keeps the other.
         */
        // Mark Attendance for an employee with 2+ shifts that day: a shift picker. The chosen
        // shift fills the shift card, its own recorded times and the clock in/out defaults.
        function setupShiftPicker(shifts, asClock, isToday) {
            const pick = document.getElementById('modalShiftPick');
            const hm = t => t ? String(t).substring(0, 5) : '';
            pick.innerHTML = shifts.map((s, i) => `<option value="${i}">${s.is_additional ? '+ ' : ''}${s.shift_name} (${asClock(hm(s.start_time))} – ${asClock(hm(s.end_time))})</option>`).join('');
            const apply = s => {
                document.getElementById('markUserShiftId').value = s.user_shift_id || '';
                document.getElementById('modalShiftName').textContent = s.shift_name;
                document.getElementById('modalShiftStart').textContent = s.start_time || '--:--';
                document.getElementById('modalShiftEnd').textContent = s.end_time || '--:--';
                const type = document.getElementById('modalShiftType');
                type.textContent = s.is_overnight ? '🌙 Overnight Shift' : '☀️ Regular Shift';
                type.className = 'shift-badge ' + (s.is_overnight ? 'overnight' : 'regular');
                document.getElementById('shiftNote').style.display = s.is_overnight ? 'block' : 'none';
                document.getElementById('shiftNoteText').textContent = 'This is an overnight shift. Clock out time will be on the next day.';
                // This shift's own recorded times, else its schedule.
                const isOpen = s.clock_in !== '' && s.clock_out === '';
                document.getElementById('modalRecordedIn').textContent = asClock(s.clock_in);
                document.getElementById('modalRecordedOut').textContent = s.clock_out ? asClock(s.clock_out) : (isOpen ? 'Still working' : '—');
                document.getElementById('clockInTime').value = s.clock_in || hm(s.start_time);
                document.getElementById('clockInTime').dataset.recorded = s.clock_in;
                document.getElementById('clockOutTime').value = s.clock_out || (isOpen ? '' : hm(s.end_time));
                const clockOutOnly = document.getElementById('clockOutOnly');
                clockOutOnly.dataset.available = isOpen ? '1' : '';
                document.getElementById('stillWorking').checked = isOpen && isToday;
                clockOutOnly.checked = isOpen && !isToday;
                document.getElementById('clockOutNextDay').checked = false;
                onMarkStatusChange();
            };
            pick.onchange = () => apply(shifts[pick.value]);
            // Default: the shift still open, else the first not yet recorded, else the first.
            const firstOpen = shifts.findIndex(s => s.clock_in && !s.clock_out);
            const firstFree = shifts.findIndex(s => !s.clock_in);
            pick.value = String(firstOpen >= 0 ? firstOpen : Math.max(firstFree, 0));
            document.getElementById('modalShiftPickWrap').style.display = 'block';
            apply(shifts[pick.value]);
        }

        // 24h "HH:MM" → "h:mm AM/PM" for the recorded-times strip.
        function madClock(time) {
            if (!time) return '—';
            const [h, m] = time.split(':').map(Number);
            return ((h % 12) || 12) + ':' + String(m).padStart(2, '0') + (h < 12 ? ' AM' : ' PM');
        }

        // The day's recorded clock in / out → the employee card, the time inputs and the
        // clock-in only / clock-out only defaults.
        function applyMarkRecorded(punchIn, punchOut, isToday) {
            const clockInInput = document.getElementById('clockInTime');
            const clockOutInput = document.getElementById('clockOutTime');
            const hasRecorded = punchIn !== '';
            clockInInput.value = punchIn;
            clockInInput.dataset.recorded = punchIn;
            clockOutInput.value = punchOut;
            document.getElementById('modalRecordedIn').textContent = madClock(punchIn);
            document.getElementById('modalRecordedOut').textContent =
                punchOut ? madClock(punchOut) : (hasRecorded ? 'Still working' : '—');
            // Clocked in and not out yet: today the employee is probably still
            // working; on an earlier date they forgot to clock out.
            const isOpenDay = hasRecorded && punchOut === '';
            const clockOutOnly = document.getElementById('clockOutOnly');
            clockOutOnly.dataset.available = isOpenDay ? '1' : '';
            document.getElementById('stillWorking').checked = isOpenDay && isToday;
            clockOutOnly.checked = isOpenDay && !isToday;
            document.getElementById('clockOutNextDay').checked = false;
            onMarkStatusChange();
            return hasRecorded;
        }

        // Shift (and, when the server sends it, the recorded times) for the drawer's date.
        function loadMarkDay(userId, date, hasRecorded) {
            const isToday = date === '{{ date('Y-m-d') }}';
            const clockInInput = document.getElementById('clockInTime');
            const clockOutInput = document.getElementById('clockOutTime');
            const stillWorking = document.getElementById('stillWorking');

            document.getElementById('markUserShiftId').value = '';
            document.getElementById('modalShiftPickWrap').style.display = 'none';
            document.getElementById('modalShiftName').textContent = 'Loading...';
            document.getElementById('modalShiftStart').textContent = '--:--';
            document.getElementById('modalShiftEnd').textContent = '--:--';
            const shiftType = document.getElementById('modalShiftType');
            shiftType.textContent = '⏳ Loading...';
            shiftType.className = 'shift-badge regular';
            const drawer = document.getElementById('markAttendanceDrawer');
            drawer.dataset.loadingDate = date;

            const noShift = (label, badge) => {
                document.getElementById('modalShiftName').textContent = label;
                document.getElementById('modalShiftStart').textContent = '--:--';
                document.getElementById('modalShiftEnd').textContent = '--:--';
                shiftType.textContent = badge;
                shiftType.className = 'shift-badge no-shift';
                document.getElementById('shiftNote').style.display = 'none';
            };

            fetch('{{ route('team.get-user-shift') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ user_id: userId, date: date })
                })
                .then(response => response.json())
                .then(data => {
                    if (drawer.dataset.loadingDate !== date) return; // a newer date was picked meanwhile
                    // The day's own recorded times (any date the admin picks).
                    if (data.recorded) {
                        hasRecorded = applyMarkRecorded(data.recorded.clock_in || '', data.recorded.clock_out || '', isToday);
                    }
                    if (data.success && data.shift) {
                        const shift = data.shift;
                        document.getElementById('modalShiftName').textContent = shift.shift_name || 'Not Assigned';
                        document.getElementById('modalShiftStart').textContent = shift.start_time || '--:--';
                        document.getElementById('modalShiftEnd').textContent = shift.end_time || '--:--';
                        if (shift.is_overnight) {
                            shiftType.textContent = '🌙 Overnight Shift';
                            shiftType.className = 'shift-badge overnight';
                            document.getElementById('shiftNote').style.display = 'block';
                            document.getElementById('shiftNoteText').textContent =
                                'This is an overnight shift. Clock out time will be on the next day.';
                        } else {
                            shiftType.textContent = '☀️ Regular Shift';
                            shiftType.className = 'shift-badge regular';
                            document.getElementById('shiftNote').style.display = 'none';
                        }
                        // Nothing recorded for the day: default clock in/out to the shift.
                        if (!hasRecorded && shift.start_time) {
                            clockInInput.value = String(shift.start_time).substring(0, 5);
                        }
                        if (!hasRecorded && shift.end_time && !stillWorking.checked) {
                            clockOutInput.value = String(shift.end_time).substring(0, 5);
                        }
                        // 2+ shifts that day: choose which one this marks.
                        if ((data.shifts || []).length > 1) {
                            setupShiftPicker(data.shifts, madClock, isToday);
                        }
                    } else {
                        noShift('No Shift Assigned', '⚠️ No Shift');
                    }
                    updateWorkedPreview();
                })
                .catch(error => {
                    console.error('Error fetching shift:', error);
                    noShift('Error Loading Shift', '⚠️ Error');
                });
        }

        // The drawer's own date: card pill, default remarks, the range end's limits.
        function setMarkDate(date) {
            const d = new Date(date + 'T00:00:00');
            const label = isNaN(d) ? date : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
            document.getElementById('modalMarkDateLabel').textContent = label;
            document.getElementById('attendanceRemarks').value =
                `Admin ({{ auth()->user()->name }}) marked attendance for ${label}`;
            const rangeEnd = document.getElementById('attendanceEndDate');
            if (rangeEnd) {
                rangeEnd.min = date;
                rangeEnd.value = date;
            }
        }

        function openMarkAttendanceModal(userId, name, employeeId, designation, punchIn = '', punchOut = '') {
            const pageDate = document.querySelector('#filterForm input[name="date"]')?.value || '{{ date('Y-m-d') }}';
            const dateInput = document.getElementById('attendanceDate');
            dateInput.value = pageDate;

            document.getElementById('attendanceStatus').value = 'present';
            const hasRecorded = applyMarkRecorded(punchIn, punchOut, pageDate === '{{ date('Y-m-d') }}');

            // Set employee details
            document.getElementById('modalEmployeeAvatar').textContent = name.substring(0, 2).toUpperCase();
            document.getElementById('modalEmployeeName').textContent = name;
            document.getElementById('modalEmployeeId').textContent = employeeId || 'N/A';
            document.getElementById('modalEmployeeDesignation').textContent = designation || 'N/A';
            document.getElementById('markUserId').value = userId;

            setMarkDate(pageDate);
            loadMarkDay(userId, pageDate, hasRecorded);

            // Reset the recent-changes panel (lazy-loaded on toggle).
            const logPanel = document.getElementById('attendanceLogPanel');
            if (logPanel) {
                logPanel.style.display = 'none';
                logPanel.dataset.loadedFor = '';
                document.getElementById('attendanceLogToggleText').textContent = 'Show recent changes';
            }

            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('markAttendanceDrawer')).show();
        }

        // Picking another day in the drawer: that day's shift + recorded times, the range starts there.
        document.addEventListener('DOMContentLoaded', function () {
            const dateInput = document.getElementById('attendanceDate');
            if (!dateInput) return;
            dateInput.addEventListener('change', function () {
                const date = dateInput.value;
                const userId = document.getElementById('markUserId').value;
                if (!date || !userId) return;
                setMarkDate(date);
                loadMarkDay(userId, date, false);
            });
        });

        /**
         * Toggle + lazy-load the read-only attendance change log for the employee.
         */
        function toggleAttendanceLog() {
            const panel = document.getElementById('attendanceLogPanel');
            const label = document.getElementById('attendanceLogToggleText');
            if (!panel) return;

            if (panel.style.display === 'none') {
                panel.style.display = 'block';
                label.textContent = 'Hide recent changes';
                const userId = document.getElementById('markUserId').value;
                if (panel.dataset.loadedFor !== String(userId)) {
                    loadAttendanceLog(userId);
                }
            } else {
                panel.style.display = 'none';
                label.textContent = 'Show recent changes';
            }
        }

        function loadAttendanceLog(userId) {
            const body = document.getElementById('attendanceLogBody');
            const panel = document.getElementById('attendanceLogPanel');
            if (!userId) {
                body.innerHTML = '<div class="text-muted">No employee selected.</div>';
                return;
            }
            body.innerHTML = '<div class="text-muted">Loading…</div>';

            const url = '{{ route('team.attendance-log') }}?user_id=' + encodeURIComponent(userId);
            fetch(url, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                })
                .then(r => r.json())
                .then(data => {
                    if (!data.success || !Array.isArray(data.data) || data.data.length === 0) {
                        body.innerHTML = '<div class="text-muted">No recorded changes in the last 30 days.</div>';
                        return;
                    }
                    panel.dataset.loadedFor = String(userId);
                    body.innerHTML = data.data.map(row => {
                        const changes = (row.changes || [])
                            .map(c => {
                                const from = (c.from === null || c.from === '' || typeof c.from ===
                                    'undefined') ? '—' : c.from;
                                const to = (c.to === null || c.to === '' || typeof c.to === 'undefined') ?
                                    '—' : c.to;
                                return '<div style="padding-left:10px;"><code>' + escapeLogHtml(c.field) +
                                    '</code>: ' +
                                    escapeLogHtml(String(from)) + ' &rarr; ' + escapeLogHtml(String(to)) +
                                    '</div>';
                            })
                            .join('');
                        return '<div style="border-bottom:1px solid #eee; padding:6px 0;">' +
                            '<div><strong>' + escapeLogHtml(row.source || row.event_type || 'change') +
                            '</strong>' +
                            '<span class="text-muted"> · ' + escapeLogHtml(row.event_time || '') +
                            '</span></div>' +
                            '<div class="text-muted">by ' + escapeLogHtml(row.actor || 'System') +
                            (row.actor_role ? ' (' + escapeLogHtml(row.actor_role) + ')' : '') + '</div>' +
                            (row.reason ? '<div class="text-muted">' + escapeLogHtml(row.reason) + '</div>' :
                                '') +
                            changes +
                            '</div>';
                    }).join('');
                })
                .catch(() => {
                    body.innerHTML = '<div class="text-danger">Failed to load change history.</div>';
                });
        }

        function escapeLogHtml(s) {
            return String(s).replace(/[&<>"']/g, m => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            } [m]));
        }

        /**
         * Submit the mark attendance form via AJAX
         */
        // Statuses that need clock in/out; the rest are leave/absent.
        const CLOCK_STATUSES = ['present', 'half_day'];
        const LEAVE_STATUSES = ['on_leave', 'first_half_leave', 'second_half_leave'];

        function onMarkStatusChange() {
            const status = document.getElementById('attendanceStatus').value;
            const needsClock = CLOCK_STATUSES.includes(status);
            const isLeave = LEAVE_STATUSES.includes(status);
            document.getElementById('clockTimeFields').style.display = needsClock ? '' : 'none';
            document.getElementById('leaveTypeField').style.display = isLeave ? '' : 'none';

            // Clock-in only is offered for Present; a half day needs both times.
            const stillWorking = document.getElementById('stillWorking');
            document.getElementById('stillWorkingField').style.display = status === 'present' ? '' : 'none';
            // Clock-out only needs Present and an open clock-in on the day.
            const clockOutOnly = document.getElementById('clockOutOnly');
            const outOnlyAvailable = status === 'present' && clockOutOnly.dataset.available === '1';
            document.getElementById('clockOutOnlyField').style.display = outOnlyAvailable ? '' : 'none';
            if (status !== 'present') {
                stillWorking.checked = false;
            }
            if (!outOnlyAvailable) {
                clockOutOnly.checked = false;
            }
            onStillWorkingChange();
        }

        /* Worked-hours preview under Clock In / Clock Out (display only — the server still decides
           late / early / status). Compares with the shift shown in the drawer when it has times. */
        function madMinutes(text) {
            const m = String(text || '').match(/(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?/i);
            if (!m) return null;
            let h = parseInt(m[1], 10);
            const min = parseInt(m[2], 10);
            if (m[3]) { const pm = m[3].toUpperCase() === 'PM'; if (h === 12) h = pm ? 12 : 0; else if (pm) h += 12; }
            return h * 60 + min;
        }
        function madDuration(mins) {
            const h = Math.floor(mins / 60), m = mins % 60;
            return h + 'h ' + String(m).padStart(2, '0') + 'm';
        }
        function updateWorkedPreview() {
            const box = document.getElementById('markWorkedPreview');
            if (!box) return;
            const status = document.getElementById('attendanceStatus').value;
            const inV = madMinutes(document.getElementById('clockInTime').value);
            const outV = madMinutes(document.getElementById('clockOutTime').value);
            const nextDay = document.getElementById('clockOutNextDay').checked;
            const sStart = madMinutes(document.getElementById('modalShiftStart').textContent);
            const sEnd = madMinutes(document.getElementById('modalShiftEnd').textContent);
            box.className = 'mad-worked';
            if (!CLOCK_STATUSES.includes(status) || inV === null) { box.style.display = 'none'; return; }

            const tags = [];
            if (sStart !== null && inV > sStart) tags.push('<span class="mad-tag late">' + madDuration(inV - sStart) + ' late</span>');

            if (isClockInOnly() || outV === null) {
                box.innerHTML = '<i class="feather-clock"></i> Clock in only — the day stays open until they clock out. ' + tags.join(' ');
                box.style.display = '';
                return;
            }
            const worked = outV + (nextDay ? 1440 : 0) - inV;
            if (worked <= 0) {
                box.classList.add('is-error');
                box.innerHTML = '<i class="feather-alert-triangle"></i> Clock out is before clock in — tick "Clock-out is on the next day" if they left after midnight.';
                box.style.display = '';
                return;
            }
            if (sStart !== null && sEnd !== null) {
                const shiftEnd = sEnd + (sEnd <= sStart ? 1440 : 0);   // overnight shift ends the next day
                const out = outV + (nextDay ? 1440 : 0);
                if (out < shiftEnd) tags.push('<span class="mad-tag early">left ' + madDuration(shiftEnd - out) + ' early</span>');
                if (!tags.length) tags.push('<span class="mad-tag ok">on time</span>');
            }
            if (worked > 16 * 60) {
                box.classList.add('is-warn');
                tags.push('<span>Over 16 hours — please check the times.</span>');
            }
            box.innerHTML = '<i class="feather-clock"></i> <strong>' + madDuration(worked) + '</strong> worked ' + tags.join(' ');
            box.style.display = '';
        }
        /* Employee card: grey "—" when nothing is recorded, amber "Still working", and the hours
           between the recorded clock in / out (+24h when the clock-out is earlier = next day). */
        function updateRecordedCard() {
            const inEl = document.getElementById('modalRecordedIn');
            const outEl = document.getElementById('modalRecordedOut');
            const hrsEl = document.getElementById('modalRecordedHours');
            if (!inEl || !outEl || !hrsEl) return;
            [inEl, outEl].forEach(function (el) {
                const t = el.textContent.trim();
                el.classList.toggle('is-empty', t === '—' || t === '');
                el.classList.toggle('is-open', /still working/i.test(t));
            });
            const a = madMinutes(inEl.textContent), b = madMinutes(outEl.textContent);
            let txt = '—';
            if (a !== null && b !== null) {
                const d = b - a + (b < a ? 1440 : 0);
                txt = madDuration(d);
            } else if (a !== null && /still working/i.test(outEl.textContent)) {
                txt = 'In progress';
            }
            if (hrsEl.textContent !== txt) hrsEl.textContent = txt;
            hrsEl.classList.toggle('is-empty', txt === '—');
            hrsEl.classList.toggle('is-open', txt === 'In progress');
        }
        document.addEventListener('DOMContentLoaded', function () {
            ['clockInTime', 'clockOutTime', 'clockOutNextDay', 'stillWorking', 'clockOutOnly', 'attendanceStatus'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) { el.addEventListener('input', updateWorkedPreview); el.addEventListener('change', updateWorkedPreview); }
            });
            // the drawer fills times and the shift from code (no input events): refresh when they change
            const drawer = document.getElementById('markAttendanceDrawer');
            if (drawer) drawer.addEventListener('shown.bs.offcanvas', updateWorkedPreview);
            const obs = new MutationObserver(function () { setTimeout(function () { updateRecordedCard(); updateWorkedPreview(); }, 0); });
            updateRecordedCard();
            ['modalShiftStart', 'modalShiftEnd', 'modalRecordedIn', 'modalRecordedOut'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) obs.observe(el, { childList: true, characterData: true, subtree: true });
            });
        });

        function isClockInOnly() {
            return document.getElementById('attendanceStatus').value === 'present'
                && document.getElementById('stillWorking').checked;
        }

        function isClockOutOnly() {
            return document.getElementById('attendanceStatus').value === 'present'
                && document.getElementById('clockOutOnly').checked;
        }

        function onStillWorkingChange() {
            const inOnly = isClockInOnly();
            const outOnly = isClockOutOnly();
            const clockIn = document.getElementById('clockInTime');
            const clockOut = document.getElementById('clockOutTime');
            clockOut.disabled = inOnly;
            if (inOnly) {
                clockOut.value = '';
            }
            // Clock-out only keeps the employee's own clock-in: shown, not editable.
            clockIn.disabled = outOnly;
            if (outOnly) {
                clockIn.value = clockIn.dataset.recorded || clockIn.value;
            }
            document.getElementById('clockOutRequiredMark').style.display = inOnly ? 'none' : '';
        }

        document.addEventListener('DOMContentLoaded', function() {
            const sel = document.getElementById('attendanceStatus');
            if (sel) {
                const stillWorking = document.getElementById('stillWorking');
                const clockOutOnly = document.getElementById('clockOutOnly');
                sel.addEventListener('change', onMarkStatusChange);
                // The two options are alternatives — ticking one clears the other.
                stillWorking.addEventListener('change', function() {
                    if (stillWorking.checked) clockOutOnly.checked = false;
                    onStillWorkingChange();
                });
                clockOutOnly.addEventListener('change', function() {
                    if (clockOutOnly.checked) stillWorking.checked = false;
                    onStillWorkingChange();
                });
                onMarkStatusChange();
            }
        });

        function submitMarkAttendance() {
            const form = document.getElementById('markAttendanceForm');
            const formData = new FormData(form);

            const status = document.getElementById('attendanceStatus').value;
            if (!status) {
                toastr.error('Please select an attendance status');
                return;
            }
            const needsClock = CLOCK_STATUSES.includes(status);
            const isLeave = LEAVE_STATUSES.includes(status);

            let clockIn = document.getElementById('clockInTime').value;
            let clockOut = document.getElementById('clockOutTime').value;

            const inOnly = isClockInOnly();

            if (needsClock) {
                if (!clockIn) {
                    toastr.error('Clock In time is required');
                    return;
                }
                if (!inOnly && !clockOut) {
                    toastr.error(status === 'present' ?
                        'Enter the Clock Out time, or tick "Clock in only" if the employee is still working' :
                        'Clock In and Clock Out are required for half day');
                    return;
                }
                clockIn = clockIn.substring(0, 5);
                clockOut = inOnly ? '' : clockOut.substring(0, 5);

                const timeRegex = /^([0-1][0-9]|2[0-3]):[0-5][0-9]$/;
                if (!timeRegex.test(clockIn) || (!inOnly && !timeRegex.test(clockOut))) {
                    toastr.error('Invalid time format. Please use HH:MM (24-hour).');
                    return;
                }

                const shiftType = document.getElementById('modalShiftType');
                const isOvernight = shiftType && shiftType.textContent.includes('Overnight');
                // "Clock-out is on the next day" ticked: 21:00 → 03:00 is valid on any shift (or none).
                const nextDay = document.getElementById('clockOutNextDay')?.checked;
                if (!inOnly && !isOvernight && !nextDay && clockOut <= clockIn) {
                    toastr.error('Clock Out must be after Clock In for a regular shift');
                    return;
                }

                formData.set('clock_in', clockIn);
                if (inOnly) {
                    formData.delete('clock_out');
                    formData.delete('end_date');
                } else {
                    formData.set('clock_out', clockOut);
                }
                // Clock-out only: the server keeps the employee's own clock-in.
                if (isClockOutOnly()) {
                    formData.delete('clock_in');
                    formData.delete('end_date');
                    formData.set('clock_out_only', '1');
                }
            } else {
                formData.delete('clock_in');
                formData.delete('clock_out');
            }

            if (isLeave) {
                const ltId = document.getElementById('leaveTypeId').value;
                if (!ltId) {
                    toastr.error('Please select a leave type');
                    return;
                }
                formData.set('leave_type_id', ltId);
            } else {
                formData.delete('leave_type_id');
            }

            formData.set('status', status);
            let attendanceStatus = status;

            // Show loading state
            const submitBtn = document.getElementById('markAttendanceSubmitBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="feather-loader me-1"></i> Saving...';
            submitBtn.disabled = true;

            // The day picked in the drawer (defaults to the page's date)
            const selectedDate = document.getElementById('attendanceDate').value || '{{ date('Y-m-d') }}';
            formData.set('date', selectedDate);
            // A chosen shift applies to a single day only; a range marks whole days.
            if (formData.get('end_date') && formData.get('end_date') !== selectedDate) {
                formData.delete('user_shift_id');
            }

            // Log the data being sent for debugging
            console.log('Sending data:');
            for (var pair of formData.entries()) {
                console.log(pair[0] + ': ' + pair[1]);
            }

            fetch('{{ route('team.mark-attendance') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;

                    if (data.success === true) {
                        let message = data.message || 'Attendance marked successfully!';

                        // Add shift info to success message
                        if (data.shift_details && data.shift_details.is_overnight) {
                            message += ' (Overnight shift: ' +
                                data.shift_details.clock_in + ' to ' +
                                data.shift_details.clock_out + ')';
                        }

                        // Add status info
                        const statusLabels = {
                            'present': 'Present (Full Day)',
                            'half_day': 'Half Day',
                            'first_half_leave': 'First Half Leave',
                            'second_half_leave': 'Second Half Leave',
                            'on_leave': 'On Leave',
                            'absent': 'Absent',
                            'holiday': 'Holiday',
                            'weekoff': 'Week Off'
                        };
                        const statusLabel = statusLabels[attendanceStatus] || attendanceStatus;
                        message += ' | Status: ' + statusLabel;

                        toastr.success(message);
                        const drawer = bootstrap.Offcanvas.getInstance(document.getElementById('markAttendanceDrawer'));
                        if (drawer) {
                            drawer.hide();
                        }
                        // Reload page after 1.5 seconds
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    } else {
                        toastr.error(data.message || 'Failed to mark attendance');
                    }
                })
                .catch(error => {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                    toastr.error('An error occurred while marking attendance');
                    console.error('Error:', error);
                });
        }

        // ==================== BULK MARK (several employees, same status) ====================
        const bulkSelected = () => Array.from(document.querySelectorAll('.row-sel:checked'));

        function syncBulk() {
            const n = bulkSelected().length;
            $('#bulkBar').toggleClass('d-none', n === 0).toggleClass('d-flex', n > 0);
            $('#bulkCount').text(n);
            const all = document.querySelectorAll('.row-sel');
            const sa = document.getElementById('selectAll');
            if (sa) {
                sa.checked = all.length > 0 && n === all.length;
                sa.indeterminate = n > 0 && n < all.length;
            }
        }

        function onBulkStatusChange() {
            const status = document.getElementById('bulkStatus').value;
            const needsClock = CLOCK_STATUSES.includes(status);
            const isLeave = LEAVE_STATUSES.includes(status);
            const useShift = document.getElementById('bulkUseShiftTimes');

            document.getElementById('bulkClockFields').style.display = needsClock ? '' : 'none';
            // Shift timings only make sense for a full present day; half day needs real times.
            document.getElementById('bulkShiftTimesField').style.display = status === 'present' ? '' : 'none';
            if (status !== 'present') useShift.checked = false;
            document.getElementById('bulkTimeInputs').style.display = (needsClock && !useShift.checked) ? '' : 'none';
            document.getElementById('bulkLeaveTypeField').style.display = isLeave ? '' : 'none';
        }

        $(document).on('change', '.row-sel', syncBulk);
        $('#selectAll').on('change', function() {
            $('.row-sel').prop('checked', this.checked);
            syncBulk();
        });
        $('#clearSel').on('click', function() {
            $('.row-sel, #selectAll').prop('checked', false);
            syncBulk();
        });
        $('#bulkStatus').on('change', onBulkStatusChange);
        $('#bulkUseShiftTimes').on('change', onBulkStatusChange);

        $('#openBulkMark').on('click', function() {
            const rows = bulkSelected();
            if (!rows.length) {
                toastr.warning('Select at least one employee.');
                return;
            }
            document.getElementById('bulkMarkCount').textContent = rows.length;
            document.getElementById('bulkMarkBtnCount').textContent = rows.length;
            document.getElementById('bulkMarkNames').textContent =
                rows.map(r => r.dataset.name + (r.dataset.emp ? ' (' + r.dataset.emp + ')' : '')).join(', ');
            document.getElementById('bulkMarkResult').style.display = 'none';
            onBulkStatusChange();
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('bulkMarkDrawer')).show();
        });

        function submitBulkMark() {
            const ids = bulkSelected().map(r => r.value);
            const status = document.getElementById('bulkStatus').value;
            const useShift = status === 'present' && document.getElementById('bulkUseShiftTimes').checked;
            const needsTimes = CLOCK_STATUSES.includes(status) && !useShift;
            const clockIn = document.getElementById('bulkClockIn').value.substring(0, 5);
            const clockOut = document.getElementById('bulkClockOut').value.substring(0, 5);
            const leaveType = document.getElementById('bulkLeaveTypeId').value;

            if (!ids.length) { toastr.error('Select at least one employee.'); return; }
            if (needsTimes && (!clockIn || !clockOut)) {
                toastr.error('Enter Clock In and Clock Out' + (status === 'present' ? ', or tick "Use each employee\'s shift timings"' : ''));
                return;
            }
            if (needsTimes && !document.getElementById('bulkNextDay').checked && clockOut <= clockIn) {
                toastr.error('Clock Out must be after Clock In (tick "Clock-out is on the next day" for an overnight shift)');
                return;
            }
            if (LEAVE_STATUSES.includes(status) && !leaveType) { toastr.error('Please select a leave type'); return; }

            const fd = new FormData();
            ids.forEach(id => fd.append('user_ids[]', id));
            fd.set('date', document.querySelector('input[name="date"]').value || '{{ date('Y-m-d') }}');
            fd.set('end_date', document.getElementById('bulkEndDate').value || '');
            fd.set('status', status);
            if (useShift) fd.set('use_shift_times', '1');
            if (needsTimes) {
                fd.set('clock_in', clockIn);
                fd.set('clock_out', clockOut);
                if (document.getElementById('bulkNextDay').checked) fd.set('clock_out_next_day', '1');
            }
            if (LEAVE_STATUSES.includes(status)) fd.set('leave_type_id', leaveType);
            fd.set('remarks', document.getElementById('bulkRemarks').value || '');

            const btn = document.getElementById('bulkMarkSubmitBtn');
            const original = btn.innerHTML;
            btn.innerHTML = '<i class="feather-loader me-1"></i> Saving...';
            btn.disabled = true;

            fetch('{{ route('team.mark-attendance-bulk') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: fd
                })
                .then(r => r.json().then(data => ({ ok: r.ok, data })))
                .then(({ ok, data }) => {
                    btn.innerHTML = original;
                    btn.disabled = false;

                    if (!ok && !data.marked) {
                        toastr.error(data.message || 'Failed to mark attendance');
                        return;
                    }

                    const failed = data.failed || [];
                    if (failed.length) {
                        // Keep the drawer open so the admin sees who was not marked and why.
                        const box = document.getElementById('bulkMarkResult');
                        box.innerHTML = '<div class="alert alert-warning py-2 px-2 mb-0">' +
                            '<strong>' + failed.length + ' not marked:</strong><ul class="mb-0 ps-3">' +
                            failed.map(f => '<li>' + $('<span>').text(f.name).html() + ' — ' + $('<span>').text(f.reason).html() + '</li>').join('') +
                            '</ul></div>';
                        box.style.display = '';
                        (data.marked || []).length ? toastr.warning(data.message) : toastr.error(data.message);
                        if ((data.marked || []).length) {
                            document.getElementById('bulkMarkDrawer').addEventListener('hidden.bs.offcanvas', () => window.location.reload(), { once: true });
                        }
                        return;
                    }

                    toastr.success(data.message);
                    const drawer = bootstrap.Offcanvas.getInstance(document.getElementById('bulkMarkDrawer'));
                    if (drawer) drawer.hide();
                    setTimeout(() => window.location.reload(), 1200);
                })
                .catch(err => {
                    btn.innerHTML = original;
                    btn.disabled = false;
                    toastr.error('An error occurred while marking attendance');
                    console.error('Error:', err);
                });
        }
    </script>
@endsection
