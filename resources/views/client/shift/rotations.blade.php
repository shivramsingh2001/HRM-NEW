@extends('client.layout.master')

{{-- Rotation Patterns (redesigned 2026-12-03): two pill tabs (Patterns / Employees on a Rotation),
     compact pattern cards with a shift legend, employees table with the Team Members employee
     cell + today's cycle day + next 7 days, pattern builder in a side drawer, small Assign / End modals. --}}

@section('style')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <style>
        /* "How it works" note — same look as Week-off Swaps / Shift Request Rules */
        .rot-info { display: flex; gap: 10px; align-items: flex-start; background: #fff; border: 1px solid var(--border, #e2e8f0); border-radius: 10px; padding: 9px 12px; margin-bottom: 10px; }
        .rot-info-icon { width: 28px; height: 28px; flex-shrink: 0; border-radius: 50%; background: var(--primary-light, #EFF6FF); color: var(--icon-color, #0D6EFD); display: inline-flex; align-items: center; justify-content: center; font-size: 13px; }
        .rot-info h6 { font-size: 12px; font-weight: 700; margin: 0 0 2px; color: #0f172a; }
        .rot-info p { font-size: 11px; color: #475569; margin: 0; line-height: 1.45; }
        .rot-page .min-w-0 { min-width: 0; }
        /* ---- small stat cards (same look as the Team Members .stats-card) ---- */
        .rot-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin-bottom: 12px; }
        @media (max-width: 1200px) { .rot-kpis { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 768px) { .rot-kpis { grid-template-columns: repeat(2, 1fr); } }
        .rot-kpi { position: relative; overflow: hidden; display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid var(--border, #e2e8f0); border-radius: 10px; padding: 10px 12px; box-shadow: var(--shadow-sm); transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease; }
        .rot-kpi::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; opacity: 0; transition: opacity .25s ease; background: var(--k); }
        .rot-kpi:hover { transform: translateY(-3px); box-shadow: 0 8px 20px -8px rgba(0, 0, 0, .1); border-color: #d1d5db; }
        .rot-kpi:hover::before { opacity: 1; }
        .rot-kpi-icon { width: 34px; height: 34px; border-radius: 9px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: var(--kl); transition: transform .25s ease; }
        .rot-kpi:hover .rot-kpi-icon { transform: scale(1.05); }
        .rot-kpi-icon i { font-size: 15px; color: var(--k); }
        .rot-kpi-value { font-size: 15px; font-weight: 700; color: #0f172a; line-height: 1.2; margin-bottom: 1px; letter-spacing: -.5px; }
        .rot-kpi-label { font-size: 10.5px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* every card uses the theme icon colour (docs/ui-guidelines.md § icon colour) */
        .rot-kpi { --k: var(--icon-color, #0D6EFD); --kl: var(--primary-light, #EFF6FF); }

        /* ---- pill tabs (same look as the report sub-tabs) + toolbar ---- */
        .rot-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-bottom: 10px; }
        #rotTabs { display: flex; flex-wrap: wrap; gap: 6px; border: none; background: transparent; margin: 0; }
        #rotTabs .nav-item { flex: 0 0 auto; }
        #rotTabs .nav-link { display: inline-flex; align-items: center; gap: 6px; padding: 5px 13px; font-size: 11px; font-weight: 600; color: #475569; background: #f4f6fb; border: 1px solid #dfe5f0 !important; border-radius: 20px; }
        #rotTabs .nav-link i { font-size: 12px; }
        #rotTabs .nav-link:hover { background: #EFF6FF; color: #0D6EFD; }
        #rotTabs .nav-link.active { background: #0D6EFD; color: #fff; border-color: #0D6EFD !important; }
        .rot-count { font-size: 9.5px; font-weight: 700; min-width: 18px; padding: 1px 6px; border-radius: 10px; background: #e2e8f0; color: #475569; text-align: center; }
        #rotTabs .nav-link.active .rot-count { background: rgba(255, 255, 255, .25); color: #fff; }
        .rot-tools { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .rot-tools .form-control, .rot-tools .form-select { height: 30px; font-size: 11px; padding: 4px 8px; border-radius: 8px; }
        .rot-search { position: relative; }
        .rot-search i { position: absolute; left: 8px; top: 50%; transform: translateY(-50%); font-size: 12px; color: #94a3b8; }
        .rot-search .form-control { padding-left: 26px; width: 190px; }

        /* ---- pattern cards (compact) ---- */
        .rot-card { border: 1px solid #e5eaf2; border-radius: 10px; padding: 10px 12px; height: 100%; background: #fff; display: flex; flex-direction: column; transition: box-shadow .15s ease, border-color .15s ease; }
        .rot-card:hover { border-color: #bfdbfe; box-shadow: 0 4px 14px rgba(13, 110, 253, .07); }
        .rot-card.is-off { background: #fafbfc; }
        .rot-card.is-off .rot-name { color: #64748b; }
        .rot-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
        .rot-name { font-weight: 700; font-size: 12.5px; color: #0f172a; line-height: 1.3; word-break: break-word; }
        .rot-state { display: inline-flex; align-items: center; gap: 4px; font-size: 9.5px; font-weight: 700; border-radius: 10px; padding: 1px 7px; margin-left: 4px; vertical-align: 1px; }
        .rot-state::before { content: ''; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
        .rot-state.on { background: #dcfce7; color: #15803d; }
        .rot-state.off { background: #f1f5f9; color: #64748b; }
        .rot-meta { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px; }
        .rot-meta span { display: inline-flex; align-items: center; gap: 3px; font-size: 10px; color: #475569; background: #f4f6fb; border: 1px solid #e9eef6; border-radius: 20px; padding: 1px 7px; }
        .rot-meta i { font-size: 10px; color: var(--icon-color, #0D6EFD); }
        .rot-desc { font-size: 10.5px; color: #64748b; margin-top: 5px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .rot-icon-btn { width: 26px; height: 26px; border-radius: 7px; border: 1px solid #e5eaf2; background: #fff; display: inline-flex; align-items: center; justify-content: center; flex: none; color: #475569; }
        .rot-icon-btn i { font-size: 12px; }
        .rot-icon-btn:hover { background: #EFF6FF; border-color: #bcd3fb; color: #0D6EFD; }
        .rot-icon-btn.danger { color: #dc2626; }
        .rot-icon-btn.danger:hover { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }

        .rot-cycle { display: flex; flex-wrap: wrap; gap: 3px; margin: 8px 0 6px; }
        .rot-day { width: 22px; height: 22px; border-radius: 5px; font-size: 8.5px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; color: #fff; flex: none; }
        .rot-day.off { background: #f1f5f9; color: #94a3b8; border: 1px dashed #cbd5e1; }
        .rot-day.today { outline: 2px solid #0f172a; outline-offset: 1px; }
        .rot-legend { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 10px; color: #64748b; }
        .rot-legend span { display: inline-flex; align-items: center; gap: 4px; }
        .rot-legend b { width: 8px; height: 8px; border-radius: 2px; display: inline-block; }
        .rot-card-foot { margin-top: auto; padding-top: 8px; border-top: 1px dashed #e5eaf2; display: flex; gap: 6px; flex-wrap: wrap; }
        .rot-card-body { margin-bottom: 8px; }
        .rot-btn { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 600; padding: 4px 9px; border-radius: 7px; border: 1px solid #dfe5f0; background: #fff; color: #334155; line-height: 1.2; }
        .rot-btn i { font-size: 11px; color: var(--icon-color, #0D6EFD); }
        .rot-btn:hover { background: #EFF6FF; border-color: #bcd3fb; color: #0D6EFD; }
        .rot-btn.primary { background: #0D6EFD; border-color: #0D6EFD; color: #fff; }
        .rot-btn.primary i { color: #fff; }
        .rot-btn.primary:hover { background: #0B5ED7; border-color: #0B5ED7; color: #fff; }

        /* ---- employees table ---- */
        .rot-table td { font-size: 11px; }
        .rot-table .employee-avatar { width: 30px; height: 30px; font-size: 11px; flex: none; }
        .rot-table .employee-name-text { font-size: 11.5px; font-weight: 600; color: #1e293b; }
        .rot-table .employee-name-text small { font-weight: 500; color: #64748b; font-size: 10px; }
        .rot-table .employee-email-text { font-size: 10px; color: #64748b; }
        .rot-table .employee-name-link { color: inherit; text-decoration: none; }
        .rot-table .employee-name-link:hover { color: #0D6EFD; text-decoration: underline; }
        .rot-chip { display: inline-flex; align-items: center; gap: 4px; border-radius: 20px; padding: 2px 8px; background: #EFF6FF; border: 1px solid #dbeafe; color: #1e293b; font-weight: 600; font-size: 10.5px; }
        .rot-chip i { font-size: 10px; color: var(--icon-color, #0D6EFD); }
        .rot-today { font-weight: 600; color: #0f172a; }
        .rot-today small { display: block; font-weight: 500; color: #64748b; font-size: 10px; }
        .rot-week { display: flex; gap: 2px; }
        .rot-week .rot-day { width: 20px; height: 20px; font-size: 8px; }
        .rot-week-wrap small { display: flex; gap: 2px; font-size: 8.5px; color: #94a3b8; margin-top: 2px; }
        .rot-week-wrap small span { width: 20px; text-align: center; }

        /* ---- drawer builder ---- */
        .rot-drawer .form-label { font-size: 11px; font-weight: 600; color: #334155; margin-bottom: 3px; }
        .rot-quickfill { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: #f8fafc; border: 1px solid #eef2f7; border-radius: 8px; padding: 7px 9px; margin: 10px 0; font-size: 11px; color: #475569; }
        .rot-quickfill .lbl { font-weight: 700; color: #334155; }
        .rot-quickfill .form-control, .rot-quickfill .form-select { height: 28px; font-size: 11px; padding: 3px 6px; }
        .rot-builder { display: grid; grid-template-columns: repeat(auto-fill, minmax(112px, 1fr)); gap: 6px; }
        .rot-builder .cell { border: 1px solid #eef2f7; border-left: 3px solid #cbd5e1; border-radius: 7px; padding: 4px 6px; background: #fff; }
        .rot-builder .cell label { font-size: 9.5px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: .03em; margin: 0 0 2px; display: block; }
        .rot-builder .cell .form-select { height: 26px; font-size: 10.5px; padding: 2px 22px 2px 6px; }
        .rot-summary { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 10.5px; color: #475569; margin: 10px 0 4px; }
        .rot-summary b { color: #0f172a; }

        /* ---- small modals ---- */
        .rot-modal .form-label { font-size: 11px; font-weight: 600; color: #334155; margin-bottom: 3px; }
        .rot-modal .form-control, .rot-modal .form-select { font-size: 11.5px; }
        .rot-modal .form-check-label { font-size: 10.5px; color: #475569; }
        .rot-note { font-size: 10.5px; color: #64748b; line-height: 1.4; }
        .rot-preview { display: flex; flex-wrap: wrap; gap: 4px; }
        .rot-preview .d { text-align: center; font-size: 8.5px; color: #64748b; display: flex; flex-direction: column; align-items: center; gap: 1px; }
        .rot-preview .rot-day { width: 20px; height: 20px; font-size: 8px; }
    </style>
@endsection

@section('content-area')
    @php
        $initials = fn ($name) => strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', (string) $name) ?: (string) $name, 0, 2));
        $shiftMap = $shifts->keyBy('id');
        $patternById = $patterns->keyBy('id');
        $maps = $patterns->mapWithKeys(fn ($p) => [$p->id => $p->stepMap()]);
        $today = \Carbon\Carbon::today();
        $time = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('H:i') : '';
    @endphp
    <div class="rot-page">
        <x-ui.page-header class="content-area-header sticky-top" title="Rotation Patterns" :crumbs="[['label' => 'Shift']]">
            <x-slot:actions>
                <div class="hstack gap-2">
                    <a href="{{ route('shift.roster') }}" class="btn btn-light-brand btn-sm"><i class="feather-grid me-1"></i>Roster</a>
                    <a href="#" class="btn btn-light-brand btn-sm" id="assignBtn"><i class="feather-user-check me-1"></i>Assign Pattern</a>
                    <a href="#" class="btn btn-primary btn-sm" id="newBtn"><i class="feather-plus me-1"></i>New Pattern</a>
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="content-area-body">
            <div class="rot-info">
                <span class="rot-info-icon"><i class="feather-refresh-cw"></i></span>
                <div>
                    <h6>How rotation patterns work</h6>
                    <p>A rotation repeats a cycle of shifts automatically — e.g. a week of mornings, a week of evenings, a week of nights; or 4 days on, 2 days off.
                        The roster is planned {{ \App\Services\Shift\ShiftMaterializer::PERMANENT_HORIZON_DAYS }} days ahead and extended every night. Pattern days off count as week-offs.</p>
                </div>
            </div>

            @php
                // today's split of the employees on a rotation (same cycle maths as the table below)
                $workingToday = 0;
                $offToday = 0;
                foreach ($assignments as $a) {
                    $p = $patternById->get($a->rotation_pattern_id);
                    if (! $p) {
                        continue;
                    }
                    $anchor = \Carbon\Carbon::parse($a->rotation_anchor_date ?: $a->start_date);
                    $sid = $maps[$p->id][\App\Models\ShiftRotationPattern::cycleIndex($anchor, $today, max(1, (int) $p->cycle_days))] ?? null;
                    $sid ? $workingToday++ : $offToday++;
                }
                $activePatterns = $patterns->where('status', true)->count();
                $kpis = [
                    ['total', 'layers', $patterns->count(), 'Total Patterns'],
                    ['active', 'check-circle', $activePatterns, 'Active Patterns'],
                    ['people', 'users', $assignments->count(), 'On a Rotation'],
                    ['working', 'briefcase', $workingToday, 'Working Today'],
                    ['off', 'coffee', $offToday, 'Day Off Today'],
                ];
            @endphp
            <div class="rot-kpis">
                @foreach ($kpis as [$kind, $icon, $value, $label])
                    <div class="rot-kpi {{ $kind }}">
                        <div class="rot-kpi-icon"><i class="feather-{{ $icon }}"></i></div>
                        <div class="min-w-0">
                            <div class="rot-kpi-value">{{ $value }}</div>
                            <div class="rot-kpi-label">{{ $label }}</div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- ==================== TABS + TOOLBAR ==================== --}}
            <div class="rot-bar">
                <ul class="nav nav-tabs" id="rotTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#patternsPane" data-hash="patterns" type="button" role="tab">
                            <i class="feather-layers"></i>Patterns <span class="rot-count">{{ $patterns->count() }}</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#employeesPane" data-hash="employees" type="button" role="tab">
                            <i class="feather-users"></i>Employees on a Rotation <span class="rot-count">{{ $assignments->count() }}</span>
                        </button>
                    </li>
                </ul>
                <div class="rot-tools" id="patternTools">
                    <div class="rot-search"><i class="feather-search"></i><input type="text" class="form-control" id="patSearch" placeholder="Search patterns"></div>
                    <select class="form-select" id="patState" style="width:auto">
                        <option value="">All</option>
                        <option value="on">Active</option>
                        <option value="off">Off</option>
                    </select>
                </div>
                <div class="rot-tools d-none" id="employeeTools">
                    <div class="rot-search"><i class="feather-search"></i><input type="text" class="form-control" id="empSearch" placeholder="Search name / ID"></div>
                    <select class="form-select" id="empPattern" style="width:auto;max-width:200px">
                        <option value="">All patterns</option>
                        @foreach ($patterns as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                    </select>
                </div>
            </div>

            <div class="tab-content">
                {{-- ==================== PATTERNS ==================== --}}
                <div class="tab-pane fade show active" id="patternsPane" role="tabpanel">
                    <div class="row g-2" id="patternGrid">
                        @forelse ($patterns as $p)
                            @php
                                $map = $maps[$p->id];
                                $work = count(array_filter($map));
                                $used = collect($map)->filter()->unique()->map(fn ($sid) => $shiftMap->get($sid))->filter();
                                $emps = $activeCounts[$p->id] ?? 0;
                            @endphp
                            <div class="col-md-6 col-xl-4 pat-col" data-name="{{ strtolower($p->name . ' ' . $p->description) }}" data-state="{{ $p->status ? 'on' : 'off' }}">
                                <div class="rot-card {{ $p->status ? '' : 'is-off' }}">
                                    <div class="rot-card-body">
                                        <div class="rot-card-head">
                                            <div class="min-w-0">
                                                <span class="rot-name">{{ $p->name }}</span>
                                                <span class="rot-state {{ $p->status ? 'on' : 'off' }}">{{ $p->status ? 'Active' : 'Off' }}</span>
                                            </div>
                                            <div class="d-flex gap-1">
                                                <a href="#" class="rot-icon-btn edit-pattern" title="Edit pattern" data-id="{{ $p->id }}" data-name="{{ $p->name }}" data-description="{{ $p->description }}" data-steps='@json($map)'><i class="feather-edit-2"></i></a>
                                                <a href="#" class="rot-icon-btn danger del-pattern" title="{{ $emps ? 'Switch off' : 'Delete' }}" data-id="{{ $p->id }}" data-name="{{ $p->name }}" data-used="{{ $emps }}"><i class="feather-trash-2"></i></a>
                                            </div>
                                        </div>
                                        <div class="rot-meta">
                                            <span><i class="feather-repeat"></i>{{ $p->cycle_days }}-day cycle</span>
                                            <span><i class="feather-briefcase"></i>{{ $work }} on · {{ $p->cycle_days - $work }} off</span>
                                            <span><i class="feather-users"></i>{{ $emps }} employee{{ $emps == 1 ? '' : 's' }}</span>
                                        </div>
                                        @if ($p->description)<div class="rot-desc" title="{{ $p->description }}">{{ $p->description }}</div>@endif
                                        <div class="rot-cycle">
                                            @foreach ($map as $i => $sid)
                                                @php $s = $sid ? $shiftMap->get($sid) : null; @endphp
                                                <span class="rot-day {{ $s ? '' : 'off' }}" style="{{ $s ? 'background:' . ($s->color_code ?: '#4f46e5') : '' }}"
                                                      title="Day {{ $i + 1 }}: {{ $s ? $s->name . ' ' . $time($s->start_time) . '–' . $time($s->end_time) : 'Day off' }}">{{ $s ? $initials($s->name) : 'OFF' }}</span>
                                            @endforeach
                                        </div>
                                        <div class="rot-legend">
                                            @foreach ($used as $s)
                                                <span><b style="background:{{ $s->color_code ?: '#4f46e5' }}"></b>{{ $s->name }} {{ $time($s->start_time) }}–{{ $time($s->end_time) }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="rot-card-foot">
                                        @if ($p->status)
                                            <a href="#" class="rot-btn primary assign-pattern" data-id="{{ $p->id }}"><i class="feather-user-plus"></i>Assign</a>
                                        @endif
                                        <a href="#" class="rot-btn show-emps {{ $emps ? '' : 'disabled opacity-50 pe-none' }}" data-id="{{ $p->id }}"><i class="feather-users"></i>View employees</a>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-12"><x-ui.empty-state icon="refresh-cw" title="No rotation patterns yet" subtitle="Create one with “New Pattern”, then assign it to employees." /></div>
                        @endforelse
                        @if ($patterns->isNotEmpty())
                            <div class="col-12 d-none" id="patNoMatch"><x-ui.empty-state icon="search" title="No pattern matches the search" /></div>
                        @endif
                    </div>
                </div>

                {{-- ==================== EMPLOYEES ON A ROTATION ==================== --}}
                <div class="tab-pane fade" id="employeesPane" role="tabpanel">
                    <x-ui.card :bodyClass="'p-0'">
                        <x-ui.data-table class="rot-table" id="empTable">
                            <thead><tr><th width="36">#</th><th>Employee</th><th>Pattern</th><th>Today</th><th>Next 7 days</th><th>Since</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse ($assignments as $a)
                                    @php
                                        $p = $patternById->get($a->rotation_pattern_id);
                                        $map = $p ? $maps[$p->id] : [];
                                        $cycle = max(1, (int) ($p->cycle_days ?? 1));
                                        $anchor = $a->rotation_anchor_date ? \Carbon\Carbon::parse($a->rotation_anchor_date) : \Carbon\Carbon::parse($a->start_date);
                                        $idx = $p ? \App\Models\ShiftRotationPattern::cycleIndex($anchor, $today, $cycle) : null;
                                        $todayShift = $idx !== null && ($map[$idx] ?? null) ? $shiftMap->get($map[$idx]) : null;
                                        $u = $a->user;
                                    @endphp
                                    <tr class="emp-row" data-pattern="{{ $a->rotation_pattern_id }}" data-name="{{ strtolower(($u->name ?? '') . ' ' . ($u->employee_id ?? '') . ' ' . ($u->email ?? '')) }}">
                                        <td class="row-no">{{ $loop->iteration }}</td>
                                        <td class="position-relative">
                                            <div class="employee-info">
                                                <div class="employee-avatar">{{ strtoupper(substr($u->name ?? 'NA', 0, 2)) }}</div>
                                                <div class="employee-details">
                                                    <div class="employee-name-text">
                                                        @if ($u)
                                                            <a href="{{ route('team.member-detail', ['id' => encrypt($u->id)]) }}" class="employee-name-link" title="View Member">{{ $u->name }}</a>
                                                        @else — @endif
                                                        <small>( {{ $u->employee_id ?? 'N/A' }} )</small>
                                                    </div>
                                                    <div class="employee-email-text">{{ $u->email ?? 'N/A' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><span class="rot-chip"><i class="feather-refresh-cw"></i>{{ $a->rotationPattern->name ?? '—' }}</span></td>
                                        <td class="rot-today">
                                            @if ($idx === null)
                                                —
                                            @else
                                                {{ $todayShift ? $todayShift->name : 'Day off' }}
                                                <small>Day {{ $idx + 1 }} of {{ $cycle }}@if ($todayShift) · {{ $time($todayShift->start_time) }}–{{ $time($todayShift->end_time) }}@endif</small>
                                            @endif
                                        </td>
                                        <td class="rot-week-wrap">
                                            @if ($p)
                                                <div class="rot-week">
                                                    @for ($d = 0; $d < 7; $d++)
                                                        @php
                                                            $date = $today->copy()->addDays($d);
                                                            $sid = $map[\App\Models\ShiftRotationPattern::cycleIndex($anchor, $date, $cycle)] ?? null;
                                                            $s = $sid ? $shiftMap->get($sid) : null;
                                                        @endphp
                                                        <span class="rot-day {{ $s ? '' : 'off' }} {{ $d === 0 ? 'today' : '' }}" style="{{ $s ? 'background:' . ($s->color_code ?: '#4f46e5') : '' }}"
                                                              title="{{ $date->format('D d M') }}: {{ $s ? $s->name : 'Day off' }}">{{ $s ? $initials($s->name) : 'OFF' }}</span>
                                                    @endfor
                                                </div>
                                                <small>@for ($d = 0; $d < 7; $d++)<span>{{ $today->copy()->addDays($d)->format('D')[0] }}</span>@endfor</small>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>{{ $a->start_date->format('d M Y') }}</td>
                                        <td class="text-end">
                                            <a href="#" class="rot-icon-btn end-rotation" data-id="{{ $a->id }}" data-name="{{ $u->name ?? '' }}" title="End rotation"><i class="feather-square"></i></a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7"><x-ui.empty-state icon="users" title="Nobody is on a rotation" subtitle="Assign a pattern to put employees on it." /></td></tr>
                                @endforelse
                                @if ($assignments->isNotEmpty())
                                    <tr id="empNoMatch" class="d-none"><td colspan="7"><x-ui.empty-state icon="search" title="No employee matches the filter" /></td></tr>
                                @endif
                            </tbody>
                        </x-ui.data-table>
                    </x-ui.card>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    {{-- ==================== PATTERN BUILDER (side drawer) ==================== --}}
    <x-ui.drawer id="patternDrawer" title="New Rotation Pattern" subtitle="Pick a shift (or day off) for every day of the cycle — the cycle repeats from each employee's start day." width="560px">
        <form id="patternForm" class="rot-drawer" autocomplete="off">
            <input type="hidden" id="pm_id">
            <div class="row g-2">
                <div class="col-12">
                    <label class="form-label" for="pm_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="name" id="pm_name" maxlength="100" required placeholder="e.g. 3-shift weekly rotation">
                </div>
                <div class="col-9">
                    <label class="form-label" for="pm_desc">Description <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="text" class="form-control form-control-sm" name="description" id="pm_desc" maxlength="255">
                </div>
                <div class="col-3">
                    <label class="form-label" for="pm_days">Cycle (days)</label>
                    <input type="number" class="form-control form-control-sm" id="pm_days" min="1" max="56" value="7">
                </div>
            </div>

            <div class="rot-quickfill">
                <span class="lbl"><i class="feather-zap me-1"></i>Quick fill</span>
                <select class="form-select" id="qf_shift" style="width:auto">
                    <option value="">Day off</option>
                    @foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
                <span>days</span>
                <input type="number" class="form-control" id="qf_from" min="1" value="1" style="width:52px">
                <span>to</span>
                <input type="number" class="form-control" id="qf_to" min="1" value="7" style="width:52px">
                <button type="button" class="rot-btn" id="qf_apply"><i class="feather-check"></i>Apply</button>
            </div>

            <div class="rot-builder" id="pm_builder"></div>

            <div class="rot-summary" id="pm_summary"></div>
            <div class="rot-cycle" id="pm_strip"></div>

            <div class="d-flex gap-2 pt-2 mt-2 border-top">
                <button type="submit" class="btn btn-primary btn-sm" id="pm_save"><i class="feather-check me-1"></i>Save Pattern</button>
                <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
            </div>
        </form>
    </x-ui.drawer>

    {{-- ==================== ASSIGN (small modal) ==================== --}}
    <div class="modal fade-scale rot-modal" id="assignModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm compact-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="mb-0"><span class="fs-14 fw-bold">Assign Rotation Pattern</span></h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal"><i class="feather-x text-danger"></i></a>
                </div>
                <div class="modal-body p-0">
                    <div class="card m-0"><div class="card-body">
                        <form id="assignForm" autocomplete="off">
                            <div class="mb-2">
                                <label class="form-label" for="as_pattern">Pattern <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" name="pattern_id" id="as_pattern" required>
                                    <option value="">Select pattern</option>
                                    @foreach ($patterns->where('status', true) as $p)<option value="{{ $p->id }}" data-steps='@json($maps[$p->id])'>{{ $p->name }} ({{ $p->cycle_days }} days)</option>@endforeach
                                </select>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-7">
                                    <label class="form-label" for="as_start">Start date <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control form-control-sm" name="start_date" id="as_start" value="{{ now()->toDateString() }}" required>
                                </div>
                                <div class="col-5">
                                    <label class="form-label" for="as_stagger">Stagger (days)</label>
                                    <input type="number" class="form-control form-control-sm" name="stagger_days" id="as_stagger" min="0" max="365" value="0" title="Each next employee starts this many days further into the cycle">
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="as_users">Employees <span class="text-danger">*</span></label>
                                <select class="form-control" name="user_ids[]" id="as_users" multiple required>
                                    @foreach ($users as $u)<option value="{{ $u->id }}" data-name="{{ $u->name }}" data-empid="{{ $u->employee_id }}" data-email="{{ $u->email ?? '' }}">{{ $u->name }} ({{ $u->employee_id }}) {{ $u->email ?? '' }}</option>@endforeach
                                </select>
                            </div>
                            <input type="hidden" name="replace_weekly_offs" value="0">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="replace_weekly_offs" id="as_replace" value="1" checked>
                                <label class="form-check-label" for="as_replace">Replace their weekly offs with the pattern's days off</label>
                            </div>
                            <div class="mb-2">
                                <label class="form-label mb-1">First 14 days <span class="text-muted fw-normal">(first employee)</span></label>
                                <div class="rot-preview" id="as_preview"><span class="rot-note">Pick a pattern to see the days.</span></div>
                            </div>
                            <p class="rot-note mb-3"><i class="feather-info me-1"></i>Replaces each employee's current permanent or rotating shift from the start date (kept in history). One-day changes and swaps stay.</p>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary btn-sm" id="as_save"><i class="feather-user-check me-1"></i>Assign</button>
                                <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
                            </div>
                        </form>
                    </div></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ==================== END ROTATION (small modal) ==================== --}}
    <div class="modal fade-scale rot-modal" id="endModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm compact-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="mb-0"><span class="fs-14 fw-bold">End Rotation</span></h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal"><i class="feather-x text-danger"></i></a>
                </div>
                <div class="modal-body p-0">
                    <div class="card m-0"><div class="card-body">
                        <p class="rot-note mb-2" id="em_text"></p>
                        <div class="mb-2">
                            <label class="form-label" for="em_date">Last day on the rotation</label>
                            <input type="date" class="form-control form-control-sm" id="em_date" value="{{ now()->toDateString() }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="em_reason">Reason <span class="text-muted fw-normal">(optional)</span></label>
                            <textarea class="form-control form-control-sm" id="em_reason" rows="2" maxlength="500"></textarea>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-warning btn-sm" id="em_go"><i class="feather-square me-1"></i>End Rotation</button>
                            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
                        </div>
                    </div></div>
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
            const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
            const drawer = () => bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('patternDrawer'));
            const shifts = @json($shifts->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->name, 'color' => $s->color_code ?: '#4f46e5']]));
            const esc = t => $('<div>').text(t).html();
            const abbr = n => (n.replace(/[^A-Za-z]/g, '') || n).slice(0, 2).toUpperCase();
            const dayBox = (sid, title, extra) => {
                const s = shifts[sid];
                return '<span class="rot-day ' + (s ? '' : 'off') + ' ' + (extra || '') + '" style="' + (s ? 'background:' + s.color : '') + '" title="' + esc(title + ': ' + (s ? s.name : 'Day off')) + '">' + (s ? esc(abbr(s.name)) : 'OFF') + '</span>';
            };
            const options = '<option value="">Day off</option>' + Object.entries(shifts).map(([id, s]) => '<option value="' + id + '">' + esc(s.name) + '</option>').join('');
            const fail = (x, $btn) => {
                if ($btn) $btn.prop('disabled', false);
                toastr.error(x.responseJSON?.message || (x.responseJSON?.errors ? Object.values(x.responseJSON.errors)[0][0] : 'Failed'));
            };
            const reloadOn = tab => setTimeout(() => { location.hash = tab; location.reload(); }, 900);

            /* ==================== tabs (kept in the URL hash) + filters ==================== */
            function syncTools() {
                const emp = $('#rotTabs .nav-link.active').data('hash') === 'employees';
                $('#patternTools').toggleClass('d-none', emp);
                $('#employeeTools').toggleClass('d-none', !emp);
            }
            $('#rotTabs .nav-link').on('shown.bs.tab', function () { history.replaceState(null, '', '#' + $(this).data('hash')); syncTools(); });
            if (location.hash === '#employees') bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-hash="employees"]')).show();
            syncTools();

            function filterPatterns() {
                const q = $('#patSearch').val().toLowerCase().trim(), st = $('#patState').val();
                let shown = 0;
                $('.pat-col').each(function () {
                    const ok = (!q || String($(this).attr('data-name')).includes(q)) && (!st || $(this).data('state') === st);
                    $(this).toggleClass('d-none', !ok); shown += ok ? 1 : 0;
                });
                $('#patNoMatch').toggleClass('d-none', shown > 0);
            }
            $('#patSearch').on('input', filterPatterns);
            $('#patState').on('change', filterPatterns);

            function filterEmployees() {
                const q = $('#empSearch').val().toLowerCase().trim(), pid = String($('#empPattern').val() || '');
                let n = 0;
                $('.emp-row').each(function () {
                    const ok = (!q || String($(this).attr('data-name')).includes(q)) && (!pid || String($(this).data('pattern')) === pid);
                    $(this).toggleClass('d-none', !ok);
                    if (ok) $(this).find('.row-no').text(++n);
                });
                $('#empNoMatch').toggleClass('d-none', n > 0);
            }
            $('#empSearch').on('input', filterEmployees);
            $('#empPattern').on('change', filterEmployees);
            $(document).on('click', '.show-emps', function (e) {
                e.preventDefault();
                $('#empPattern').val(String($(this).data('id'))); $('#empSearch').val('');
                bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-hash="employees"]')).show();
                filterEmployees();
            });

            /* ==================== pattern builder (drawer) ==================== */
            function current() { return $('#pm_builder .step').map((i, el) => el.value || null).get(); }
            function paint() {
                const steps = current(), work = steps.filter(Boolean).length;
                $('#pm_builder .cell').each(function (i) {
                    const s = shifts[steps[i]];
                    $(this).css('border-left-color', s ? s.color : '#cbd5e1');
                });
                $('#pm_summary').html('<span><b>' + steps.length + '</b>-day cycle</span>·<span><b>' + work + '</b> working</span>·<span><b>' + (steps.length - work) + '</b> off</span>' +
                    (work ? '' : '<span class="text-danger ms-1">— add at least one working day</span>'));
                $('#pm_strip').html(steps.map((sid, i) => dayBox(sid, 'Day ' + (i + 1))).join(''));
            }
            function build(steps) {
                $('#pm_builder').html(steps.map((s, i) => '<div class="cell"><label>Day ' + (i + 1) + '</label><select class="form-select step">' + options + '</select></div>').join(''));
                $('#pm_builder .step').each((i, el) => $(el).val(steps[i] ? String(steps[i]) : ''));
                $('#qf_to').val(steps.length).attr('max', steps.length); $('#qf_from').attr('max', steps.length);
                paint();
            }
            $('#pm_builder').on('change', '.step', paint);
            $('#pm_days').on('change', function () {
                const n = Math.max(1, Math.min(56, +this.value || 1)), cur = current();
                this.value = n;
                build(Array.from({ length: n }, (_, i) => cur[i] ?? null));
            });
            $('#qf_apply').on('click', function () {
                const cur = current(), from = Math.max(1, +$('#qf_from').val()), to = Math.min(cur.length, +$('#qf_to').val());
                for (let i = from - 1; i < to; i++) cur[i] = $('#qf_shift').val() || null;
                build(cur);
            });
            function openDrawer(title, sub) {
                $('#patternDrawerLabel').text(title);
                $('#patternDrawerSubtitle').text(sub);
                $('#pm_save').prop('disabled', false);
                drawer().show();
            }
            $('#newBtn').on('click', e => {
                e.preventDefault();
                $('#pm_id').val(''); $('#patternForm')[0].reset(); $('#pm_days').val(7);
                build(Array(7).fill(null));
                openDrawer('New Rotation Pattern', "Pick a shift (or day off) for every day of the cycle — the cycle repeats from each employee's start day.");
            });
            $(document).on('click', '.edit-pattern', function (e) {
                e.preventDefault();
                const d = $(this).data();
                $('#pm_id').val(d.id); $('#pm_name').val(d.name); $('#pm_desc').val(d.description || '');
                $('#pm_days').val(d.steps.length); build(d.steps);
                openDrawer('Edit ' + d.name, 'Employees already on this pattern follow the new cycle from today; past days are not changed.');
            });
            $('#patternForm').on('submit', function (e) {
                e.preventDefault();
                const id = $('#pm_id').val(), $btn = $('#pm_save').prop('disabled', true);
                $.ajax({
                    url: id ? "{{ url('shift/rotations') }}/" + id : "{{ route('shift.rotations.store') }}",
                    type: id ? 'PUT' : 'POST', headers: { 'X-CSRF-TOKEN': csrf },
                    data: { name: $('#pm_name').val(), description: $('#pm_desc').val(), steps: current().map(v => v || 0) },
                    success: r => { drawer().hide(); toastr.success(r.message); reloadOn('patterns'); },
                    error: x => fail(x, $btn)
                });
            });
            $(document).on('click', '.del-pattern', function (e) {
                e.preventDefault();
                const d = $(this).data();
                const msg = d.used ? '“' + d.name + '” is in use, so it will be switched off (no new assignments) instead of deleted. Continue?' : 'Delete pattern “' + d.name + '”?';
                if (!confirm(msg)) return;
                $.ajax({ url: "{{ url('shift/rotations') }}/" + d.id, type: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf },
                    success: r => { toastr.success(r.message); reloadOn('patterns'); }, error: x => fail(x) });
            });

            /* ==================== assign (small modal) ==================== */
            $('#as_users').select2({
                width: '100%', dropdownParent: $('#assignModal'), placeholder: 'Select employees', closeOnSelect: false, dropdownCssClass: 'emp-opt-dropdown',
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
            function preview() {
                const steps = $('#as_pattern option:selected').data('steps');
                const start = $('#as_start').val();
                if (!steps || !start) { $('#as_preview').html('<span class="rot-note">Pick a pattern to see the days.</span>'); return; }
                let html = '';
                for (let i = 0; i < 14; i++) {
                    const d = new Date(start + 'T00:00:00'); d.setDate(d.getDate() + i);
                    html += '<div class="d">' + dayBox(steps[i % steps.length], d.toDateString()) + d.getDate() + '/' + (d.getMonth() + 1) + '</div>';
                }
                $('#as_preview').html(html);
            }
            $('#as_pattern,#as_start').on('change', preview);
            function openAssign(id) {
                $('#assignForm')[0].reset(); $('#as_users').val(null).trigger('change'); $('#as_save').prop('disabled', false);
                if (id) $('#as_pattern').val(String(id));
                preview(); modal('assignModal').show();
            }
            $('#assignBtn').on('click', e => { e.preventDefault(); openAssign(); });
            $(document).on('click', '.assign-pattern', function (e) { e.preventDefault(); openAssign($(this).data('id')); });
            $('#assignForm').on('submit', function (e) {
                e.preventDefault();
                const $btn = $('#as_save').prop('disabled', true);
                $.ajax({ url: "{{ route('shift.rotations.assign') }}", type: 'POST', data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': csrf },
                    success: r => { modal('assignModal').hide(); toastr.success(r.message); reloadOn('employees'); }, error: x => fail(x, $btn) });
            });

            /* ==================== end rotation (small modal) ==================== */
            let endId = null;
            $(document).on('click', '.end-rotation', function (e) {
                e.preventDefault(); endId = $(this).data('id');
                $('#em_text').text('From the day after, ' + $(this).data('name') + ' has no rotation (any other assignment takes over). History is kept.');
                $('#em_go').prop('disabled', false);
                modal('endModal').show();
            });
            $('#em_go').on('click', function () {
                const $btn = $(this).prop('disabled', true);
                $.ajax({ url: "{{ url('shift/assignments') }}/" + endId + '/end-permanent', type: 'POST', headers: { 'X-CSRF-TOKEN': csrf },
                    data: { end_date: $('#em_date').val(), reason: $('#em_reason').val() },
                    success: () => { modal('endModal').hide(); toastr.success('Rotation ended.'); reloadOn('employees'); }, error: x => fail(x, $btn) });
            });
        });
    </script>
@endsection
