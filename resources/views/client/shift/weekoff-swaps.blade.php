@extends('client.layout.master')

@section('style')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <style>
        /* "How it works" note — same look as the Shift Request Rules card */
        .ws-info { display: flex; gap: 10px; align-items: flex-start; background: #fff; border: 1px solid var(--border, #e2e8f0); border-radius: 10px; padding: 9px 12px; margin-bottom: 10px; }
        .ws-info-icon { width: 28px; height: 28px; flex-shrink: 0; border-radius: 50%; background: var(--primary-light, #EFF6FF); color: var(--icon-color, #0D6EFD); display: inline-flex; align-items: center; justify-content: center; font-size: 13px; }
        .ws-info h6 { font-size: 12px; font-weight: 700; margin: 0 0 2px; color: #0f172a; }
        .ws-info p { font-size: 11px; color: #475569; margin: 0; line-height: 1.45; }
        .ws-page .min-w-0 { min-width: 0; }

        /* ---- small stat cards (same look as the Team Members .stats-card) ---- */
        .ws-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin-bottom: 12px; }
        @media (max-width: 1200px) { .ws-kpis { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 768px) { .ws-kpis { grid-template-columns: repeat(2, 1fr); } }
        .ws-kpi { position: relative; overflow: hidden; display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid var(--border, #e2e8f0); border-radius: 10px; padding: 10px 12px; box-shadow: var(--shadow-sm); transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease; }
        .ws-kpi::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; opacity: 0; transition: opacity .25s ease; background: var(--k); }
        .ws-kpi:hover { transform: translateY(-3px); box-shadow: 0 8px 20px -8px rgba(0, 0, 0, .1); border-color: #d1d5db; }
        .ws-kpi:hover::before { opacity: 1; }
        .ws-kpi-icon { width: 34px; height: 34px; border-radius: 9px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: var(--kl); transition: transform .25s ease; }
        .ws-kpi:hover .ws-kpi-icon { transform: scale(1.05); }
        .ws-kpi-icon i { font-size: 15px; color: var(--k); }
        .ws-kpi-value { font-size: 15px; font-weight: 700; color: #0f172a; line-height: 1.2; margin-bottom: 1px; letter-spacing: -.5px; }
        .ws-kpi-label { font-size: 10.5px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* every card uses the theme icon colour (docs/ui-guidelines.md § icon colour) */
        .ws-kpi { --k: var(--icon-color, #0D6EFD); --kl: var(--primary-light, #EFF6FF); }

        /* ---- toolbar ---- */
        .ws-card-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 9px 12px; border-bottom: 1px solid #eef2f7; }
        .ws-card-title { font-size: 12.5px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 6px; margin: 0; }
        .ws-card-title i { color: var(--icon-color, #0D6EFD); font-size: 14px; }
        .ws-card-title .n { font-size: 9.5px; font-weight: 700; padding: 1px 6px; border-radius: 10px; background: #e2e8f0; color: #475569; }
        .ws-tools { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .ws-tools .form-control, .ws-tools .form-select { height: 30px; font-size: 11px; padding: 4px 8px; border-radius: 8px; }
        .ws-search { position: relative; }
        .ws-search i { position: absolute; left: 8px; top: 50%; transform: translateY(-50%); font-size: 12px; color: #94a3b8; }
        .ws-search .form-control { padding-left: 26px; width: 190px; }

        /* ---- table ---- */
        .ws-table td { font-size: 11px; }
        .ws-dates { display: flex; align-items: center; gap: 8px; white-space: nowrap; }
        .ws-date { display: flex; align-items: center; gap: 7px; }
        .ws-cal { width: 34px; border-radius: 7px; overflow: hidden; border: 1px solid #e2e8f0; text-align: center; flex: none; background: #fff; }
        .ws-cal .m { display: block; font-size: 8px; font-weight: 700; text-transform: uppercase; color: #fff; background: #94a3b8; padding: 1px 0; letter-spacing: .04em; }
        .ws-cal .d { display: block; font-size: 13px; font-weight: 700; color: #0f172a; line-height: 1.35; }
        .ws-cal.off .m { background: #0D6EFD; }
        .ws-date .t strong { display: block; font-size: 11px; color: #0f172a; font-weight: 600; }
        .ws-date .t small { font-size: 10px; color: #64748b; }
        .ws-arrow { display: flex; flex-direction: column; align-items: center; color: #94a3b8; font-size: 9px; line-height: 1.1; }
        .ws-arrow i { font-size: 13px; }

        .ws-emp { display: flex; flex-wrap: wrap; gap: 4px; max-width: 360px; }
        .ws-emp .chip { display: inline-flex; align-items: center; gap: 5px; border: 1px solid #dbeafe; border-radius: 20px; padding: 1px 3px 1px 1px; background: var(--primary-light, #EFF6FF); color: #1e293b; font-size: 10.5px; font-weight: 600; }
        .ws-emp .chip .av { width: 18px; height: 18px; border-radius: 50%; background: #0D6EFD; color: #fff; font-size: 8px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; }
        .ws-emp .chip .dt { font-weight: 500; color: #64748b; }
        .ws-emp .chip.cancelled { text-decoration: line-through; color: #94a3b8; background: #f8fafc; border-color: #e2e8f0; padding-right: 8px; }
        .ws-emp .chip.cancelled .av { background: #cbd5e1; }
        .ws-emp .chip .x { border: 0; background: #fff; color: #dc2626; width: 16px; height: 16px; border-radius: 50%; line-height: 1; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; padding: 0; }
        .ws-emp .chip .x:hover { background: #fee2e2; }
        .ws-emp .more { border: 1px dashed #cbd5e1; background: #fff; color: #475569; border-radius: 20px; font-size: 10px; font-weight: 600; padding: 1px 8px; }
        .ws-emp .more:hover { border-color: #0D6EFD; color: #0D6EFD; }
        .ws-reason { max-width: 220px; white-space: normal; color: #334155; }
        .ws-by strong { display: block; font-size: 11px; font-weight: 600; color: #1e293b; }
        .ws-by small { font-size: 10px; color: #64748b; }
        .ws-state { display: inline-flex; align-items: center; gap: 4px; font-size: 10px; font-weight: 700; border-radius: 10px; padding: 2px 8px; white-space: nowrap; }
        .ws-state::before { content: ''; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
        .ws-state.on { background: #dcfce7; color: #15803d; }
        .ws-state.done { background: #e0f2fe; color: #0369a1; }
        .ws-state.off { background: #f1f5f9; color: #64748b; }
        .ws-icon-btn { width: 26px; height: 26px; border-radius: 7px; border: 1px solid #e5eaf2; background: #fff; display: inline-flex; align-items: center; justify-content: center; color: #d97706; }
        .ws-icon-btn i { font-size: 12px; }
        .ws-icon-btn:hover { background: #fffbeb; border-color: #fde68a; color: #b45309; }
        /* ---- New Swap modal ---- */
        .ws-modal-dialog { max-width: 720px; }
        .ws-modal .modal-content { border-radius: 12px; }
        .ws-modal .modal-header { padding: 10px 14px; border-bottom: 1px solid #eaeef5; }
        .ws-modal .modal-body { padding: 12px 14px 14px; }
        .ws-modal-icon { width: 30px; height: 30px; border-radius: 8px; background: #EFF6FF; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .ws-modal-icon i { font-size: 14px; color: var(--icon-color, #0D6EFD); }
        .ws-modal-sub { display: block; font-size: 10.5px; font-weight: 400; color: #64748b; line-height: 1.3; }
        .ws-modal .form-label { display: flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; color: #334155; margin-bottom: 3px; }
        .ws-modal .form-label i { font-size: 11px; color: var(--icon-color, #0D6EFD); }
        .ws-modal .form-control { font-size: 11.5px; }
        .ws-modal textarea.form-control { resize: vertical; min-height: 52px; }
        .ws-counter { text-align: right; font-size: 9.5px; color: #94a3b8; margin-top: 2px; }
        .ws-list-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin: 10px 0 6px; }
        .ws-hint { display: flex; align-items: flex-start; gap: 5px; font-size: 10.5px; color: #64748b; }
        .ws-hint i { font-size: 11px; margin-top: 2px; color: var(--icon-color, #0D6EFD); }
        .ws-hint.ok { color: #15803d; }
        .ws-picked { font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: #EFF6FF; color: #0D6EFD; }
        .ws-modal .form-check-label { font-size: 11px; font-weight: 600; color: #334155; }
        #ws_list { max-height: 300px; overflow: auto; border: 1px solid #e5eaf2; border-radius: 10px; }
        #ws_list thead th { position: sticky; top: 0; z-index: 1; background: #f8fafc; font-size: 9.5px; padding: 7px 8px; }
        #ws_list td { vertical-align: middle; font-size: 11px; padding: 6px 8px; }
        #ws_list tr.is-picked td { background: #f8fbff; }
        #ws_list tr.is-bad td { opacity: .7; }
        #ws_list input[type=date] { height: 28px; font-size: 11px; padding: 2px 6px; }
        .ws-cand { display: flex; align-items: center; gap: 7px; }
        .ws-cand .av { width: 26px; height: 26px; border-radius: 50%; background: #EFF6FF; color: #0D6EFD; font-size: 9.5px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .ws-cand strong { display: block; font-size: 11px; font-weight: 600; color: #0f172a; line-height: 1.2; }
        .ws-cand small { font-size: 9.5px; color: #64748b; }
        .ws-tag { display: inline-flex; align-items: center; gap: 3px; font-size: 9.5px; font-weight: 700; border-radius: 10px; padding: 1px 7px; white-space: nowrap; }
        .ws-tag.yes { background: #dcfce7; color: #15803d; }
        .ws-tag.no { background: #f1f5f9; color: #64748b; }
        .ws-tag.ok { background: #dcfce7; color: #15803d; }
        .ws-tag.bad { background: #fef2f2; color: #b91c1c; white-space: normal; }
        .ws-empty { text-align: center; color: #94a3b8; font-size: 11px; padding: 18px 8px !important; }
        .ws-empty i { display: block; font-size: 18px; margin-bottom: 4px; color: #cbd5e1; }
    </style>
@endsection

@section('content-area')
    <div class="ws-page">
        <x-ui.page-header class="content-area-header sticky-top" title="Week-off Swaps" :crumbs="[['label' => 'Shift']]">
            <x-slot:actions>
                <div class="hstack gap-2">
                    <a href="{{ route('shift.roster') }}" class="btn btn-light-brand btn-sm"><i class="feather-grid me-1"></i>Roster</a>
                    <a href="#" class="btn btn-primary btn-sm" id="newBtn"><i class="feather-plus me-1"></i>New Swap</a>
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="content-area-body">
            <div class="ws-info">
                <span class="ws-info-icon"><i class="feather-repeat"></i></span>
                <div>
                    <h6>How week-off swaps work</h6>
                    <p>When employees work one of their week-offs, give them another day off instead — e.g. worked Saturday, off on Monday.
                        The day off shows as a week-off everywhere (roster, attendance, reports, app, payroll) and is always paid. Cancelling gives them their shift back.</p>
                </div>
            </div>

            @php
                $today = \Carbon\Carbon::today();
                $activeSwaps = $swaps->where('status', 'active');
                $activeRows = $activeSwaps->flatMap(fn ($s) => $s->employees->where('status', 'active'));
                $kpis = [
                    ['total', 'repeat', $swaps->count(), 'Total Swaps'],
                    ['active', 'check-circle', $activeSwaps->count(), 'Active Swaps'],
                    ['people', 'users', $activeRows->pluck('user_id')->unique()->count(), 'Employees with a Day Off'],
                    ['upcoming', 'calendar', $activeRows->filter(fn ($e) => $e->replacement_date->gte($today))->count(), 'Upcoming Days Off'],
                    ['cancelled', 'x-circle', $swaps->where('status', '!=', 'active')->count(), 'Cancelled'],
                ];
                $initials = fn ($n) => strtoupper(collect(explode(' ', trim((string) $n)))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('')) ?: 'NA';
                $cal = fn ($d, $off = false) => '<span class="ws-cal' . ($off ? ' off' : '') . '"><span class="m">' . $d->format('M') . '</span><span class="d">' . $d->format('d') . '</span></span>';
            @endphp
            <div class="ws-kpis">
                @foreach ($kpis as [$kind, $icon, $value, $label])
                    <div class="ws-kpi {{ $kind }}">
                        <div class="ws-kpi-icon"><i class="feather-{{ $icon }}"></i></div>
                        <div class="min-w-0">
                            <div class="ws-kpi-value">{{ $value }}</div>
                            <div class="ws-kpi-label" title="{{ $label }}">{{ $label }}</div>
                        </div>
                    </div>
                @endforeach
            </div>

            <x-ui.card :bodyClass="'p-0'">
                <div class="ws-card-head">
                    <h6 class="ws-card-title"><i class="feather-repeat"></i>Swaps <span class="n">{{ $swaps->count() }}</span></h6>
                    <div class="ws-tools">
                        <div class="ws-search"><i class="feather-search"></i><input type="text" class="form-control" id="wsSearch" placeholder="Search employee / reason"></div>
                        <select class="form-select" id="wsState" style="width:auto">
                            <option value="">All statuses</option>
                            <option value="active">Active</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        <select class="form-select" id="wsWhen" style="width:auto">
                            <option value="">Any date</option>
                            <option value="upcoming">Day off upcoming</option>
                            <option value="past">Day off passed</option>
                        </select>
                    </div>
                </div>
                <x-ui.data-table class="ws-table">
                    <thead><tr><th width="36">#</th><th>Worked Day → Day Off</th><th>Employees</th><th>Reason</th><th>Created By</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        @forelse ($swaps as $s)
                            @php
                                $active = $s->employees->where('status', 'active');
                                $isActive = $s->status === 'active';
                                $upcoming = $s->replacement_date->gte($today);
                                $gap = (int) $s->worked_date->diffInDays($s->replacement_date, false);
                                $search = strtolower($s->employees->map(fn ($e) => ($e->user->name ?? '') . ' ' . ($e->user->employee_id ?? ''))->implode(' ') . ' ' . $s->reason . ' ' . ($s->creator->name ?? ''));
                            @endphp
                            <tr class="ws-row" data-state="{{ $isActive ? 'active' : 'cancelled' }}" data-when="{{ $upcoming ? 'upcoming' : 'past' }}" data-search="{{ $search }}">
                                <td class="row-no">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="ws-dates">
                                        <div class="ws-date">{!! $cal($s->worked_date) !!}<div class="t"><strong>{{ $s->worked_date->format('l') }}</strong><small>Worked</small></div></div>
                                        <div class="ws-arrow"><i class="feather-arrow-right"></i>{{ $gap > 0 ? '+' : '' }}{{ $gap }}d</div>
                                        <div class="ws-date">{!! $cal($s->replacement_date, true) !!}<div class="t"><strong>{{ $s->replacement_date->format('l') }}</strong><small>Day off</small></div></div>
                                    </div>
                                </td>
                                <td>
                                    <div class="ws-emp">
                                        @foreach ($s->employees as $e)
                                            <span class="chip {{ $e->status === 'cancelled' ? 'cancelled' : '' }} {{ $loop->index >= 4 ? 'd-none extra' : '' }}"
                                                  title="{{ ($e->user->name ?? '') . ' (' . ($e->user->employee_id ?? '') . ') — ' . ($e->status === 'cancelled' ? 'cancelled' : 'day off ' . $e->replacement_date->format('d M Y')) }}">
                                                <span class="av">{{ $initials($e->user->name ?? '') }}</span>{{ $e->user->name ?? '#' . $e->user_id }}
                                                @if (! $e->replacement_date->eq($s->replacement_date))<span class="dt">· {{ $e->replacement_date->format('d M') }}</span>@endif
                                                @if ($e->status === 'active')
                                                    <button type="button" class="x cancel-one" data-id="{{ $s->id }}" data-user="{{ $e->user_id }}" data-name="{{ $e->user->name ?? '' }}" title="Cancel for this employee">&times;</button>
                                                @endif
                                            </span>
                                        @endforeach
                                        @if ($s->employees->count() > 4)
                                            <button type="button" class="more show-more">+{{ $s->employees->count() - 4 }} more</button>
                                        @endif
                                    </div>
                                </td>
                                <td class="ws-reason">{{ $s->reason ?: '—' }}</td>
                                <td class="ws-by"><strong>{{ $s->creator->name ?? '—' }}</strong><small>{{ $s->created_at?->format('d M Y, h:i A') }}</small></td>
                                <td>
                                    @if (! $isActive)
                                        <span class="ws-state off">Cancelled</span>
                                    @elseif ($upcoming)
                                        <span class="ws-state on">Active · {{ $active->count() }}</span>
                                    @else
                                        <span class="ws-state done" title="The day off has passed">Taken · {{ $active->count() }}</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($isActive)
                                        <a href="#" class="ws-icon-btn cancel-all" data-id="{{ $s->id }}" title="Cancel the whole swap"><i class="feather-x-circle"></i></a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7"><x-ui.empty-state icon="repeat" title="No week-off swaps yet" subtitle="Use “New Swap” when employees work a week-off." /></td></tr>
                        @endforelse
                        @if ($swaps->isNotEmpty())
                            <tr id="wsNoMatch" class="d-none"><td colspan="7"><x-ui.empty-state icon="search" title="No swap matches the filter" /></td></tr>
                        @endif
                    </tbody>
                </x-ui.data-table>
            </x-ui.card>
        </div>
    </div>
@endsection

@section('create-modal')
    {{-- New swap (redesigned 2026-12-03): app's small-modal header, compact fields, reason textarea, candidate list with initials + live "N selected" --}}
    <div class="modal fade-scale ws-modal" id="swapModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg ws-modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="mb-0 d-flex align-items-center gap-2">
                        <span class="ws-modal-icon"><i class="feather-repeat"></i></span>
                        <span>
                            <span class="fs-14 fw-bold d-block">New Week-off Swap</span>
                            <span class="ws-modal-sub">Give another day off to employees who worked their week-off.</span>
                        </span>
                    </h2>
                    <a href="#" class="avatar-text avatar-md bg-soft-danger close-icon" data-bs-dismiss="modal"><i class="feather-x text-danger"></i></a>
                </div>
                <div class="modal-body">
                    <form id="swapForm" autocomplete="off">
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label" for="ws_worked"><i class="feather-briefcase"></i>Week-off worked <span class="text-danger">*</span></label>
                                <input type="date" class="form-control form-control-sm" id="ws_worked" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="ws_day"><i class="feather-coffee"></i>Day off instead <span class="text-danger">*</span></label>
                                <input type="date" class="form-control form-control-sm" id="ws_day" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="ws_reason"><i class="feather-message-square"></i>Reason <span class="text-muted fw-normal">(optional)</span></label>
                                <textarea class="form-control form-control-sm" id="ws_reason" rows="2" maxlength="500" placeholder="e.g. Saturday stock audit"></textarea>
                                <div class="ws-counter"><span id="ws_reason_n">0</span>/500</div>
                            </div>
                        </div>

                        <div class="ws-list-head">
                            <div class="ws-hint" id="ws_hint"><i class="feather-info"></i><span>Pick the week-off worked to list the employees who had it off.</span></div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="ws-picked" id="ws_picked">0 selected</span>
                                <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="ws_all"><label class="form-check-label" for="ws_all">Select all</label></div>
                            </div>
                        </div>
                        <div id="ws_list">
                            <table class="table table-sm mb-0">
                                <thead><tr><th style="width:30px"></th><th>Employee</th><th>Worked that day?</th><th style="width:150px">Day off</th><th>Status</th></tr></thead>
                                <tbody id="ws_rows"><tr><td colspan="5" class="ws-empty"><i class="feather-calendar"></i>Pick the worked week-off above</td></tr></tbody>
                            </table>
                        </div>
                        <p class="ws-hint mt-2 mb-0"><i class="feather-check-square"></i><span>Employees who clocked in on the worked day are ticked. The day off can be changed per employee.</span></p>

                        <div class="d-flex gap-2 pt-3 mt-3 border-top">
                            <button type="submit" class="btn btn-primary btn-sm" id="ws_save"><i class="feather-check me-1"></i>Save Swap</button>
                            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script>
        $(function () {
            toastr.options = { closeButton: true, progressBar: true, positionClass: 'toast-top-right', timeOut: 6000 };
            const csrf = $('meta[name="csrf-token"]').attr('content');
            const modal = id => bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
            const esc = s => $('<div>').text(s ?? '').html();
            const fail = x => toastr.error(x.responseJSON?.message || (x.responseJSON?.errors ? Object.values(x.responseJSON.errors)[0][0] : 'Failed'));

            const emptyRow = (icon, text) => '<tr><td colspan="5" class="ws-empty"><i class="feather-' + icon + '"></i>' + esc(text) + '</td></tr>';
            const initials = n => String(n || '').split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA';
            const fmt = d => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) : '';
            function counted() {
                const rows = $('#ws_rows tr[data-user]'), n = rows.filter((i, tr) => $(tr).find('.pick').is(':checked')).length;
                rows.each((i, tr) => $(tr).toggleClass('is-picked', $(tr).find('.pick').is(':checked')));
                $('#ws_picked').text(n + ' selected');
                $('#ws_all').prop('checked', rows.length > 0 && n === rows.length);
            }
            function setHint(text, ok) { $('#ws_hint').toggleClass('ok', !!ok).find('span').text(text); }
            function load() {
                const worked = $('#ws_worked').val(), day = $('#ws_day').val();
                if (!worked) return;
                $('#ws_rows').html(emptyRow('loader', 'Loading…'));
                $.get("{{ route('shift.weekoff-swaps.candidates') }}", { worked_date: worked, replacement_date: day || null }, r => {
                    const rows = r.data || [];
                    setHint(rows.length + ' employee(s) had ' + fmt(worked) + ' as a week-off.', rows.length > 0);
                    $('#ws_rows').html(rows.length ? rows.map(e => '<tr data-user="' + e.user_id + '" class="' + (e.eligible ? '' : 'is-bad') + '">' +
                        '<td><input type="checkbox" class="form-check-input pick"' + (e.worked && e.eligible ? ' checked' : '') + '></td>' +
                        '<td><div class="ws-cand"><span class="av">' + esc(initials(e.name)) + '</span><div><strong>' + esc(e.name) + '</strong><small>' + esc(e.employee_id) + '</small></div></div></td>' +
                        '<td>' + (e.worked ? '<span class="ws-tag yes"><i class="feather-check"></i>Clocked in</span>' : '<span class="ws-tag no">No</span>') + '</td>' +
                        '<td><input type="date" class="form-control day" value="' + esc(day) + '"></td>' +
                        '<td>' + (e.eligible ? '<span class="ws-tag ok">OK</span>' : '<span class="ws-tag bad">' + esc(e.reason || (day ? 'Not allowed' : 'Pick the day off')) + '</span>') + '</td></tr>').join('')
                        : emptyRow('user-x', 'Nobody had this day as a week-off.'));
                    counted();
                }).fail(fail);
            }
            $('#ws_worked,#ws_day').on('change', load);
            $('#ws_all').on('change', function () { $('#ws_rows .pick').prop('checked', this.checked); counted(); });
            $('#ws_rows').on('change', '.pick', counted);
            $('#ws_reason').on('input', function () { $('#ws_reason_n').text(this.value.length); });

            $('#newBtn').on('click', e => {
                e.preventDefault();
                $('#swapForm')[0].reset(); $('#ws_reason_n').text(0); $('#ws_save').prop('disabled', false);
                setHint('Pick the week-off worked to list the employees who had it off.', false);
                $('#ws_rows').html(emptyRow('calendar', 'Pick the worked week-off above')); counted();
                modal('swapModal').show();
            });

            $('#swapForm').on('submit', function (e) {
                e.preventDefault();
                const day = $('#ws_day').val();
                const employees = $('#ws_rows tr[data-user]').filter((i, tr) => $(tr).find('.pick').is(':checked'))
                    .map((i, tr) => ({ user_id: $(tr).data('user'), replacement_date: $(tr).find('.day').val() || day })).get();
                if (!employees.length) { toastr.warning('Pick at least one employee.'); return; }
                const $btn = $('#ws_save').prop('disabled', true);
                $.ajax({ url: "{{ route('shift.weekoff-swaps.store') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': csrf },
                    data: { worked_date: $('#ws_worked').val(), replacement_date: day, reason: $.trim($('#ws_reason').val()), employees: employees },
                    success: r => { modal('swapModal').hide(); (r.skipped?.length ? toastr.warning : toastr.success)(r.message); setTimeout(() => location.reload(), 1500); },
                    error: x => { $btn.prop('disabled', false); fail(x); } });
            });

            function cancel(id, userId, text) {
                if (!confirm(text)) return;
                $.ajax({ url: "{{ url('shift/weekoff-swaps') }}/" + id + '/cancel', type: 'POST', headers: { 'X-CSRF-TOKEN': csrf },
                    data: userId ? { user_id: userId } : {},
                    success: r => { toastr.success(r.message); setTimeout(() => location.reload(), 900); }, error: fail });
            }
            /* table filters (client-side) + "+N more" employees */
            function filterSwaps() {
                const q = $('#wsSearch').val().toLowerCase().trim(), st = $('#wsState').val(), when = $('#wsWhen').val();
                let n = 0;
                $('.ws-row').each(function () {
                    const r = $(this);
                    const ok = (!q || String(r.attr('data-search')).includes(q)) && (!st || r.attr('data-state') === st) && (!when || r.attr('data-when') === when);
                    r.toggleClass('d-none', !ok);
                    if (ok) r.find('.row-no').text(++n);
                });
                $('#wsNoMatch').toggleClass('d-none', n > 0);
            }
            $('#wsSearch').on('input', filterSwaps);
            $('#wsState,#wsWhen').on('change', filterSwaps);
            $(document).on('click', '.show-more', function () {
                $(this).closest('.ws-emp').find('.chip.extra').removeClass('d-none');
                $(this).remove();
            });

            $(document).on('click', '.cancel-all', function (e) { e.preventDefault(); cancel($(this).data('id'), null, 'Cancel this swap for everyone? Their shift comes back on the day off.'); });
            $(document).on('click', '.cancel-one', function () { cancel($(this).data('id'), $(this).data('user'), 'Cancel the swap for ' + $(this).data('name') + '?'); });
        });
    </script>
@endsection
