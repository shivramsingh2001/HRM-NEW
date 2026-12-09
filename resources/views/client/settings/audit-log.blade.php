@extends('client.layout.master')

{{-- Settings → Audit Log (audit log plan Phase 3, 2026-12-09): who changed what, when, before → after. Admin + HR, read-only. --}}

@section('style')
    <style>
        .al-table th, .al-table td { font-size: 12px; padding: 8px 10px; vertical-align: middle; }
        .al-table .sub { font-size: 11px; color: #64748b; }
        .al-table .al-summary { max-width: 360px; white-space: normal; color: #0f172a; }
        .al-chip { display: inline-block; font-size: 10.5px; font-weight: 600; padding: 2px 8px; border-radius: 10px; background: #EFF6FF; color: #0D6EFD; white-space: nowrap; }
        .al-ev { display: inline-block; font-size: 10.5px; font-weight: 600; padding: 2px 8px; border-radius: 10px; white-space: nowrap; }
        .al-ev-created { background: #dcfce7; color: #15803d; }
        .al-ev-updated { background: #EFF6FF; color: #0D6EFD; }
        .al-ev-deleted { background: #fee2e2; color: #b91c1c; }
        .al-ev-restored { background: #fef9c3; color: #a16207; }
        .al-ev-other { background: #f1f5f9; color: #475569; }
        .al-src { font-size: 10px; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
        .al-view { width: 28px; height: 28px; }

        .al-meta { display: grid; grid-template-columns: 110px 1fr; gap: 6px 12px; font-size: 12px; margin-bottom: 14px; }
        .al-meta dt { color: #64748b; font-weight: 500; }
        .al-meta dd { margin: 0; color: #0f172a; word-break: break-word; }
        .al-diff { width: 100%; font-size: 12px; border-collapse: collapse; }
        .al-diff th { background: #f8fafc; color: #475569; font-weight: 600; padding: 7px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        .al-diff td { padding: 7px 8px; border-bottom: 1px solid #f1f5f9; vertical-align: top; word-break: break-word; }
        .al-diff .old { color: #b91c1c; background: #fff7f7; }
        .al-diff .new { color: #15803d; background: #f6fef9; }
    </style>
@endsection

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Audit Log" :crumbs="[['label' => 'Settings']]">
        <x-slot:actions>
            <a href="{{ route('settings.audit-log.export', request()->query()) }}" class="btn btn-sm btn-primary">
                <i class="feather-download me-1"></i> Export CSV
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body" style="padding: 20px !important;">
        <div class="row g-2 mb-2">
            <div class="col-6 col-md-3"><x-ui.stat-card icon="list" label="Entries" value="{{ number_format((int) $stats->total) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="edit-3" label="Data changes" value="{{ number_format((int) $stats->changes) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="users" label="Employees affected" value="{{ number_format((int) $stats->employees) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="user-check" label="Changed by (people)" value="{{ number_format((int) $stats->actors) }}" /></div>
        </div>

        @if (session('success'))
            <div class="alert alert-success py-2" style="font-size:12px;">{{ session('success') }}</div>
        @endif

        <div class="card mb-2">
            <div class="card-body py-2 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div style="font-size:12px;">
                    <strong><i class="feather-eye me-1 icon-primary"></i> Record views &amp; exports</strong>
                    <span class="text-muted">— who opened an employee's profile, payslip or a report, and who exported / downloaded / printed what. Kept {{ $activity['days'] }} days, then deleted automatically. See it with Source → "Activity (views &amp; exports)".</span>
                    @unless ($activity['platform'])
                        <div class="text-danger mt-1">Switched off for the whole platform (ACTIVITY_LOG_ENABLED) — nothing is recorded even when on here.</div>
                    @endunless
                </div>
                <form method="POST" action="{{ route('settings.audit-log.activity') }}" class="d-flex align-items-center gap-2 m-0">
                    @csrf
                    <input type="hidden" name="enabled" value="{{ $activity['on'] ? 0 : 1 }}">
                    <span class="badge {{ $activity['on'] ? 'bg-soft-success text-success' : 'bg-soft-secondary text-secondary' }}">{{ $activity['on'] ? 'On' : 'Off' }}</span>
                    <button type="submit" class="btn btn-sm {{ $activity['on'] ? 'btn-outline-danger' : 'btn-primary' }}">{{ $activity['on'] ? 'Turn off' : 'Turn on' }}</button>
                </form>
            </div>
        </div>

        <x-ui.filter-card title="Filter Audit Log" :clear-url="request()->query() ? route('settings.audit-log.index') : null">
            <form action="{{ route('settings.audit-log.index') }}" method="GET" id="alFilter">
                <div class="filter-row">
                    <div class="filter-item fi-date">
                        <input type="date" name="start_date" value="{{ $filters['start'] }}" class="form-control-sm-custom al-auto" aria-label="From date">
                    </div>
                    <span class="date-sep">to</span>
                    <div class="filter-item fi-date">
                        <input type="date" name="end_date" value="{{ $filters['end'] }}" class="form-control-sm-custom al-auto" aria-label="To date">
                    </div>
                    <div class="filter-item">
                        <select name="source" class="form-control-sm-custom al-auto" aria-label="Source">
                            <option value="">-- All Sources --</option>
                            @foreach ($sources as $k => $label)
                                <option value="{{ $k }}" @selected($filters['source'] === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="module" class="form-control-sm-custom al-auto" aria-label="Module">
                            <option value="">-- All Modules --</option>
                            @foreach ($modules as $k => $label)
                                <option value="{{ $k }}" @selected($filters['module'] === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="event" class="form-control-sm-custom al-auto" aria-label="Event">
                            <option value="">-- All Events --</option>
                            @foreach ($events as $k => $label)
                                <option value="{{ $k }}" @selected($filters['event'] === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="user_id" class="form-control-sm-custom al-auto" aria-label="Employee">
                            <option value="">-- Any Employee --</option>
                            @foreach ($people as $p)
                                <option value="{{ $p->id }}" @selected($filters['user_id'] === $p->id)>{{ $p->name }}{{ $p->employee_id ? ' (' . $p->employee_id . ')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item">
                        <select name="actor_id" class="form-control-sm-custom al-auto" aria-label="Changed by">
                            <option value="">-- Changed by anyone --</option>
                            @foreach ($people->whereIn('role', ['admin', 'hr', 'manager']) as $p)
                                <option value="{{ $p->id }}" @selected($filters['actor_id'] === $p->id)>{{ $p->name }} ({{ ucfirst($p->role) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-item fi-search">
                        <input type="text" name="search" id="alSearch" value="{{ $filters['search'] }}" class="form-control-sm-custom" placeholder="Search field, value, name / ID" aria-label="Search" autocomplete="off">
                    </div>
                    <div class="filter-item fi-btn"><a href="{{ route('settings.audit-log.index') }}" class="btn-sm-custom-outline" title="Reset filters" aria-label="Reset filters"><i class="feather-refresh-cw"></i></a></div>
                </div>
            </form>
        </x-ui.filter-card>

        <div class="card stretch stretch-full">
            <div class="card-body p-0">
                <x-ui.data-table class="al-table">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:56px;">Sr. No.</th>
                            <th>When</th>
                            <th>Module</th>
                            <th>Event</th>
                            <th>Employee</th>
                            <th>What changed</th>
                            <th>Changed By</th>
                            <th>Via</th>
                            <th class="text-center" style="width:1%;">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php
                                $detail = [
                                    'when' => $r['at']->format('d M Y, h:i:s A'), 'source' => $sources[$r['src']] ?? $r['src'],
                                    'module' => $r['module_label'], 'event' => $r['event_label'], 'employee' => $r['subject'],
                                    'actor' => $r['actor'], 'record' => $r['record'], 'channel' => $r['channel'], 'ip' => $r['ip'],
                                    'reason' => $r['reason'], 'summary' => $r['summary'], 'changes' => $r['changes'],
                                ];
                            @endphp
                            <tr>
                                <td class="text-center text-muted">{{ $page->firstItem() + $loop->index }}</td>
                                <td class="text-nowrap">{{ $r['at']->format('d M Y') }}<div class="sub">{{ $r['at']->format('h:i:s A') }}</div></td>
                                <td><span class="al-chip">{{ $r['module_label'] }}</span><div class="al-src mt-1">{{ $sources[$r['src']] ?? $r['src'] }}</div></td>
                                <td><span class="al-ev al-ev-{{ $r['event'] }}">{{ $r['event_label'] }}</span></td>
                                <td>{{ $r['subject'] ?? '—' }}</td>
                                <td class="al-summary">{{ $r['summary'] }}@if ($r['reason'])<div class="sub">{{ \Illuminate\Support\Str::limit($r['reason'], 80) }}</div>@endif</td>
                                <td>{{ $r['actor'] }}</td>
                                <td class="text-nowrap">{{ $r['channel'] }}</td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-light btn-sm al-view p-0" title="View before / after" aria-label="View before / after"
                                        data-row='@json($detail)'>
                                        <i class="feather-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><x-ui.empty-state icon="shield" title="No audit entries" subtitle="Nothing was recorded for these filters. Try a wider date range." /></td></tr>
                        @endforelse
                    </tbody>
                </x-ui.data-table>
            </div>
            <x-ui.pagination-footer :paginator="$page" label="entries" />
        </div>
    </div>
@endsection

@section('create-modal')
    <x-ui.drawer id="alDrawer" title="Change details" subtitle="Before → after for this entry" width="560px">
        <dl class="al-meta" id="alMeta"></dl>
        <table class="al-diff">
            <thead><tr><th style="width:30%">Field</th><th>Before</th><th>After</th></tr></thead>
            <tbody id="alDiff"></tbody>
        </table>
        <p class="text-muted mt-3 mb-0" style="font-size:11px;">Passwords and tokens are never stored. Bank account, Aadhaar, PAN and passport numbers show only their last 4 digits.</p>
    </x-ui.drawer>
@endsection

@section('script-area')
    <script>
        (function () {
            const form = document.getElementById('alFilter');
            form.querySelectorAll('.al-auto').forEach(el => el.addEventListener('change', () => form.submit()));
            let t;
            document.getElementById('alSearch').addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => form.submit(), 600); });

            const esc = s => String(s ?? '—').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const drawer = new bootstrap.Offcanvas(document.getElementById('alDrawer'));
            document.querySelectorAll('.al-view').forEach(btn => btn.addEventListener('click', () => {
                const r = JSON.parse(btn.dataset.row);
                const meta = [['When', r.when], ['Source', r.source], ['Module', r.module], ['Event', r.event], ['Employee', r.employee],
                    ['Changed by', r.actor], ['Record', r.record], ['Via', r.channel], ['IP', r.ip], ['Reason', r.reason]]
                    .filter(([, v]) => v !== null && v !== '');
                document.getElementById('alMeta').innerHTML = meta.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('');
                document.getElementById('alDiff').innerHTML = r.changes.length
                    ? r.changes.map(c => `<tr><td>${esc(c.label)}</td><td class="old">${esc(c.old)}</td><td class="new">${esc(c.new)}</td></tr>`).join('')
                    : `<tr><td colspan="3" class="text-muted">${esc(r.summary)} — no field values recorded.</td></tr>`;
                drawer.show();
            }));
        })();
    </script>
@endsection
