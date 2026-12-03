@extends('client.layout.master')

{{-- Asset detail (redesigned 2026-12-03): hero with photo + current holder, grouped action bar
     offering every lifecycle action the list page offers (same status / permission rules),
     KPI tiles, pill tabs with counts, timeline history and an inline attachment uploader. --}}

@php
    $rbac = app(\App\Services\RbacService::class);
    $canManage = $rbac->can(auth()->user(), 'assets', 'manage');
    $canEdit = $rbac->can(auth()->user(), 'assets', 'edit');

    $current = $asset->currentAssignment;
    $holder = $asset->currentAssigneeUser ?? ($current?->user);
    $openRepair = $asset->repairs->first(fn ($r) => ! in_array($r->status, ['completed', 'cancelled'], true));
    $openDamage = $asset->damageReports->first(fn ($d) => ! $d->resolution);

    $initials = fn ($name) => strtoupper(collect(explode(' ', trim((string) $name)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('')) ?: 'NA';
    $money = fn ($v) => $v === null || $v === '' ? '—' : number_format((float) $v, 2);

    // warranty tile
    $wEnd = $asset->warranty_end_date;
    if (! $wEnd) {
        $wValue = '—'; $wPill = 'No warranty'; $wColor = null;
    } elseif ($wEnd->isPast()) {
        $wValue = 'Expired'; $wPill = $wEnd->format('d M Y'); $wColor = 'danger';
    } else {
        $days = (int) now()->startOfDay()->diffInDays($wEnd);
        $wValue = $days . ' day' . ($days === 1 ? '' : 's'); $wPill = 'till ' . $wEnd->format('d M Y'); $wColor = $days <= 30 ? 'warning' : null;
    }

    $tabs = [
        ['overview', 'Overview', 'info', null],
        ['assignment', 'Assignments', 'users', $asset->assignments->count()],
        ['history', 'History', 'clock', $asset->histories->count()],
        ['repairs', 'Repairs', 'tool', $asset->repairs->count()],
        ['damage', 'Damage / Loss', 'alert-triangle', $asset->damageReports->count()],
        ['attachments', 'Attachments', 'paperclip', $asset->attachments->count()],
    ];
    $ctxLabels = ['general' => 'General', 'purchase_invoice' => 'Purchase Invoice', 'warranty_card' => 'Warranty Card', 'handover_form' => 'Handover Form', 'damage_photo' => 'Damage Photo', 'repair_invoice' => 'Repair Invoice'];
@endphp

@section('style')
    <style>
        .ad-wrap { padding: 20px !important; }
        .ad-wrap .min-w-0 { min-width: 0; }

        /* ---- hero ---- */
        .ad-hero { background: #fff; border: 1px solid #e5eaf2; border-radius: 12px; padding: 16px 18px; margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; }
        .ad-hero-main { display: flex; gap: 14px; align-items: center; min-width: 0; flex: 1 1 380px; }
        .ad-photo { width: 76px; height: 76px; border-radius: 12px; flex: none; background: #EFF6FF; border: 1px solid #dbe6fb; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .ad-photo img { width: 100%; height: 100%; object-fit: cover; }
        .ad-photo i { font-size: 30px; color: var(--icon-color, #0D6EFD); }
        .ad-title { font-size: 17px; font-weight: 700; color: #0f172a; margin: 0 0 6px; line-height: 1.25; word-break: break-word; }
        .ad-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; font-weight: 600; color: #0D6EFD; background: #EFF6FF; border: 1px solid #dbe6fb; border-radius: 6px; padding: 2px 8px; }
        .ad-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .ad-chip { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; color: #475569; background: #f4f6fb; border: 1px solid #e5eaf2; border-radius: 20px; padding: 3px 10px; }
        .ad-chip i { font-size: 11px; color: var(--icon-color, #0D6EFD); }

        .ad-holder { flex: 0 1 300px; min-width: 240px; border: 1px solid #e5eaf2; border-radius: 10px; padding: 10px 12px; background: #fafbfe; display: flex; gap: 10px; align-items: center; }
        .ad-avatar { width: 38px; height: 38px; border-radius: 50%; flex: none; background: #EFF6FF; color: #0D6EFD; font-size: 12px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
        .ad-avatar.muted { background: #f1f5f9; color: #94a3b8; }
        .ad-holder-label { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #94a3b8; font-weight: 600; }
        .ad-holder-name { font-size: 12.5px; font-weight: 600; color: #0f172a; }
        .ad-holder-sub { font-size: 10.5px; color: #64748b; }

        /* ---- action bar ---- */
        .ad-actions { background: #fff; border: 1px solid #e5eaf2; border-radius: 12px; padding: 10px 12px; margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .ad-actions-label { font-size: 10.5px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: .05em; margin-right: 4px; }
        .ad-actions .ad-sep { width: 1px; align-self: stretch; background: #e5eaf2; margin: 0 2px; }
        .ad-btn { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; padding: 6px 12px; border-radius: 8px; border: 1px solid #dfe5f0; background: #fff; color: #334155; line-height: 1.2; transition: background .15s, border-color .15s, color .15s; }
        .ad-btn i { font-size: 13px; color: var(--icon-color, #0D6EFD); }
        .ad-btn:hover { background: #EFF6FF; border-color: #bcd3fb; color: #0D6EFD; }
        .ad-btn.primary { background: #0D6EFD; border-color: #0D6EFD; color: #fff; }
        .ad-btn.primary i { color: #fff; }
        .ad-btn.primary:hover { background: #0B5ED7; border-color: #0B5ED7; color: #fff; }
        .ad-btn.danger { color: #dc2626; border-color: #f5c2c2; }
        .ad-btn.danger i { color: #dc2626; }
        .ad-btn.danger:hover { background: #fef2f2; border-color: #f1a5a5; color: #b91c1c; }
        .ad-actions-empty { font-size: 11.5px; color: #94a3b8; }

        /* ---- notices ---- */
        .ad-notice { display: flex; gap: 8px; align-items: flex-start; font-size: 11.5px; border-radius: 10px; padding: 9px 12px; margin-bottom: 12px; }
        .ad-notice i { font-size: 14px; margin-top: 1px; }
        .ad-notice.warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
        .ad-notice.info { background: #EFF6FF; border: 1px solid #dbe6fb; color: #1e3a8a; }
        .ad-notice.danger { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }

        /* ---- KPI tiles ---- */
        .ad-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 12px; }

        /* ---- pill tabs (same look as the report sub-tabs) ---- */
        #assetTabs { display: flex; flex-wrap: wrap; gap: 6px; border: none; background: transparent; margin-bottom: 10px; }
        #assetTabs .nav-item { flex: 0 0 auto; }
        #assetTabs .nav-link { display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; font-size: 11.5px; font-weight: 600; color: #475569; background: #f4f6fb; border: 1px solid #dfe5f0 !important; border-radius: 20px; }
        #assetTabs .nav-link i { font-size: 12px; }
        #assetTabs .nav-link:hover { background: #EFF6FF; color: #0D6EFD; }
        #assetTabs .nav-link.active { background: #0D6EFD; color: #fff; border-color: #0D6EFD !important; }
        .ad-count { font-size: 10px; font-weight: 700; min-width: 18px; padding: 1px 6px; border-radius: 10px; background: #e2e8f0; color: #475569; text-align: center; }
        #assetTabs .nav-link.active .ad-count { background: rgba(255, 255, 255, .25); color: #fff; }
        .ad-panel { background: #fff; border: 1px solid #e5eaf2; border-radius: 12px; padding: 16px; }

        /* ---- overview sections ---- */
        .ad-section { border: 1px solid #edf1f7; border-radius: 10px; padding: 12px 14px; height: 100%; }
        .ad-section-title { display: flex; align-items: center; gap: 7px; font-size: 12px; font-weight: 700; color: #0f172a; margin-bottom: 8px; }
        .ad-section-title i { font-size: 14px; color: var(--icon-color, #0D6EFD); }
        .ad-row { display: flex; gap: 12px; padding: 6px 0; border-bottom: 1px dashed #edf1f7; font-size: 11.5px; }
        .ad-row:last-child { border-bottom: none; }
        .ad-row .k { flex: 0 0 140px; color: #64748b; }
        .ad-row .v { flex: 1; color: #0f172a; font-weight: 500; word-break: break-word; }
        .ad-row .v.muted { color: #94a3b8; font-weight: 400; }

        /* ---- record cards (assignments / repairs / damage) ---- */
        .ad-rec { border: 1px solid #edf1f7; border-radius: 10px; padding: 11px 13px; margin-bottom: 8px; display: flex; gap: 12px; align-items: flex-start; }
        .ad-rec.current { border-color: #bcd3fb; background: #f8fbff; }
        .ad-rec-body { flex: 1; min-width: 0; }
        .ad-rec-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: #0f172a; }
        .ad-rec-meta { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 10.5px; color: #64748b; margin-top: 4px; }
        .ad-rec-meta i { font-size: 11px; margin-right: 3px; }
        .ad-rec-text { font-size: 11.5px; color: #334155; margin-top: 6px; }
        .ad-rec-note { font-size: 11px; color: #64748b; margin-top: 4px; font-style: italic; }
        .ad-tag { font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: #EFF6FF; color: #0D6EFD; }
        .ad-tag.red { background: #fef2f2; color: #dc2626; }
        .ad-tag.grey { background: #f1f5f9; color: #64748b; }

        /* ---- history timeline ---- */
        .ad-tl { position: relative; margin-left: 8px; padding-left: 20px; border-left: 2px solid #e5eaf2; }
        .ad-tl-item { position: relative; padding-bottom: 14px; }
        .ad-tl-item:last-child { padding-bottom: 0; }
        .ad-tl-dot { position: absolute; left: -27px; top: 2px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 2px #cbd5e1; background: #94a3b8; }
        .ad-tl-dot.success { background: #16a34a; box-shadow: 0 0 0 2px #bbf7d0; }
        .ad-tl-dot.info { background: #0D6EFD; box-shadow: 0 0 0 2px #bfdbfe; }
        .ad-tl-dot.danger { background: #dc2626; box-shadow: 0 0 0 2px #fecaca; }
        .ad-tl-title { font-size: 12px; font-weight: 600; color: #0f172a; }
        .ad-tl-meta { font-size: 10.5px; color: #64748b; margin-top: 2px; }
        .ad-tl-text { font-size: 11.5px; color: #334155; margin-top: 4px; }

        /* ---- attachments ---- */
        .ad-upload { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; border: 1px dashed #bcd3fb; background: #f8fbff; border-radius: 10px; padding: 12px; margin-bottom: 12px; }
        .ad-upload label { font-size: 10.5px; font-weight: 600; color: #475569; display: block; margin-bottom: 3px; }
        .ad-upload .form-control { font-size: 11.5px; height: 34px; }
        .ad-files { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; }
        .ad-file { display: flex; gap: 10px; align-items: center; border: 1px solid #edf1f7; border-radius: 10px; padding: 10px 12px; }
        .ad-file-icon { width: 36px; height: 36px; border-radius: 8px; background: #EFF6FF; display: flex; align-items: center; justify-content: center; flex: none; }
        .ad-file-icon i { font-size: 16px; color: var(--icon-color, #0D6EFD); }
        .ad-file-name { font-size: 11.5px; font-weight: 600; color: #0f172a; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ad-file-meta { font-size: 10px; color: #64748b; }
        .ad-icon-btn { width: 30px; height: 30px; border-radius: 8px; border: 1px solid #e5eaf2; background: #fff; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .ad-icon-btn i { font-size: 13px; color: #475569; }
        .ad-icon-btn:hover { background: #EFF6FF; border-color: #bcd3fb; }
        .ad-icon-btn.danger i { color: #dc2626; }
        .ad-icon-btn.danger:hover { background: #fef2f2; border-color: #fecaca; }

        @media (max-width: 575px) {
            .ad-row .k { flex-basis: 110px; }
            .ad-holder { flex-basis: 100%; }
            .ad-actions .ad-sep { display: none; }
        }
    </style>
@endsection

@section('content-area')
    <x-ui.page-header title="Asset Detail" :parent="['label' => 'Assets', 'route' => 'assets.index']" />

    <div class="main-content ad-wrap">

        {{-- ==================== HERO ==================== --}}
        <div class="ad-hero">
            <div class="ad-hero-main">
                <div class="ad-photo">
                    @if ($asset->image)
                        <img src="{{ file_url($asset->image, 'asset_attachment') }}" alt="{{ $asset->name }}">
                    @else
                        <i class="feather-box"></i>
                    @endif
                </div>
                <div class="min-w-0">
                    <h1 class="ad-title">{{ $asset->name }}</h1>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="ad-code">{{ $asset->asset_code }}</span>
                        <x-ui.status-badge :status="$asset->status" />
                        @if ($asset->condition)
                            <span class="ad-tag grey">{{ ucfirst($asset->condition) }} condition</span>
                        @endif
                    </div>
                    <div class="ad-chips">
                        <span class="ad-chip"><i class="feather-layers"></i>{{ $asset->category->name ?? 'Uncategorized' }}</span>
                        @if ($asset->type)
                            <span class="ad-chip"><i class="feather-tag"></i>{{ $asset->type->name }}</span>
                        @endif
                        <span class="ad-chip"><i class="feather-map-pin"></i>{{ $asset->branch->name ?? 'No branch' }}</span>
                        @if ($asset->serial_number)
                            <span class="ad-chip"><i class="feather-hash"></i>{{ $asset->serial_number }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="ad-holder">
                @if ($holder)
                    <div class="ad-avatar">{{ $initials($holder->name) }}</div>
                    <div class="min-w-0">
                        <div class="ad-holder-label">{{ $asset->status === 'pending_acceptance' ? 'Assigned to (not accepted yet)' : 'Current holder' }}</div>
                        <div class="ad-holder-name text-truncate">{{ $holder->name }}</div>
                        <div class="ad-holder-sub">
                            {{ $holder->employee_id }}
                            @if ($current?->accepted_at)
                                &middot; since {{ $current->accepted_at->format('d M Y') }}
                            @elseif ($current?->assigned_at)
                                &middot; assigned {{ $current->assigned_at->format('d M Y') }}
                            @endif
                        </div>
                    </div>
                @else
                    <div class="ad-avatar muted"><i class="feather-user"></i></div>
                    <div>
                        <div class="ad-holder-label">Current holder</div>
                        <div class="ad-holder-name">Not assigned</div>
                        <div class="ad-holder-sub">{{ $asset->status === 'available' ? 'Ready to assign' : ucfirst(str_replace('_', ' ', $asset->status)) }}</div>
                    </div>
                @endif
            </div>
        </div>

        {{-- ==================== ACTIONS (same rules as the list page row actions) ==================== --}}
        @php
            $primary = [];
            $more = [];
            if ($canManage && $asset->status === 'available') $primary[] = ['user-plus', 'Assign', "showModal('assignModal')", 'primary'];
            if ($canManage && $asset->status === 'pending_acceptance' && $current) $primary[] = ['check-circle', 'Force Accept', 'forceAccept()', 'primary'];
            if ($canManage && $asset->status === 'assigned') $primary[] = ['shuffle', 'Transfer', "showModal('transferModal')", ''];
            if (in_array($asset->status, ['assigned', 'pending_acceptance'], true) && $current) $primary[] = ['corner-down-left', 'Return', "showModal('returnModal')", ''];
            if ($canManage && $asset->status === 'in_repair' && $openRepair) $primary[] = ['check-square', 'Complete Repair', "openCompleteRepair('" . encrypt($openRepair->id) . "')", 'primary'];
            if ($canManage && in_array($asset->status, ['damaged', 'lost'], true) && $openDamage) $primary[] = ['check', 'Resolve Damage / Loss', "openResolveDamage('" . encrypt($openDamage->id) . "')", 'primary'];

            if ($canManage && in_array($asset->status, ['available', 'assigned'], true)) $more[] = ['tool', 'Send for Repair', "showModal('repairModal')", ''];
            if ($canEdit && in_array($asset->status, ['available', 'assigned', 'in_repair'], true)) $more[] = ['alert-triangle', 'Report Damage / Lost', "showModal('damageModal')", ''];
            if ($canEdit) $more[] = ['upload', 'Upload File', 'goToUpload()', ''];
            if ($canManage && in_array($asset->status, ['available', 'damaged', 'lost'], true)) $more[] = ['archive', 'Retire', "showModal('retireModal')", 'danger'];
            if ($canManage && in_array($asset->status, ['available', 'retired', 'damaged', 'lost'], true)) $more[] = ['trash-2', 'Dispose', "showModal('disposeModal')", 'danger'];
        @endphp
        <div class="ad-actions">
            <span class="ad-actions-label">Actions</span>
            @forelse (array_merge($primary, $more) as $i => [$icon, $label, $js, $style])
                @if ($i === count($primary) && $primary && $more)
                    <span class="ad-sep"></span>
                @endif
                <button type="button" class="ad-btn {{ $style }}" onclick="{{ $js }}"><i class="feather-{{ $icon }}"></i>{{ $label }}</button>
            @empty
                <span class="ad-actions-empty">No actions available for a {{ str_replace('_', ' ', $asset->status) }} asset.</span>
            @endforelse
        </div>

        {{-- ==================== STATUS NOTICES ==================== --}}
        @if ($asset->status === 'pending_acceptance' && $holder)
            <div class="ad-notice warn"><i class="feather-alert-circle"></i><span>Waiting for <strong>{{ $holder->name }}</strong> to accept this asset. It is not counted as handed over until they accept.</span></div>
        @elseif ($asset->status === 'in_repair' && $openRepair)
            <div class="ad-notice info"><i class="feather-tool"></i><span>In repair{{ $openRepair->vendor ? ' with ' . $openRepair->vendor->name : '' }}@if ($openRepair->expected_return_date) &middot; expected back {{ \Carbon\Carbon::parse($openRepair->expected_return_date)->format('d M Y') }}@endif.</span></div>
        @elseif (in_array($asset->status, ['damaged', 'lost'], true))
            <div class="ad-notice danger"><i class="feather-alert-triangle"></i><span>This asset is marked <strong>{{ $asset->status }}</strong>{{ $openDamage ? ' and the report is not resolved yet' : '' }}.</span></div>
        @elseif ($asset->status === 'retired')
            <div class="ad-notice info"><i class="feather-archive"></i><span>Retired{{ $asset->retired_at ? ' on ' . $asset->retired_at->format('d M Y') : '' }}. It can no longer be assigned.</span></div>
        @elseif ($asset->status === 'disposed' && $asset->disposal)
            <div class="ad-notice info"><i class="feather-trash-2"></i><span>Disposed{{ $asset->disposal->disposed_at ? ' on ' . \Carbon\Carbon::parse($asset->disposal->disposed_at)->format('d M Y') : '' }}{{ $asset->disposal->method ? ' (' . str_replace('_', ' ', $asset->disposal->method) . ')' : '' }}.</span></div>
        @endif

        {{-- ==================== KPI TILES ==================== --}}
        <div class="ad-kpis">
            <x-ui.stat-card icon="credit-card" label="Purchase Cost" :value="$money($asset->purchase_cost)" :pill="$asset->purchase_date?->format('d M Y')" />
            <x-ui.stat-card icon="shield" label="Warranty Left" :value="$wValue" :pill="$wPill" :color="$wColor" />
            <x-ui.stat-card icon="users" label="Times Assigned" :value="$asset->assignments->count()" :pill="$holder ? 'With ' . \Illuminate\Support\Str::limit($holder->name, 14) : 'Unassigned'" />
            <x-ui.stat-card icon="tool" label="Repairs" :value="$asset->repairs->count()" :pill="$openRepair ? '1 open' : 'None open'" />
        </div>

        {{-- ==================== TABS ==================== --}}
        <ul class="nav nav-tabs" id="assetTabs" role="tablist">
            @foreach ($tabs as $i => [$key, $label, $icon, $count])
                <li class="nav-item">
                    <button class="nav-link {{ $i === 0 ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#{{ $key }}Tab" type="button" role="tab">
                        <i class="feather-{{ $icon }}"></i>{{ $label }}
                        @if ($count !== null)<span class="ad-count">{{ $count }}</span>@endif
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="tab-content ad-panel">
            {{-- ==================== OVERVIEW ==================== --}}
            <div class="tab-pane fade show active" id="overviewTab" role="tabpanel">
                @php
                    $row = function ($k, $v) {
                        $empty = $v === null || $v === '' || $v === '—';
                        return '<div class="ad-row"><span class="k">' . e($k) . '</span><span class="v' . ($empty ? ' muted' : '') . '">' . ($empty ? '—' : e($v)) . '</span></div>';
                    };
                @endphp
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="ad-section">
                            <div class="ad-section-title"><i class="feather-box"></i>Identity</div>
                            {!! $row('Asset ID', $asset->asset_code) !!}
                            {!! $row('Serial Number', $asset->serial_number) !!}
                            {!! $row('Brand', $asset->brand) !!}
                            {!! $row('Model', $asset->model_number) !!}
                            {!! $row('Condition', $asset->condition ? ucfirst($asset->condition) : null) !!}
                            {!! $row('Barcode Value', $asset->barcode_value) !!}
                            {!! $row('Description', $asset->description) !!}
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="ad-section">
                            <div class="ad-section-title"><i class="feather-shopping-bag"></i>Purchase &amp; Warranty</div>
                            {!! $row('Vendor', $asset->vendor->name ?? null) !!}
                            {!! $row('Purchase Date', $asset->purchase_date?->format('d M Y')) !!}
                            {!! $row('Purchase Cost', $asset->purchase_cost !== null ? $money($asset->purchase_cost) : null) !!}
                            {!! $row('PO Number', $asset->purchase_order_number) !!}
                            {!! $row('Invoice Number', $asset->invoice_number) !!}
                            {!! $row('Warranty', ($asset->warranty_start_date || $asset->warranty_end_date) ? ($asset->warranty_start_date?->format('d M Y') ?? '—') . ' → ' . ($asset->warranty_end_date?->format('d M Y') ?? '—') : null) !!}
                            {!! $row('Warranty Provider', $asset->warranty_provider) !!}
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="ad-section">
                            <div class="ad-section-title"><i class="feather-map-pin"></i>Location</div>
                            {!! $row('Branch', $asset->branch->name ?? null) !!}
                            {!! $row('Location Notes', $asset->location_notes) !!}
                            {!! $row('Current Holder', $holder ? $holder->name . ' (' . $holder->employee_id . ')' : null) !!}
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="ad-section">
                            <div class="ad-section-title"><i class="feather-file-text"></i>Record</div>
                            {!! $row('Registered By', $asset->createdBy->name ?? null) !!}
                            {!! $row('Registered On', $asset->created_at?->format('d M Y')) !!}
                            {!! $row('Last Updated', $asset->updated_at?->format('d M Y, h:i A')) !!}
                            {!! $row('Notes', $asset->notes) !!}
                        </div>
                    </div>
                </div>
            </div>

            {{-- ==================== ASSIGNMENTS ==================== --}}
            <div class="tab-pane fade" id="assignmentTab" role="tabpanel">
                @forelse ($asset->assignments->sortByDesc('assigned_at') as $a)
                    <div class="ad-rec {{ $current && $current->id === $a->id ? 'current' : '' }}">
                        <div class="ad-avatar">{{ $initials($a->user->name ?? '') }}</div>
                        <div class="ad-rec-body">
                            <div class="ad-rec-head">
                                {{ $a->user->name ?? '—' }}
                                @if ($a->user?->employee_id)<span class="ad-holder-sub fw-normal">{{ $a->user->employee_id }}</span>@endif
                                <x-ui.status-badge :status="$a->status" />
                                @if ($current && $current->id === $a->id)<span class="ad-tag">Current</span>@endif
                            </div>
                            <div class="ad-rec-meta">
                                <span><i class="feather-calendar"></i>Assigned {{ $a->assigned_at?->format('d M Y, h:i A') ?? '—' }}</span>
                                <span><i class="feather-user"></i>by {{ $a->assignedBy->name ?? '—' }}</span>
                                @if ($a->accepted_at)<span><i class="feather-check"></i>Accepted {{ $a->accepted_at->format('d M Y') }}</span>@endif
                                @if ($a->expected_return_date)<span><i class="feather-clock"></i>Due back {{ $a->expected_return_date->format('d M Y') }}</span>@endif
                                @if ($a->returned_at)<span><i class="feather-corner-down-left"></i>Returned {{ $a->returned_at->format('d M Y') }}@if ($a->return_condition) ({{ $a->return_condition }})@endif</span>@endif
                            </div>
                            @if ($a->acknowledgement_note)<div class="ad-rec-note">Acceptance note: {{ $a->acknowledgement_note }}</div>@endif
                            @if ($a->remarks)<div class="ad-rec-note">{{ $a->remarks }}</div>@endif
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state icon="user" title="Not assigned to anyone yet" />
                @endforelse
            </div>

            {{-- ==================== HISTORY ==================== --}}
            <div class="tab-pane fade" id="historyTab" role="tabpanel">
                @if ($asset->histories->isEmpty())
                    <x-ui.empty-state icon="clock" title="No history yet" />
                @else
                    <div class="ad-tl">
                        @foreach ($asset->histories as $h)
                            <div class="ad-tl-item">
                                <span class="ad-tl-dot {{ $h->action_color }}"></span>
                                <div class="ad-tl-title">{{ ucwords(strtolower(str_replace('_', ' ', $h->action))) }}</div>
                                <div class="ad-tl-meta">{{ $h->created_at?->format('d M Y, h:i A') }} &middot; {{ $h->actor->name ?? 'System' }}</div>
                                @if ($h->remarks)<div class="ad-tl-text">{{ $h->remarks }}</div>@endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- ==================== REPAIRS ==================== --}}
            <div class="tab-pane fade" id="repairsTab" role="tabpanel">
                @forelse ($asset->repairs->sortByDesc('reported_at') as $r)
                    @php $isOpen = ! in_array($r->status, ['completed', 'cancelled'], true); @endphp
                    <div class="ad-rec {{ $isOpen ? 'current' : '' }}">
                        <div class="ad-file-icon"><i class="feather-tool"></i></div>
                        <div class="ad-rec-body">
                            <div class="ad-rec-head">
                                Repair{{ $r->vendor ? ' — ' . $r->vendor->name : '' }}
                                <span class="ad-tag {{ $isOpen ? '' : 'grey' }}">{{ ucfirst(str_replace('_', ' ', $r->status)) }}</span>
                            </div>
                            <div class="ad-rec-meta">
                                <span><i class="feather-calendar"></i>Reported {{ $r->reported_at?->format('d M Y') ?? '—' }}</span>
                                @if ($r->expected_return_date)<span><i class="feather-clock"></i>Expected back {{ \Carbon\Carbon::parse($r->expected_return_date)->format('d M Y') }}</span>@endif
                                @if ($r->completed_at)<span><i class="feather-check"></i>Completed {{ \Carbon\Carbon::parse($r->completed_at)->format('d M Y') }}</span>@endif
                                @if ($r->repair_cost !== null)<span><i class="feather-credit-card"></i>Cost {{ $money($r->repair_cost) }}</span>@endif
                            </div>
                            <div class="ad-rec-text">{{ $r->issue_description ?? '—' }}</div>
                            @if ($r->resolution_notes)<div class="ad-rec-note">{{ $r->resolution_notes }}</div>@endif
                        </div>
                        @if ($isOpen && $canManage)
                            <button type="button" class="ad-btn primary" onclick="openCompleteRepair('{{ encrypt($r->id) }}')"><i class="feather-check"></i>Mark Complete</button>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="tool" title="No repair records" />
                @endforelse
            </div>

            {{-- ==================== DAMAGE / LOSS ==================== --}}
            <div class="tab-pane fade" id="damageTab" role="tabpanel">
                @forelse ($asset->damageReports->sortByDesc('reported_at') as $d)
                    <div class="ad-rec {{ $d->resolution ? '' : 'current' }}">
                        <div class="ad-file-icon"><i class="feather-alert-triangle"></i></div>
                        <div class="ad-rec-body">
                            <div class="ad-rec-head">
                                {{ ucfirst($d->type) }}
                                <span class="ad-tag {{ $d->resolution ? 'grey' : 'red' }}">{{ $d->resolution ? 'Resolved: ' . str_replace('_', ' ', $d->resolution) : 'Open' }}</span>
                                @if ($d->is_chargeable)<span class="ad-tag red">Chargeable</span>@endif
                            </div>
                            <div class="ad-rec-meta">
                                <span><i class="feather-calendar"></i>Reported {{ $d->reported_at ? \Carbon\Carbon::parse($d->reported_at)->format('d M Y') : '—' }}</span>
                                @if ($d->estimated_loss_value !== null)<span><i class="feather-trending-down"></i>Est. loss {{ $money($d->estimated_loss_value) }}</span>@endif
                                @if ($d->charged_amount !== null)<span><i class="feather-credit-card"></i>Charged {{ $money($d->charged_amount) }}</span>@endif
                                @if ($d->resolved_at)<span><i class="feather-check"></i>Resolved {{ \Carbon\Carbon::parse($d->resolved_at)->format('d M Y') }}</span>@endif
                            </div>
                            <div class="ad-rec-text">{{ $d->description ?? '—' }}</div>
                            @if ($d->remarks)<div class="ad-rec-note">{{ $d->remarks }}</div>@endif
                        </div>
                        @if (! $d->resolution && $canManage)
                            <button type="button" class="ad-btn primary" onclick="openResolveDamage('{{ encrypt($d->id) }}')"><i class="feather-check"></i>Resolve</button>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="alert-triangle" title="No damage / loss reports" />
                @endforelse
            </div>

            {{-- ==================== ATTACHMENTS ==================== --}}
            <div class="tab-pane fade" id="attachmentsTab" role="tabpanel">
                @if ($canEdit)
                    <form id="uploadForm" class="ad-upload" enctype="multipart/form-data">
                        <div class="flex-grow-1" style="min-width:200px;">
                            <label>File (max 10 MB)</label>
                            <input type="file" class="form-control" name="file" required>
                        </div>
                        <div style="min-width:170px;">
                            <label>Type</label>
                            <select class="form-control" name="context">
                                @foreach ($ctxLabels as $v => $l)
                                    <option value="{{ $v }}">{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="ad-btn primary" style="height:34px;"><i class="feather-upload"></i>Upload</button>
                    </form>
                @endif

                @if ($asset->attachments->isEmpty())
                    <x-ui.empty-state icon="paperclip" title="No attachments yet" />
                @else
                    <div class="ad-files">
                        @foreach ($asset->attachments->sortByDesc('created_at') as $att)
                            @php
                                $mime = (string) $att->mime_type;
                                $ficon = str_starts_with($mime, 'image/') ? 'image' : (str_contains($mime, 'pdf') ? 'file-text' : 'file');
                                $size = $att->file_size ? ($att->file_size >= 1048576 ? round($att->file_size / 1048576, 1) . ' MB' : max(1, round($att->file_size / 1024)) . ' KB') : null;
                                $url = file_url($att->file_path, 'asset_attachment');
                            @endphp
                            <div class="ad-file">
                                <div class="ad-file-icon"><i class="feather-{{ $ficon }}"></i></div>
                                <div class="min-w-0 flex-grow-1">
                                    <a href="{{ $url }}" target="_blank" class="ad-file-name" title="{{ $att->original_filename ?? $att->file_path }}">{{ $att->original_filename ?? basename($att->file_path) }}</a>
                                    <div class="ad-file-meta">{{ $ctxLabels[$att->context ?? 'general'] ?? ucfirst(str_replace('_', ' ', (string) $att->context)) }}@if ($size) &middot; {{ $size }}@endif &middot; {{ $att->uploadedBy->name ?? '—' }} &middot; {{ $att->created_at?->format('d M Y') }}</div>
                                </div>
                                <a href="{{ $url }}" target="_blank" class="ad-icon-btn" title="Open"><i class="feather-external-link"></i></a>
                                @if ($canEdit)
                                    <button type="button" class="ad-icon-btn danger" title="Delete" onclick="deleteAttachment('{{ encrypt($att->id) }}')"><i class="feather-trash-2"></i></button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    @include('client.asset.partials.action-modals', ['asset' => $asset, 'users' => $users, 'branches' => $branches, 'vendors' => $vendors])

    {{-- ==================== RETIRE (detail page; asks for a reason and has a real Cancel) ==================== --}}
    <div class="modal fade-scale" id="retireModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm compact-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="mb-0"><span class="fs-14 fw-bold">Retire Asset</span></h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal"><i class="feather-x text-danger"></i></a>
                </div>
                <div class="modal-body p-0">
                    <div class="card m-0"><div class="card-body">
                        <form id="retireForm">
                            <p class="mb-3" style="font-size:11.5px;color:#64748b;">
                                <strong>{{ $asset->name }}</strong> ({{ $asset->asset_code }}) will be marked retired and can no longer be assigned.
                            </p>
                            <div class="mb-3">
                                <label class="fw-semibold">Reason</label>
                                <textarea class="form-control" name="reason" rows="2" maxlength="1000" placeholder="Optional"></textarea>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-danger">Retire</button>
                                <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <script>
        const csrfToken = $('meta[name="csrf-token"]').attr('content');
        const assetBase = "{{ url('company-assets') }}";
        const assetId = '{{ encrypt($asset->id) }}';
        const currentAssignmentId = '{{ $current ? encrypt($current->id) : '' }}';

        // ==================== EMPLOYEE PICKER (Select2 inside a Bootstrap modal
        // needs its own dropdownParent + explicit width — same fix as
        // shift/roster.blade.php's #user_ids — otherwise the popup is clipped
        // behind the modal and the box collapses to 0 width while hidden) ====
        function initEmployeeSelect2(selector, modalSelector, placeholder) {
            if (!$.fn.select2) return;
            const $el = $(selector);
            if (!$el.length) return;
            if ($el.hasClass('select2-hidden-accessible')) { $el.select2('destroy'); }
            $el.select2({
                placeholder: placeholder,
                width: '100%',
                dropdownParent: $(modalSelector),
                dropdownCssClass: 'emp-opt-dropdown',
                // Avatar + name (ID) + email; the option text (name, ID, email) is what search matches.
                templateResult: function(item) {
                    if (!item.id) return item.text;
                    const data = $(item.element).data();
                    const name = String(data.name || '');
                    const $row = $(
                        '<span class="emp-opt"><span class="emp-opt-avatar"></span>' +
                        '<span class="emp-opt-text"><span class="emp-opt-name"></span><span class="emp-opt-email"></span></span></span>'
                    );
                    $row.find('.emp-opt-avatar').text(name.split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA');
                    $row.find('.emp-opt-name').text(name + (data.empid ? ' (' + data.empid + ')' : ''));
                    $row.find('.emp-opt-email').text(data.email || '');
                    return $row;
                },
                templateSelection: function(item) {
                    if (!item.id) return item.text;
                    const data = $(item.element).data();
                    return data.name + (data.empid ? ' (' + data.empid + ')' : '');
                },
            });
            $el.next('.select2-container').addClass('emp-opt-select');
        }
        initEmployeeSelect2('#assignModal select[name="user_id"]', '#assignModal', 'Select employee');
        initEmployeeSelect2('#transferModal select[name="to_user_id"]', '#transferModal', 'Select employee');

        function showModal(id) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
        }

        // Keeps the open tab across the reload after an action.
        function rememberTab() {
            const active = document.querySelector('#assetTabs .nav-link.active');
            if (active) sessionStorage.setItem('assetDetailTab', active.getAttribute('data-bs-target'));
        }
        (function restoreTab() {
            const target = sessionStorage.getItem('assetDetailTab');
            sessionStorage.removeItem('assetDetailTab');
            const btn = target && document.querySelector('#assetTabs .nav-link[data-bs-target="' + target + '"]');
            if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
        })();

        function goToUpload() {
            const btn = document.querySelector('#assetTabs .nav-link[data-bs-target="#attachmentsTab"]');
            if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
            setTimeout(() => $('#uploadForm input[name="file"]').trigger('focus'), 200);
        }

        function postAction(url, data, successMsg, $btn) {
            if ($btn) $btn.prop('disabled', true);
            $.ajax({
                url: url,
                type: 'POST',
                data: data,
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                success: function(res) {
                    $('.modal.show').each(function() { bootstrap.Modal.getInstance(this)?.hide(); });
                    toastr.success(res.message || successMsg);
                    rememberTab();
                    setTimeout(() => location.reload(), 900);
                },
                error: function(xhr) {
                    if ($btn) $btn.prop('disabled', false);
                    toastr.error(xhr.responseJSON?.message || 'Action failed.');
                }
            });
        }
        function submitBtn(form) { return $(form).find('button[type="submit"]'); }

        function forceAccept() {
            if (!currentAssignmentId) return;
            if (!confirm('Force-accept this asset on behalf of the assignee?')) return;
            postAction(assetBase + '/assignments/' + currentAssignmentId + '/accept', {}, 'Asset accepted.');
        }

        $('#assignForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/assign', $(this).serialize(), 'Asset assigned.', submitBtn(this));
        });

        $('#transferForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/transfer', $(this).serialize(), 'Asset transferred.', submitBtn(this));
        });

        $('#returnForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/assignments/' + currentAssignmentId + '/return', $(this).serialize(), 'Asset returned.', submitBtn(this));
        });

        $('#repairForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/send-for-repair', $(this).serialize(), 'Sent for repair.', submitBtn(this));
        });

        function openCompleteRepair(repairId) {
            $('#completeRepairForm').data('repair-id', repairId);
            showModal('completeRepairModal');
        }
        $('#completeRepairForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/repairs/' + $(this).data('repair-id') + '/complete', $(this).serialize(), 'Repair completed.', submitBtn(this));
        });

        $('#damageForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/report-damage', $(this).serialize(), 'Report recorded.', submitBtn(this));
        });

        function openResolveDamage(reportId) {
            $('#resolveDamageForm').data('report-id', reportId);
            showModal('resolveDamageModal');
        }
        $('#resolveDamageForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/damage-reports/' + $(this).data('report-id') + '/resolve', $(this).serialize(), 'Report resolved.', submitBtn(this));
        });

        $('#retireForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/retire', { reason: $.trim($(this).find('[name="reason"]').val()) }, 'Asset retired.', submitBtn(this));
        });

        $('#disposeForm').on('submit', function(e) {
            e.preventDefault();
            postAction(assetBase + '/' + assetId + '/dispose', $(this).serialize(), 'Asset disposed.', submitBtn(this));
        });

        $('#uploadForm').on('submit', function(e) {
            e.preventDefault();
            const $btn = submitBtn(this).prop('disabled', true);
            $.ajax({
                url: assetBase + '/' + assetId + '/attachments',
                type: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false,
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                success: function(res) {
                    toastr.success(res.message || 'File uploaded.');
                    rememberTab();
                    setTimeout(() => location.reload(), 900);
                },
                error: function(xhr) {
                    $btn.prop('disabled', false);
                    toastr.error(xhr.responseJSON?.message || 'Upload failed.');
                }
            });
        });

        function deleteAttachment(id) {
            if (!confirm('Delete this attachment?')) return;
            $.ajax({
                url: assetBase + '/attachments/' + id,
                type: 'DELETE',
                data: { _token: csrfToken },
                dataType: 'json',
                success: function(res) {
                    toastr.success(res.message);
                    rememberTab();
                    setTimeout(() => location.reload(), 900);
                },
                error: function() { toastr.error('Failed to delete attachment.'); }
            });
        }
    </script>
@endsection
