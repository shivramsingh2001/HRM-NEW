@extends('client.layout.master')

@section('style')
    <style>
        /* Simplified Card Design — compact, attractive: small font/padding/margin,
           subtle shadow + hover lift (same anatomy as .stats-card elsewhere). */
        .main-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            margin-bottom: 10px;
            box-shadow: 0 1px 2px rgba(20, 30, 60, .04);
            transition: box-shadow .2s, border-color .2s;
        }

        .main-card:hover {
            box-shadow: 0 4px 12px -4px rgba(30, 50, 110, .12);
            border-color: #dfe5f0;
        }

        .card-header-custom {
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            padding: 8px 12px;
            font-weight: 600;
            font-size: 12.5px;
            color: #374151;
            border-radius: 10px 10px 0 0;
        }

        .card-body-custom {
            padding: 12px;
        }

        /* Task Header */
        .task-header {
            background: linear-gradient(135deg, #0D6EFD, #0D6EFD);
            color: white;
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 10px;
        }

        .deadline-pill {
            font-size: 10px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .deadline-pill.overdue { background: rgba(255,255,255,.2); color: #fecaca; }
        .deadline-pill.soon { background: rgba(255,255,255,.2); color: #fde68a; }
        .deadline-pill.ok { background: rgba(255,255,255,.2); color: #bbf7d0; }

        .group-progress-track { background: #EFF6FF; border-radius: 999px; height: 8px; overflow: hidden; flex: 1; }
        .group-progress-fill { background: #0D6EFD; height: 100%; border-radius: 999px; transition: width .3s; }

        .task-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .task-meta {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .task-code {
            background: rgba(255, 255, 255, 0.2);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
        }

        /* Badge Styles */
        .status-badge,
        .priority-badge {
            padding: 2px 7px;
            border-radius: 12px;
            font-size: 10.5px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .status-badge::before,
        .priority-badge::before {
            content: '';
            width: 5px;
            height: 5px;
            border-radius: 50%;
            display: inline-block;
        }

        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }

        .status-pending::before {
            background: #92400e;
        }

        .status-in_progress {
            background-color: #dbeafe;
            color: #0D6EFD;
        }

        .status-in_progress::before {
            background: #0D6EFD;
        }

        .status-completed {
            background-color: #d1fae5;
            color: #065f46;
        }

        .status-completed::before {
            background: #065f46;
        }

        .status-approved {
            background-color: #dcfce7;
            color: #166534;
        }

        .status-approved::before {
            background: #166534;
        }

        .status-rejected {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .status-rejected::before {
            background: #991b1b;
        }

        .priority-low {
            background-color: #d1fae5;
            color: #065f46;
        }

        .priority-low::before {
            background: #065f46;
        }

        .priority-medium {
            background-color: #fef3c7;
            color: #92400e;
        }

        .priority-medium::before {
            background: #92400e;
        }

        .priority-high {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .priority-high::before {
            background: #991b1b;
        }

        .priority-critical {
            background-color: #EFF6FF;
            color: #0D6EFD;
        }

        .priority-critical::before {
            background: #0D6EFD;
        }

        /* Detail Items */
        .detail-section {
            margin-bottom: 12px;
        }

        .detail-section:last-child {
            margin-bottom: 0;
        }

        .detail-section-title {
            font-size: 11px;
            font-weight: 600;
            color: #6b7280;
            text-transform: uppercase;
            margin-bottom: 6px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 4px;
        }

        .detail-item {
            display: flex;
            padding: 6px 0;
            border-bottom: 1px solid #f3f4f6;
            align-items: center;
        }

        .detail-item:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 500;
            color: #4b5563;
            width: 110px;
            min-width: 110px;
            font-size: 12px;
        }

        .detail-value {
            flex: 1;
            color: #374151;
            font-size: 12px;
            line-height: 1.5;
        }

        /* .employee-info/.employee-avatar/.employee-details/.employee-name/
           .employee-email are centralized in client.layout.head (Team Leave's
           pattern) — no local .user-info/.user-avatar/.user-name/.user-email copy. */

        /* Updates Section */
        .update-card {
            background: #f9fafb;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 6px;
            border: 1px solid #e5e7eb;
        }

        .update-card:last-child {
            margin-bottom: 0;
        }

        .update-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }

        .update-meta {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .update-date {
            font-size: 10.5px;
            color: #6b7280;
            background: #e5e7eb;
            padding: 2px 6px;
            border-radius: 4px;
        }

        .update-remarks {
            display: flex;
            gap: 6px;
            color: #374151;
            font-size: 12px;
            line-height: 1.5;
            background: white;
            border: 1px solid #eef0f3;
            border-left: 2px solid #0D6EFD;
            border-radius: 4px;
            padding: 6px 8px;
            margin-top: 4px;
        }

        .update-remarks i {
            color: var(--icon-color, #0D6EFD);
            font-size: 11px;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .update-remarks.is-empty {
            color: #9ca3af;
            font-style: italic;
            border-left-color: #d1d5db;
        }

        .update-remarks.is-empty i {
            color: #9ca3af;
        }

        /* Attachments */
        .file-attachment {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            background: #EFF6FF;
            border-radius: 6px;
            color: #0D6EFD;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.2s;
            border: 1px solid #bfd3f7;
            font-size: 12px;
        }

        .file-attachment:hover {
            background: #bfd3f7;
            text-decoration: none;
            color: #0D6EFD;
        }

        .voice-attachment {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            background: #EFF6FF;
            border-radius: 6px;
            color: #0D6EFD;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.2s;
            border: 1px solid #bfd3f7;
            font-size: 12px;
        }

        .voice-attachment:hover {
            background: #bfd3f7;
            text-decoration: none;
            color: #0D6EFD;
        }

        /* Deadline Status */
        .deadline-status {
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 600;
            margin-left: 6px;
        }

        .deadline-overdue {
            background-color: #fee2e2;
            color: #dc2626;
        }

        .deadline-soon {
            background-color: #fef3c7;
            color: #d97706;
        }

        .deadline-ok {
            background-color: #d1fae5;
            color: #059669;
        }

        /* Buttons */
        .btn-custom {
            padding: 5px 10px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 18px 16px;
            color: #9ca3af;
        }

        .empty-state i {
            font-size: 26px;
            margin-bottom: 6px;
            color: #d1d5db;
        }

        .empty-state p {
            font-size: 12px;
            margin-bottom: 0;
        }

        /* Compact Table Layout */
        .table-compact {
            font-size: 13px;
        }

        .table-compact th,
        .table-compact td {
            padding: 8px 12px;
        }

        /* Audio Player Compact */
        audio {
            height: 32px;
            width: 100%;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .card-body-custom {
                padding: 12px;
            }

            .detail-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }

            .detail-label {
                width: 100%;
                min-width: 100%;
            }

            .update-header {
                flex-direction: column;
                gap: 6px;
                align-items: flex-start;
            }

            .task-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }
        }

        /* ==================== STATUS UPDATE / REVIEW MODALS ==================== */
        #statusUpdateModal .modal-header,
        #approvalModal .modal-header {
            background: #fff !important;
            border-bottom: 1px solid #edf2f7 !important;
            padding: 10px 16px !important;
        }
        #statusUpdateModal .modal-header .fs-18,
        #approvalModal .modal-header .fs-18 {
            font-size: 13px !important;
            color: #1e293b !important;
        }
        #statusUpdateModal .form-group label,
        #approvalModal .form-group label {
            font-size: 11px !important;
        }
        #statusUpdateModal .form-control,
        #approvalModal .form-control {
            font-size: 11.5px !important;
            padding: 6px 10px !important;
        }
        #statusUpdateModal .btn,
        #approvalModal .btn {
            font-size: 11.5px !important;
            padding: 6px 14px !important;
        }
        #statusUpdateModal .btn-primary,
        #approvalModal .btn-primary {
            background: #0D6EFD !important;
            border-color: #0D6EFD !important;
        }
        #statusUpdateModal .btn-primary:hover,
        #approvalModal .btn-primary:hover {
            background: #0B5ED7 !important;
            border-color: #0B5ED7 !important;
        }
        #statusUpdateModal .btn-modal-cancel,
        #approvalModal .btn-modal-cancel {
            background: #eef3fd !important;
            border: 1px solid #bfd3f7 !important;
            color: #0D6EFD !important;
        }
        #statusUpdateModal .btn-modal-cancel:hover,
        #approvalModal .btn-modal-cancel:hover {
            background: #dbeafe !important;
            color: #0D6EFD !important;
        }

        /* ===== Task detail redesign (2026-12-04) ===== */
        /* must beat the theme's .nxl-container .nxl-content .main-content (3 classes) */
        .nxl-container .nxl-content .main-content.td-page { padding: 20px; }
        .td-page .min-w-0 { min-width: 0; }
        .status-hold, .status-blocked { background: #fff7ed; color: #c2410c; }
        .status-hold::before, .status-blocked::before { background: #f97316; }
        .status-cancelled { background: #f1f5f9; color: #475569; }
        .status-cancelled::before { background: #94a3b8; }
        .td-hero { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; background: #fff; border: 1px solid #e5eaf2; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; }
        .td-hero-main { display: flex; gap: 12px; min-width: 0; flex: 1; }
        .td-hero-icon { width: 42px; height: 42px; border-radius: 10px; background: var(--primary-light, #EFF6FF); display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .td-hero-icon i { font-size: 19px; color: var(--icon-color, #0D6EFD); }
        .td-hero-top { display: flex; gap: 6px; align-items: center; margin-bottom: 2px; }
        .td-code { font-size: 10.5px; font-weight: 700; color: #0D6EFD; background: #EFF6FF; border-radius: 5px; padding: 1px 7px; letter-spacing: .02em; }
        .td-mode { font-size: 10.5px; color: #64748b; }
        .td-title { font-size: 16px; font-weight: 700; color: #0f172a; margin: 0 0 6px; line-height: 1.3; word-break: break-word; }
        .td-hero-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .td-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; color: #334155; background: #f1f5f9; border-radius: 12px; padding: 2px 8px; }
        .td-chip a { color: #0D6EFD; font-weight: 600; }
        .td-hero-actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .td-btn { font-size: 11.5px; padding: 5px 12px; border-radius: 7px; }
        .td-due { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 600; border-radius: 12px; padding: 2px 8px; }
        .td-due i { font-size: 11px; }
        .td-due-bad { background: #fef2f2; color: #b91c1c; }
        .td-due-warn { background: #fffbeb; color: #b45309; }
        .td-due-ok { background: #f0fdf4; color: #15803d; }
        .td-due-muted { background: #f1f5f9; color: #475569; }
        .td-tone-bad { color: #b91c1c !important; } .td-tone-warn { color: #b45309 !important; } .td-tone-ok { color: #15803d !important; } .td-tone-muted { color: #64748b !important; }
        .td-notice { display: flex; gap: 8px; align-items: flex-start; font-size: 11.5px; border-radius: 10px; padding: 8px 12px; margin-bottom: 12px; border: 1px solid; }
        .td-notice i { margin-top: 2px; }
        .td-notice-bad { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
        .td-notice-info { background: #EFF6FF; border-color: #dbe6fb; color: #1e3a8a; }
        .td-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; margin-bottom: 12px; }
        .td-kpi { display: flex; gap: 10px; align-items: flex-start; background: #fff; border: 1px solid #e5eaf2; border-radius: 10px; padding: 10px 12px; }
        .td-kpi .ic { width: 32px; height: 32px; border-radius: 8px; background: var(--primary-light, #EFF6FF); display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .td-kpi .ic i { font-size: 15px; color: var(--icon-color, #0D6EFD); }
        .td-kpi > div { min-width: 0; flex: 1; }
        .td-kpi .lb { font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #94a3b8; }
        .td-kpi .vl { font-size: 13px; font-weight: 700; color: #0f172a; line-height: 1.3; }
        .td-kpi .sb { font-size: 10.5px; color: #64748b; }
        .td-bar { height: 6px; background: #EFF6FF; border-radius: 99px; overflow: hidden; margin-top: 5px; }
        .td-bar span { display: block; height: 100%; background: #0D6EFD; border-radius: 99px; }
        .td-card { background: #fff; border: 1px solid #e5eaf2; border-radius: 12px; overflow: hidden; }
        .td-card-head { display: flex; justify-content: space-between; align-items: center; padding: 9px 14px; border-bottom: 1px solid #eef2f7; font-size: 12.5px; font-weight: 700; color: #0f172a; }
        .td-card-head i { color: var(--icon-color, #0D6EFD); margin-right: 6px; font-size: 13px; }
        .td-count { font-size: 10.5px; font-weight: 600; color: #0D6EFD; background: #EFF6FF; border-radius: 10px; padding: 1px 8px; }
        .td-card-body { padding: 12px 14px; }
        .td-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px 14px; }
        .td-field-wide { grid-column: 1 / -1; }
        .td-field .lb, .td-desc .lb, .td-person-lb { font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #94a3b8; margin-bottom: 3px; }
        .td-field .vl { font-size: 12px; color: #0f172a; font-weight: 500; }
        .td-link { color: #0D6EFD; font-weight: 600; }
        .td-desc { margin-top: 12px; padding-top: 12px; border-top: 1px dashed #e5eaf2; }
        .td-desc-body { font-size: 12px; color: #334155; line-height: 1.6; background: #f8fafc; border-radius: 8px; padding: 9px 11px; word-break: break-word; }
        .td-tabs-bar { padding: 8px 12px; border-bottom: 1px solid #eef2f7; }
        .td-tabs { display: inline-flex; gap: 4px; background: #f4f6fb; border-radius: 20px; padding: 3px; list-style: none; margin: 0; flex-wrap: wrap; }
        .td-tabs button { border: 0; background: transparent; font-size: 11.5px; font-weight: 600; color: #475569; border-radius: 20px; padding: 5px 12px; display: inline-flex; align-items: center; gap: 5px; }
        .td-tabs button i { font-size: 12px; }
        .td-tabs button .ct { font-size: 10px; background: #e2e8f0; color: #334155; border-radius: 10px; padding: 0 6px; min-width: 18px; text-align: center; }
        .td-tabs button.active { background: #0D6EFD; color: #fff; }
        .td-tabs button.active .ct { background: rgba(255, 255, 255, .25); color: #fff; }
        .td-pane { padding: 12px 14px; }
        .td-av { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex: none; }
        .td-av-sm { width: 26px; height: 26px; }
        .td-av-ini { display: inline-flex; align-items: center; justify-content: center; background: #EFF6FF; color: #0D6EFD; font-size: 10.5px; font-weight: 700; text-transform: uppercase; }
        .td-tl { position: relative; padding-left: 18px; }
        .td-tl::before { content: ''; position: absolute; left: 5px; top: 4px; bottom: 4px; width: 2px; background: #e5eaf2; }
        .td-tl-item { position: relative; margin-bottom: 10px; }
        .td-tl-item:last-child { margin-bottom: 0; }
        .td-tl-dot { position: absolute; left: -18px; top: 12px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #cbd5e1; background: #94a3b8; }
        .dot-in_progress { background: #0D6EFD; } .dot-completed, .dot-approved { background: #16a34a; } .dot-rejected { background: #dc2626; } .dot-hold, .dot-blocked { background: #f97316; } .dot-pending { background: #eab308; }
        .td-tl-card { border: 1px solid #eef2f7; border-radius: 10px; padding: 8px 10px; background: #fff; }
        .td-tl-head { display: flex; gap: 8px; align-items: flex-start; }
        .td-tl-name { font-size: 11.5px; font-weight: 600; color: #0f172a; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
        .td-tl-time { font-size: 10px; color: #94a3b8; display: flex; align-items: center; gap: 4px; margin-top: 1px; }
        .td-tl-note { font-size: 11.5px; color: #334155; background: #f8fafc; border-left: 3px solid #bfdbfe; border-radius: 6px; padding: 6px 9px; margin-top: 6px; word-break: break-word; white-space: pre-line; }
        .td-empty { text-align: center; color: #94a3b8; padding: 22px 10px; }
        .td-empty i { font-size: 22px; display: block; margin-bottom: 6px; color: #cbd5e1; }
        .td-empty p { font-size: 11.5px; margin: 0; }
        .td-empty-sm { padding: 12px 6px; }
        .td-comment-form { display: flex; gap: 9px; align-items: flex-start; margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px solid #eef2f7; }
        .td-comment-form textarea { font-size: 11.5px; resize: vertical; min-height: 54px; }
        .td-comment { display: flex; gap: 9px; padding: 8px 0; border-bottom: 1px solid #f1f5f9; }
        .td-comment:last-child { border-bottom: 0; }
        .td-comment-body { flex: 1; min-width: 0; }
        .td-comment-head { display: flex; align-items: center; gap: 6px; }
        .td-comment-head strong { font-size: 11.5px; color: #0f172a; }
        .td-comment-head small { font-size: 10px; color: #94a3b8; }
        .td-comment-text { font-size: 11.5px; color: #334155; margin-top: 2px; white-space: pre-line; word-break: break-word; }
        .td-icon-btn { border: 0; background: transparent; width: 26px; height: 26px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 12px; flex: none; }
        .td-icon-btn:hover { background: #fef2f2; color: #dc2626; }
        a.td-icon-btn:hover { background: #EFF6FF; color: #0D6EFD; }
        .td-files-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 10px; font-size: 11px; flex-wrap: wrap; }
        .td-files { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
        .td-file, .td-voice { display: flex; align-items: center; gap: 9px; border: 1px solid #e5eaf2; border-radius: 10px; padding: 8px 10px; background: #fff; min-width: 0; }
        .td-file:hover { border-color: #bcd3fb; background: #f8fbff; }
        .td-voice { margin-bottom: 8px; }
        .td-voice audio { height: 30px; max-width: 100%; margin-top: 3px; }
        .td-file-ic { width: 32px; height: 32px; border-radius: 8px; background: var(--fb, #EFF6FF); color: var(--fc, #0D6EFD); display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 14px; }
        .td-file-text { flex: 1; min-width: 0; display: flex; flex-direction: column; text-decoration: none; }
        .td-file-name { font-size: 11.5px; font-weight: 600; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .td-file-meta { font-size: 10px; color: #94a3b8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .td-person { display: flex; align-items: center; gap: 9px; }
        .td-person-name { font-size: 11.5px; font-weight: 600; color: #0f172a; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
        .td-person-sub { font-size: 10.5px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .td-members { display: flex; flex-direction: column; gap: 6px; max-height: 360px; overflow-y: auto; }
        .td-member { background: #f8fafc; border-radius: 8px; padding: 6px 8px; }
        .td-lead { font-size: 9px; font-weight: 700; background: #0D6EFD; color: #fff; border-radius: 4px; padding: 0 5px; text-transform: uppercase; }
        .td-you { font-size: 9px; font-weight: 700; background: #EFF6FF; color: #0D6EFD; border-radius: 4px; padding: 0 5px; text-transform: uppercase; }
        .td-rule { font-size: 10.5px; color: #475569; margin-bottom: 8px; display: flex; align-items: center; gap: 4px; }
        .td-rule i { color: var(--icon-color, #0D6EFD); }
        .td-approval { border: 1px solid #eef2f7; border-left: 3px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; }
        .td-approval-approved { border-left-color: #16a34a; } .td-approval-rejected { border-left-color: #dc2626; } .td-approval-pending { border-left-color: #eab308; }
        .td-approval-row { display: flex; justify-content: space-between; font-size: 11px; color: #64748b; margin-top: 6px; }
        .td-approval-row strong { color: #0f172a; font-weight: 600; }
        @media (max-width: 575px) { .td-hero-actions { width: 100%; } .td-hero-actions .btn { flex: 1; } }
    </style>
@endsection

@section('content-area')
    {{-- Redesigned 2026-12-04: flat hero with actions, 4 small stat tiles, details grid, people/progress + approval
         sidebar, pill tabs (Activity / Comments / Attachments). JS hooks (ids / classes) unchanged. --}}
    @php
        $closed = in_array($task->status, ['completed', 'approved', 'rejected', 'cancelled'], true);
        $canUpdate = $myAssignment && in_array($myAssignment->individual_status, ['pending', 'in_progress', 'blocked']) && !in_array($task->status, ['approved', 'rejected', 'cancelled']);
        $canReview = $task->status === 'completed' && Auth::id() == $task->assigned_by_id && $approvals->isEmpty();
        $avatar = fn ($img) => $img ? (file_url($img, 'profile_photo') ?: asset('assets/images/avatar/1.png')) : asset('assets/images/avatar/1.png');
        $initials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') ?: 'NA';
        $label = fn ($s) => ucfirst(str_replace('_', ' ', (string) $s));
        $fileIcon = function ($name) {
            $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
            return match (true) {
                in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => ['feather-image', '#7c3aed', '#f5f3ff'],
                $ext === 'pdf' => ['feather-file-text', '#dc2626', '#fef2f2'],
                in_array($ext, ['xls', 'xlsx', 'csv'], true) => ['feather-grid', '#16a34a', '#f0fdf4'],
                in_array($ext, ['mp3', 'wav', 'm4a'], true) => ['feather-music', '#d97706', '#fffbeb'],
                default => ['feather-file', '#0D6EFD', '#EFF6FF'],
            };
        };
        $isGroup = $task->task_mode === 'group';
        $memberTotal = $isGroup ? $task->members->count() : 0;
        $memberDone = $isGroup ? $task->members->where('individual_status', 'completed')->count() : 0;
        $groupPct = $memberTotal > 0 ? (int) round($memberDone / $memberTotal * 100) : 0;
        $legacyFiles = ($task->file ? 1 : 0) + ($task->voice_file ? 1 : 0);
        $deadlineTone = $closed || $daysRemaining === null ? 'muted' : ($daysRemaining < 0 ? 'bad' : ($daysRemaining <= 2 ? 'warn' : 'ok'));
        $deadlineText = $closed || $daysRemaining === null ? $label($task->status) : ($daysRemaining < 0 ? 'Overdue by ' . abs($daysRemaining) . 'd' : ($daysRemaining == 0 ? 'Due today' : $daysRemaining . ' days left'));
    @endphp

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <x-ui.page-header title="Tasks Management" current="Task Details" :crumbs="[['label' => 'Tasks', 'url' => url()->previous()]]" />

    <div class="main-content td-page">
        {{-- Hero --}}
        <div class="td-hero">
            <div class="td-hero-main">
                <span class="td-hero-icon"><i class="{{ $isGroup ? 'feather-users' : 'feather-check-square' }}"></i></span>
                <div class="min-w-0">
                    <div class="td-hero-top">
                        <span class="td-code">{{ $task->task_code }}</span>
                        <span class="td-mode">{{ $isGroup ? 'Group task' : 'Individual task' }}</span>
                    </div>
                    <h1 class="td-title">{{ $task->title }}</h1>
                    <div class="td-hero-meta">
                        <span class="status-badge status-{{ $task->status }}">{{ $label($task->status) }}</span>
                        <span class="priority-badge priority-{{ $task->priority }}">{{ ucfirst($task->priority) }} priority</span>
                        @if (!$closed && $daysRemaining !== null)
                            <span class="td-due td-due-{{ $deadlineTone }}"><i class="{{ $daysRemaining < 0 ? 'feather-alert-triangle' : 'feather-clock' }}"></i>{{ $deadlineText }}</span>
                        @endif
                        @if ($task->project_name)
                            <span class="td-chip"><i class="feather-folder"></i>
                                @if ($task->project_id)
                                    <a href="{{ route('project.view-details', ['id' => encrypt($task->project_id)]) }}">{{ $task->project_name }}</a>
                                @else
                                    {{ $task->project_name }}
                                @endif
                            </span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="td-hero-actions">
                <a href="{{ url()->previous() }}" class="btn btn-light btn-sm td-btn"><i class="feather-arrow-left me-1"></i>Back</a>
                @if ($canReview)
                    <button type="button" class="btn btn-success btn-sm td-btn" onclick="showApprovalModal({{ $task->id }})"><i class="feather-check-circle me-1"></i>Review Task</button>
                @endif
                @if ($canUpdate)
                    <button type="button" class="btn btn-primary btn-sm td-btn" onclick="showStatusUpdateModal({{ $task->id }})"><i class="feather-edit-3 me-1"></i>Update Status</button>
                @endif
            </div>
        </div>

        @if ($isOverdue && !$closed)
            <div class="td-notice td-notice-bad"><i class="feather-alert-triangle"></i>
                <span>This task is past its deadline ({{ $formattedDeadlineDate }}).
                    @if ($canUpdate) You can still mark it completed, or ask for a new deadline from <strong>Update Status</strong>.@endif
                </span>
            </div>
        @elseif ($canReview)
            <div class="td-notice td-notice-info"><i class="feather-info"></i><span>The assignee marked this task completed. Review it to approve or reject.</span></div>
        @endif

        {{-- Stat tiles --}}
        <div class="td-kpis">
            <div class="td-kpi"><span class="ic"><i class="feather-calendar"></i></span>
                <div><div class="lb">Task Date</div><div class="vl">{{ $formattedTaskDate }}</div></div></div>
            <div class="td-kpi"><span class="ic"><i class="feather-flag"></i></span>
                <div><div class="lb">Deadline</div><div class="vl">{{ $formattedDeadlineDate }}</div>
                    <div class="sb td-tone-{{ $deadlineTone }}">{{ $deadlineText }}</div></div></div>
            <div class="td-kpi"><span class="ic"><i class="feather-pie-chart"></i></span>
                <div><div class="lb">{{ $isGroup ? 'Members Done' : 'Progress' }}</div>
                    <div class="vl">{{ $isGroup ? $memberDone . ' / ' . $memberTotal : $label($task->status) }}</div>
                    @if ($isGroup)<div class="td-bar"><span style="width:{{ $groupPct }}%"></span></div>@endif
                </div></div>
            <div class="td-kpi"><span class="ic"><i class="feather-activity"></i></span>
                <div><div class="lb">Activity</div><div class="vl">{{ $updates->count() }} updates</div>
                    <div class="sb">{{ $comments->count() }} comments · {{ $attachments->count() + $legacyFiles }} files</div></div></div>
        </div>

        <div class="row g-3">
            {{-- Left --}}
            <div class="col-xl-8 col-lg-7">
                <div class="td-card">
                    <div class="td-card-head"><span><i class="feather-file-text"></i>Task Details</span></div>
                    <div class="td-card-body">
                        <div class="td-grid">
                            <div class="td-field"><div class="lb">Task Code</div><div class="vl">{{ $task->task_code }}</div></div>
                            <div class="td-field"><div class="lb">Status</div><div class="vl"><span class="status-badge status-{{ $task->status }}">{{ $label($task->status) }}</span></div></div>
                            <div class="td-field"><div class="lb">Priority</div><div class="vl"><span class="priority-badge priority-{{ $task->priority }}">{{ ucfirst($task->priority) }}</span></div></div>
                            <div class="td-field"><div class="lb">Type</div><div class="vl">{{ $isGroup ? 'Group' : 'Individual' }}</div></div>
                            <div class="td-field"><div class="lb">Task Date</div><div class="vl">{{ $formattedTaskDate }}</div></div>
                            <div class="td-field"><div class="lb">Deadline</div><div class="vl">{{ $formattedDeadlineDate }}
                                @if (!$closed && $daysRemaining !== null)<span class="td-due td-due-{{ $deadlineTone }} ms-1">{{ $deadlineText }}</span>@endif</div></div>
                            @if ($task->project_name)
                                <div class="td-field td-field-wide"><div class="lb">Project</div><div class="vl">
                                    @if ($task->project_id)
                                        <a class="td-link" href="{{ route('project.view-details', ['id' => encrypt($task->project_id)]) }}">{{ $task->project_name }}</a>
                                    @else
                                        {{ $task->project_name }}
                                    @endif
                                    @if ($task->project_code)<span class="text-muted ms-1">({{ $task->project_code }})</span>@endif
                                </div></div>
                            @endif
                        </div>
                        <div class="td-desc">
                            <div class="lb">Description</div>
                            @if ($task->description)
                                <div class="td-desc-body">{!! nl2br(e($task->description)) !!}</div>
                            @else
                                <div class="td-desc-body text-muted fst-italic">No description added.</div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Tabs --}}
                <div class="td-card mt-3">
                    <div class="td-tabs-bar">
                        <ul class="td-tabs" id="tdTabs" role="tablist">
                            <li><button type="button" class="active" data-tab="activity"><i class="feather-activity"></i>Activity <span class="ct">{{ $updates->count() }}</span></button></li>
                            <li><button type="button" data-tab="comments"><i class="feather-message-circle"></i>Comments <span class="ct" id="commentCount">{{ $comments->count() }}</span></button></li>
                            <li><button type="button" data-tab="files"><i class="feather-paperclip"></i>Attachments <span class="ct" id="attachCount">{{ $attachments->count() + $legacyFiles }}</span></button></li>
                        </ul>
                    </div>

                    {{-- Activity --}}
                    <div class="td-pane" data-pane="activity">
                        @if ($updates->count() > 0)
                            <div class="td-tl">
                                @foreach ($updates as $update)
                                    <div class="td-tl-item">
                                        <span class="td-tl-dot dot-{{ $update->status ?? 'pending' }}"></span>
                                        <div class="td-tl-card">
                                            <div class="td-tl-head">
                                                <img src="{{ $avatar($update->updated_by_image) }}" class="td-av" alt="">
                                                <div class="min-w-0 flex-grow-1">
                                                    <div class="td-tl-name">{{ $update->updated_by_name }}
                                                        <span class="text-muted fw-normal">set status to</span>
                                                        <span class="status-badge status-{{ $update->status ?? 'pending' }}">{{ $label($update->status ?? 'pending') }}</span>
                                                    </div>
                                                    <div class="td-tl-time"><i class="feather-clock"></i>{{ \Carbon\Carbon::parse($update->date)->format('d M Y, h:i A') }}
                                                        · {{ \Carbon\Carbon::parse($update->date)->diffForHumans() }}</div>
                                                </div>
                                            </div>
                                            @if (trim((string) $update->remarks) !== '')
                                                <div class="td-tl-note">{{ $update->remarks }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="td-empty"><i class="feather-clock"></i><p>No status updates yet</p></div>
                        @endif
                    </div>

                    {{-- Comments --}}
                    <div class="td-pane d-none" data-pane="comments">
                        <form id="addCommentForm" class="td-comment-form">
                            @csrf
                            <span class="td-av td-av-ini">{{ $initials(Auth::user()->name) }}</span>
                            <div class="flex-grow-1">
                                <textarea class="form-control" id="commentInput" rows="2" maxlength="2000" placeholder="Write a comment…" required></textarea>
                                <div class="d-flex justify-content-end mt-2">
                                    <button type="submit" class="btn btn-primary btn-sm"><i class="feather-send me-1"></i>Post Comment</button>
                                </div>
                            </div>
                        </form>
                        <div id="commentList">
                            @forelse ($comments as $comment)
                                <div class="td-comment" data-comment-id="{{ $comment->id }}">
                                    <span class="td-av td-av-ini">{{ $initials($comment->user->name ?? 'Unknown') }}</span>
                                    <div class="td-comment-body">
                                        <div class="td-comment-head">
                                            <strong>{{ $comment->user->name ?? 'Unknown' }}</strong>
                                            <small title="{{ $comment->created_at->format('d M Y, h:i A') }}">{{ $comment->created_at->diffForHumans() }}</small>
                                            @if (app(\App\Services\TaskPermissionService::class)->canManageOwnedResource(auth()->user(), $comment->user_id))
                                                <button type="button" class="td-icon-btn delete-comment-btn ms-auto" data-id="{{ $comment->id }}" title="Delete comment"><i class="feather-trash-2"></i></button>
                                            @endif
                                        </div>
                                        <div class="td-comment-text">{{ $comment->comment }}</div>
                                    </div>
                                </div>
                            @empty
                                <div class="td-empty" id="noCommentsMsg"><i class="feather-message-circle"></i><p>No comments yet — start the conversation.</p></div>
                            @endforelse
                        </div>
                    </div>

                    {{-- Attachments --}}
                    <div class="td-pane d-none" data-pane="files">
                        <div class="td-files-head">
                            <span class="text-muted">Images, PDF, Word, Excel and audio files.</span>
                            <button type="button" class="btn btn-primary btn-sm" id="attachFileBtn"><i class="feather-upload me-1"></i>Upload Files</button>
                        </div>
                        <input type="file" id="attachmentFileInput" multiple style="display:none;" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,.mp3,.wav,.m4a">

                        @if ($task->voice_file)
                            @php $voicePath = file_url($task->voice_file, 'task_voice'); @endphp
                            <div class="td-voice">
                                <span class="td-file-ic" style="--fc:#d97706;--fb:#fffbeb"><i class="feather-mic"></i></span>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="td-file-name">Voice message</div>
                                    <audio controls preload="metadata"><source src="{{ $voicePath }}" type="audio/mpeg"></audio>
                                </div>
                                <a href="{{ $voicePath }}" download class="td-icon-btn" title="Download"><i class="feather-download"></i></a>
                            </div>
                        @endif

                        <div id="attachmentList" class="td-files">
                            @if ($task->file)
                                @php [$fi, $fc, $fb] = $fileIcon($task->file); @endphp
                                <div class="td-file">
                                    <span class="td-file-ic" style="--fc:{{ $fc }};--fb:{{ $fb }}"><i class="{{ $fi }}"></i></span>
                                    <a href="{{ file_url($task->file, 'task_document') }}" target="_blank" class="td-file-text">
                                        <span class="td-file-name">{{ basename($task->file) }}</span>
                                        <span class="td-file-meta">Added with the task</span>
                                    </a>
                                </div>
                            @endif
                            @foreach ($attachments as $att)
                                @php [$fi, $fc, $fb] = $fileIcon($att->file_name); @endphp
                                <div class="td-file" data-attachment-id="{{ $att->id }}">
                                    <span class="td-file-ic" style="--fc:{{ $fc }};--fb:{{ $fb }}"><i class="{{ $fi }}"></i></span>
                                    <a href="{{ $att->file_url }}" target="_blank" class="td-file-text">
                                        <span class="td-file-name">{{ $att->file_name }}</span>
                                        <span class="td-file-meta">{{ $att->formatted_size }}@if ($att->uploadedBy) · {{ $att->uploadedBy->name }}@endif · {{ $att->created_at?->format('d M Y') }}</span>
                                    </a>
                                    <button type="button" class="td-icon-btn delete-attachment-btn" data-id="{{ $att->id }}" title="Delete"><i class="feather-trash-2"></i></button>
                                </div>
                            @endforeach
                        </div>
                        @if (!$legacyFiles && $attachments->isEmpty())
                            <div class="td-empty" id="noFilesMsg"><i class="feather-paperclip"></i><p>No attachments yet</p></div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Right --}}
            <div class="col-xl-4 col-lg-5">
                <div class="td-card">
                    <div class="td-card-head"><span><i class="feather-users"></i>People</span>
                        @if ($isGroup)<span class="td-count">{{ $memberTotal }} members</span>@endif
                    </div>
                    <div class="td-card-body">
                        <div class="td-person-lb">Assigned by</div>
                        <div class="td-person">
                            <img src="{{ $avatar($task->assigned_by_image) }}" class="td-av" alt="">
                            <div class="min-w-0"><div class="td-person-name">{{ $task->assigned_by_name }}</div><div class="td-person-sub">{{ $task->assigned_by_email }}</div></div>
                        </div>

                        @if ($isGroup)
                            <div class="td-person-lb mt-3 d-flex justify-content-between">
                                <span>Members</span><span class="td-tone-ok">{{ $memberDone }}/{{ $memberTotal }} done</span>
                            </div>
                            <div class="td-bar mb-2"><span style="width:{{ $groupPct }}%"></span></div>
                            @if ($task->group_completion_rule)
                                <div class="td-rule"><i class="feather-target"></i>Completes when: <strong>{{ $label($task->group_completion_rule) }}</strong>
                                    @if ($task->group_completion_rule === 'percentage') ({{ $task->completion_threshold }}%)@endif</div>
                            @endif
                            <div class="td-members">
                                @foreach ($task->members as $m)
                                    <div class="td-person td-member">
                                        <img src="{{ $avatar($m->profile_image) }}" class="td-av" alt="">
                                        <div class="min-w-0 flex-grow-1">
                                            <div class="td-person-name">{{ $m->name }}
                                                @if ($m->member_role === 'lead')<span class="td-lead">Lead</span>@endif
                                                @if ($m->user_id == Auth::id())<span class="td-you">You</span>@endif
                                            </div>
                                            <div class="td-person-sub">{{ $m->employee_id ? $m->employee_id . ' · ' : '' }}{{ $m->email }}</div>
                                        </div>
                                        <span class="status-badge status-{{ $m->individual_status ?? 'pending' }}">{{ $label($m->individual_status ?? 'pending') }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="td-person-lb mt-3">Assigned to</div>
                            <div class="td-person">
                                <img src="{{ $avatar($task->assigned_to_image) }}" class="td-av" alt="">
                                <div class="min-w-0"><div class="td-person-name">{{ $task->assigned_to_name }}</div><div class="td-person-sub">{{ $task->assigned_to_email }}</div></div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="td-card mt-3">
                    <div class="td-card-head"><span><i class="feather-shield"></i>Approval {{ $isGroup ? 'History' : 'Status' }}</span>
                        @if ($approvals->count() > 1)<span class="td-count">{{ $approvals->count() }}</span>@endif
                    </div>
                    <div class="td-card-body">
                        @forelse ($approvals as $approval)
                            <div class="td-approval td-approval-{{ $approval->approval_status }}">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="status-badge status-{{ $approval->approval_status }}">{{ ucfirst($approval->approval_status) }}</span>
                                    @if ($approval->approval_date)<small class="text-muted">{{ \Carbon\Carbon::parse($approval->approval_date)->format('d M Y') }}</small>@endif
                                </div>
                                @if ($isGroup && $approval->requested_by_name)
                                    <div class="td-approval-row"><span>Member</span><strong>{{ $approval->requested_by_name }}</strong></div>
                                @endif
                                <div class="td-person mt-2">
                                    <img src="{{ $avatar($approval->approved_by_image) }}" class="td-av td-av-sm" alt="">
                                    <div class="min-w-0"><div class="td-person-sub">Reviewed by</div><div class="td-person-name">{{ $approval->approved_by_name ?? '—' }}</div></div>
                                </div>
                                @if ($approval->remarks)
                                    <div class="td-tl-note mt-2">{{ $approval->remarks }}</div>
                                @endif
                            </div>
                        @empty
                            <div class="td-empty td-empty-sm"><i class="feather-shield"></i><p>{{ $task->status === 'completed' ? 'Waiting for review' : 'Reviewed after the task is completed' }}</p></div>
                        @endforelse

                        @if ($canReview)
                            <button type="button" class="btn btn-primary btn-sm w-100 mt-2" onclick="showApprovalModal({{ $task->id }})"><i class="feather-check-circle me-1"></i>Review Task</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    <!-- Update Status Drawer -->
    <div class="modal fade-scale" id="statusUpdateModal" tabindex="-1" aria-labelledby="statusUpdateModal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm compact-modal" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="d-flex flex-column mb-0">
                        <span class="fs-18 fw-bold mb-1">Update Task Status</span>
                    </h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal">
                        <i class="feather-x text-danger"></i>
                    </a>
                </div>
                <div class="modal-body p-0">
                    <div class="card m-0">
                        <div class="card-body">
                            <form id="statusUpdateForm">
                                @csrf
                                <input type="hidden" id="statusTaskId" name="task_id">
                                <div id="statusUpdateError" class="alert alert-danger d-none"></div>

                                <div class="form-group mb-3">
                                    <label class="fw-semibold" for="status">New Status *</label>
                                    <select name="status" id="status" class="form-control" required>
                                        <option value="" disabled selected>Select Status</option>
                                        <option value="in_progress">In Progress</option>
                                        <option value="hold">On Hold</option>
                                        <option value="completed">Completed</option>
                                    </select>
                                    <small class="text-danger error-text status_error"></small>
                                </div>

                                <div class="form-group mb-3">
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="extendDeadline" name="extend_deadline" value="1">
                                        <label class="form-check-label fw-semibold" for="extendDeadline" style="font-size:11.5px;">Request deadline extension</label>
                                    </div>
                                    <div id="deadlineFields" style="display:none;" class="mt-2">
                                        <label class="fw-semibold" for="newDeadline">New Deadline *</label>
                                        {{-- disabled (not sent) until "Request deadline extension" is ticked --}}
                                        <input type="date" class="form-control" id="newDeadline" name="new_deadline" min="{{ date('Y-m-d') }}" disabled>
                                        <small class="text-danger error-text new_deadline_error"></small>
                                        <small class="text-muted d-block mt-1">Current deadline: {{ $formattedDeadlineDate }}</small>
                                    </div>
                                </div>

                                <div class="form-group mb-3">
                                    <label class="fw-semibold" for="remarks">Remarks</label>
                                    <textarea name="remarks" id="remarks" class="form-control" rows="3" placeholder="Add remarks about this status update..."></textarea>
                                    <small class="text-danger error-text remarks_error"></small>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary" id="statusUpdateBtn">
                                        <span class="spinner-border spinner-border-sm d-none me-2"></span>Update Status
                                    </button>
                                    <a href="#" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Review/Approval Drawer -->
    <div class="modal fade-scale" id="approvalModal" tabindex="-1" aria-labelledby="approvalModal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered compact-modal" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="d-flex flex-column mb-0">
                        <span class="fs-18 fw-bold mb-1">Review Task</span>
                    </h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal">
                        <i class="feather-x text-danger"></i>
                    </a>
                </div>
                <div class="modal-body p-0">
                    <div class="card m-0">
                        <div class="card-body">
                            <form id="approvalForm">
                                @csrf
                                <input type="hidden" id="approvalTaskId" name="task_id">
                                <div id="approvalError" class="alert alert-danger d-none"></div>

                                <div class="form-group mb-3">
                                    <label class="fw-semibold" for="approval_status">Decision *</label>
                                    <select name="status" id="approval_status" class="form-control" required>
                                        <option value="" disabled selected>-- Select Decision --</option>
                                        <option value="approved">Approve</option>
                                        <option value="rejected">Reject (send back for rework)</option>
                                    </select>
                                    <small class="text-danger error-text approval_status_error"></small>
                                </div>

                                <div class="form-group mb-3">
                                    <label class="fw-semibold" for="approval_remarks">Remarks *</label>
                                    <textarea name="remarks" id="approval_remarks" class="form-control" rows="3" required placeholder="Add remarks about this decision..."></textarea>
                                    <small class="text-danger error-text approval_remarks_error"></small>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary" id="approvalSubmitBtn">
                                        <span class="spinner-border spinner-border-sm d-none me-2"></span>Submit Decision
                                    </button>
                                    <a href="#" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <script>
        // Simple modal functions
        function showStatusUpdateModal(taskId) {
            $('#statusUpdateForm')[0].reset();
            $('#statusUpdateForm .error-text').text('');
            $('#statusUpdateError').addClass('d-none').text('');
            $('#deadlineFields').hide();
            $('#newDeadline').prop({ disabled: true, required: false });
            $('#statusTaskId').val(taskId);
            new bootstrap.Modal(document.getElementById('statusUpdateModal')).show();
        }

        function showApprovalModal(taskId) {
            $('#approvalForm')[0].reset();
            $('#approvalForm .error-text').text('');
            $('#approvalError').addClass('d-none').text('');
            $('#approvalTaskId').val(taskId);
            new bootstrap.Modal(document.getElementById('approvalModal')).show();
        }

        $('#extendDeadline').on('change', function() {
            // the date box is only sent when an extension is asked for (an empty one failed validation)
            $('#deadlineFields').toggle(this.checked);
            $('#newDeadline').prop({ required: this.checked, disabled: !this.checked });
        });

        // Form submissions
        $('#statusUpdateForm').on('submit', function(e) {
            e.preventDefault();
            const form = $(this);
            const updateBtn = $('#statusUpdateBtn');

            updateBtn.prop('disabled', true);
            updateBtn.find('.spinner-border').removeClass('d-none');
            $('#statusUpdateForm .error-text').text('');
            $('#statusUpdateError').addClass('d-none').text('');

            $.ajax({
                url: '{{ route('task.update-status') }}',
                method: 'POST',
                data: form.serialize(),
                success: function(response) {
                    updateBtn.prop('disabled', false);
                    updateBtn.find('.spinner-border').addClass('d-none');

                    if (response.success) {
                        showToast(response.message || 'Status updated', 'success');
                        setTimeout(() => location.reload(), 1000);
                    } else {
                        showToast(response.message || 'Failed to update', 'error');
                    }
                },
                error: function(xhr) {
                    updateBtn.prop('disabled', false);
                    updateBtn.find('.spinner-border').addClass('d-none');
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        const errors = xhr.responseJSON.errors;
                        Object.keys(errors).forEach(function(field) {
                            $('.' + field + '_error').text(Array.isArray(errors[field]) ? errors[field][0] : errors[field]);
                        });
                    }
                    // also show the reason at the top of the form (field messages can sit in a hidden section)
                    const msg = xhr.responseJSON?.message || 'Error updating status';
                    $('#statusUpdateError').removeClass('d-none').text(msg);
                    showToast(msg, 'error');
                }
            });
        });

        $('#approvalForm').on('submit', function(e) {
            e.preventDefault();
            const form = $(this);
            const submitBtn = $('#approvalSubmitBtn');

            submitBtn.prop('disabled', true);
            submitBtn.find('.spinner-border').removeClass('d-none');
            $('#approvalForm .error-text').text('');
            $('#approvalError').addClass('d-none').text('');

            $.ajax({
                url: '{{ route('task.approval-status') }}',
                method: 'POST',
                data: form.serialize(),
                success: function(response) {
                    submitBtn.prop('disabled', false);
                    submitBtn.find('.spinner-border').addClass('d-none');

                    if (response.success) {
                        showToast(response.message || 'Decision recorded', 'success');
                        bootstrap.Modal.getInstance(document.getElementById('approvalModal'))?.hide();
                        setTimeout(() => location.reload(), 1000);
                    } else {
                        showToast(response.message || 'Failed to submit decision', 'error');
                    }
                },
                error: function(xhr) {
                    submitBtn.prop('disabled', false);
                    submitBtn.find('.spinner-border').addClass('d-none');
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        const errors = xhr.responseJSON.errors;
                        Object.keys(errors).forEach(function(field) {
                            $('.approval_' + field + '_error').text(Array.isArray(errors[field]) ? errors[field][0] : errors[field]);
                        });
                    }
                    showToast(xhr.responseJSON?.message || 'Error submitting decision', 'error');
                }
            });
        });

        // ==================== TABS (2026-12-04) ====================
        const tdEsc = s => $('<div>').text(s == null ? '' : String(s)).html();
        const tdInitials = n => String(n || '').split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA';
        const tdFileIcon = name => {
            const ext = String(name || '').split('.').pop().toLowerCase();
            if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) return ['feather-image', '#7c3aed', '#f5f3ff'];
            if (ext === 'pdf') return ['feather-file-text', '#dc2626', '#fef2f2'];
            if (['xls', 'xlsx', 'csv'].includes(ext)) return ['feather-grid', '#16a34a', '#f0fdf4'];
            if (['mp3', 'wav', 'm4a'].includes(ext)) return ['feather-music', '#d97706', '#fffbeb'];
            return ['feather-file', '#0D6EFD', '#EFF6FF'];
        };
        function tdShowTab(tab) {
            if (!$('.td-pane[data-pane="' + tab + '"]').length) tab = 'activity';
            $('#tdTabs button').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
            $('.td-pane').addClass('d-none').filter('[data-pane="' + tab + '"]').removeClass('d-none');
            try { sessionStorage.setItem('taskDetailTab', tab); } catch (e) {}
        }
        $('#tdTabs').on('click', 'button', function () { tdShowTab($(this).data('tab')); });
        try { tdShowTab(sessionStorage.getItem('taskDetailTab') || 'activity'); } catch (e) {}

        // ==================== COMMENTS ====================
        const currentTaskId = {{ $task->id }};

        $('#addCommentForm').on('submit', function(e) {
            e.preventDefault();
            const input = $('#commentInput');
            const comment = input.val().trim();
            if (!comment) return;

            const submitBtn = $(this).find('button[type="submit"]');
            submitBtn.prop('disabled', true);

            $.ajax({
                url: '{{ url('tasks') }}/' + currentTaskId + '/comments',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}', comment: comment },
                success: function(response) {
                    submitBtn.prop('disabled', false);
                    if (response.success) {
                        const c = response.data;
                        $('#noCommentsMsg').remove();
                        const html = `<div class="td-comment" data-comment-id="${c.id}">
                            <span class="td-av td-av-ini">${tdEsc(tdInitials(c.user_name))}</span>
                            <div class="td-comment-body">
                                <div class="td-comment-head">
                                    <strong>${tdEsc(c.user_name)}</strong>
                                    <small>${tdEsc(c.created_at_human)}</small>
                                    <button type="button" class="td-icon-btn delete-comment-btn ms-auto" data-id="${c.id}" title="Delete comment"><i class="feather-trash-2"></i></button>
                                </div>
                                <div class="td-comment-text">${tdEsc(c.comment)}</div>
                            </div>
                        </div>`;
                        $('#commentList').prepend(html);
                        $('#commentCount').text(parseInt($('#commentCount').text() || '0') + 1);
                        input.val('');
                        showToast('Comment added', 'success');
                    } else {
                        showToast(response.message || 'Failed to add comment', 'error');
                    }
                },
                error: function(xhr) {
                    submitBtn.prop('disabled', false);
                    showToast(xhr.responseJSON?.message || 'Error adding comment', 'error');
                }
            });
        });

        $(document).on('click', '.delete-comment-btn', function() {
            if (!confirm('Delete this comment?')) return;
            const id = $(this).data('id');
            const row = $(this).closest('[data-comment-id]');
            $.ajax({
                url: '{{ url('tasks/comments') }}/' + id + '/delete',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(response) {
                    if (response.success) {
                        row.fadeOut(200, function() { $(this).remove(); });
                        $('#commentCount').text(Math.max(0, parseInt($('#commentCount').text() || '0') - 1));
                        showToast('Comment deleted', 'success');
                    } else {
                        showToast(response.message || 'Failed to delete comment', 'error');
                    }
                },
                error: function(xhr) {
                    showToast(xhr.responseJSON?.message || 'Error deleting comment', 'error');
                }
            });
        });

        // ==================== ATTACHMENTS ====================
        $('#attachFileBtn').on('click', function() {
            $('#attachmentFileInput').trigger('click');
        });

        $('#attachmentFileInput').on('change', function() {
            const files = this.files;
            if (!files.length) return;

            const formData = new FormData();
            for (let i = 0; i < files.length; i++) {
                formData.append('files[]', files[i]);
            }

            const btn = $('#attachFileBtn');
            const originalHtml = btn.html();
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span>');

            $.ajax({
                url: '{{ url('tasks') }}/' + currentTaskId + '/attachments',
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    btn.prop('disabled', false).html(originalHtml);
                    if (response.success) {
                        $('#noFilesMsg').remove();
                        response.data.forEach(function(att) {
                            const ic = tdFileIcon(att.file_name);
                            const html = `<div class="td-file" data-attachment-id="${att.id}">
                                <span class="td-file-ic" style="--fc:${ic[1]};--fb:${ic[2]}"><i class="${ic[0]}"></i></span>
                                <a href="${tdEsc(att.file_url)}" target="_blank" class="td-file-text">
                                    <span class="td-file-name">${tdEsc(att.file_name)}</span>
                                    <span class="td-file-meta">${tdEsc(att.formatted_size)} · just now</span>
                                </a>
                                <button type="button" class="td-icon-btn delete-attachment-btn" data-id="${att.id}" title="Delete"><i class="feather-trash-2"></i></button>
                            </div>`;
                            $('#attachmentList').prepend(html);
                        });
                        $('#attachCount').text(parseInt($('#attachCount').text() || '0') + response.data.length);
                        showToast(response.message, 'success');
                    } else {
                        showToast(response.message || 'Failed to upload', 'error');
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html(originalHtml);
                    showToast(xhr.responseJSON?.message || 'Error uploading file', 'error');
                }
            });

            $(this).val('');
        });

        $(document).on('click', '.delete-attachment-btn', function() {
            if (!confirm('Delete this attachment?')) return;
            const id = $(this).data('id');
            const row = $(this).closest('[data-attachment-id]');
            $.ajax({
                url: '{{ url('tasks/attachments') }}/' + id + '/delete',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(response) {
                    if (response.success) {
                        row.fadeOut(200, function() { $(this).remove(); });
                        $('#attachCount').text(Math.max(0, parseInt($('#attachCount').text() || '0') - 1));
                        showToast('Attachment deleted', 'success');
                    } else {
                        showToast(response.message || 'Failed to delete attachment', 'error');
                    }
                },
                error: function(xhr) {
                    showToast(xhr.responseJSON?.message || 'Error deleting attachment', 'error');
                }
            });
        });

        function showToast(message, type = 'success') {
            const toast = $(`<div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0" role="alert">
                <div class="d-flex">
                    <div class="toast-body">${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>`);

            $('.toast-container').remove();
            $('body').append('<div class="toast-container position-fixed top-0 end-0 p-3"></div>');
            $('.toast-container').append(toast);

            const bsToast = new bootstrap.Toast(toast[0]);
            bsToast.show();

            setTimeout(() => bsToast.hide(), 3000);
        }
    </script>
@endsection
