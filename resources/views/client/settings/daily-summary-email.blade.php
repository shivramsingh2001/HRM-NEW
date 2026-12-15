@extends('client.layout.master')

@section('style')
    <style>
        .policy-container { max-width: 860px; margin: 0 auto; }
        .policy-card { background:#fff; border:1px solid #edf2f7; border-radius:16px; overflow:hidden; margin-bottom:24px; }
        .policy-header { padding:20px 24px; border-bottom:1px solid #edf2f7; background:#fafbfc; display:flex; justify-content:space-between; align-items:flex-start; gap:12px; }
        .policy-header h5 { margin:0; font-size:16px; font-weight:600; color:#1e293b; }
        .policy-header p { margin:4px 0 0; font-size:12px; color:#64748b; }
        .policy-body { padding:24px; }
        .policy-body .form-text { font-size:12px; color:#64748b; }
        .status-line { display:flex; gap:16px; flex-wrap:wrap; }
        .status-line .box { background:#f8fafc; border-radius:10px; padding:12px 16px; min-width:170px; flex:1; }
        .status-line .box .n { font-size:15px; font-weight:600; color:#1e293b; }
        .status-line .box .l { font-size:12px; color:#64748b; }
        .chip { display:inline-block; background:#EFF6FF; color:#0B5ED7; font-size:12px; padding:3px 10px; border-radius:999px; margin:0 6px 6px 0; }
        .dse-badge { font-size:11px; font-weight:600; padding:3px 8px; border-radius:6px; }
        .dse-sent { background:#dcfce7; color:#15803d; }
        .dse-partial { background:#fef3c7; color:#b45309; }
        .dse-failed { background:#fee2e2; color:#b91c1c; }
        .dse-skipped { background:#f1f5f9; color:#475569; }
        .dse-requested, .dse-sending { background:#EFF6FF; color:#0B5ED7; }
        .history-table td, .history-table th { font-size:12.5px; vertical-align:top; }
    </style>
@endsection

@section('content-area')
<x-ui.page-header title="Daily Summary Email" back />
<div class="page-content"><div class="container-fluid">

    @if (session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if (session('error')) <div class="alert alert-warning">{{ session('error') }}</div> @endif
    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">
            @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
        </ul></div>
    @endif

    <div class="policy-container">

        {{-- Status --}}
        <div class="policy-card">
            <div class="policy-header">
                <div>
                    <h5>Daily attendance summary</h5>
                    <p>Every morning, an email with this month's attendance up to today — total employees, present, half day,
                        on leave, week off, holiday and absent for each day, with today's counts as cards on top.</p>
                </div>
                <a href="{{ route('settings.daily-summary-email.preview') }}" target="_blank" class="btn btn-sm btn-outline-primary text-nowrap">
                    <i class="feather-eye me-1"></i> Preview
                </a>
            </div>
            <div class="policy-body">
                @if ($blockedReason && $blockedReason !== 'disabled by company')
                    <div class="alert alert-warning mb-3">
                        The email is currently <strong>{{ $blockedReason }}</strong>. Contact support to turn it back on.
                    </div>
                @endif
                <div class="status-line">
                    <div class="box">
                        <div class="n">
                            @if ($blockedReason)
                                <span class="text-danger">Off</span>
                            @else
                                <span class="text-success">On</span>
                            @endif
                        </div>
                        <div class="l">status</div>
                    </div>
                    <div class="box">
                        <div class="n">{{ $blockedReason ? '—' : $nextSendAt->format('d M Y, h:i A') }}</div>
                        <div class="l">next email ({{ $tenant->timezone ?: config('app.timezone') }})</div>
                    </div>
                    <div class="box">
                        <div class="n">{{ count($recipients) }}</div>
                        <div class="l">recipient{{ count($recipients) === 1 ? '' : 's' }}</div>
                    </div>
                </div>
                <div class="mt-3">
                    @forelse ($recipients as $r)
                        <span class="chip">{{ $r }}</span>
                    @empty
                        <span class="form-text text-danger">No valid recipient — add your company email in company settings or an extra recipient below.</span>
                    @endforelse
                </div>
                <div class="form-text mt-1">
                    Sent from {{ config('mail.from.address') }} as "{{ $tenant->company_name }} via {{ config('mail.from.name') }}".
                    Replies go to {{ $tenant->email ?: 'your company email' }}.
                </div>
            </div>
        </div>

        {{-- Settings --}}
        <div class="policy-card">
            <div class="policy-header">
                <div>
                    <h5>Settings</h5>
                    <p>Who gets the email, when, and what it includes.</p>
                </div>
            </div>
            <div class="policy-body">
                <form action="{{ route('settings.daily-summary-email.update') }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="dse-enabled" name="enabled" value="1"
                               @checked(old('enabled', $settings['enabled']))>
                        <label class="form-check-label fw-semibold" for="dse-enabled">Send the daily summary email</label>
                    </div>

                    <div class="mb-3">
                        <label for="dse-time" class="form-label">Send time</label>
                        <input type="time" class="form-control" style="max-width:180px" id="dse-time" name="send_time" step="900"
                               value="{{ old('send_time', $settings['send_time']) }}" required>
                        <div class="form-text">Company time ({{ $tenant->timezone ?: config('app.timezone') }}). The email covers the 1st of the month up to today (today so far) and arrives within 15 minutes of this time.</div>
                    </div>

                    <div class="mb-3">
                        <label for="dse-extra" class="form-label">Extra recipients</label>
                        <textarea class="form-control" id="dse-extra" name="extra_recipients_text" rows="3"
                                  placeholder="owner@company.com&#10;manager@company.com">{{ old('extra_recipients_text', implode("\n", $settings['extra_recipients'])) }}</textarea>
                        <div class="form-text">Up to {{ $maxExtra }} emails, one per line (or separated by commas). The company email {{ $tenant->email ? '('.$tenant->email.')' : '' }} always gets it.</div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="dse-adminhr" name="include_admin_hr" value="1"
                               @checked(old('include_admin_hr', $settings['include_admin_hr']))>
                        <label class="form-check-label" for="dse-adminhr">Also send to every active Admin and HR user</label>
                    </div>

                    <label class="form-label mt-2">Include in the email</label>
                    {{-- HIDDEN (2026-12-15): absent list + exceptions are not shown in the email any more.
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="dse-absent" name="include_absent_list" value="1"
                               @checked(old('include_absent_list', $settings['include_absent_list']))>
                        <label class="form-check-label" for="dse-absent">Absent employees of the latest day (up to 50 names)</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="dse-exc" name="include_exceptions" value="1"
                               @checked(old('include_exceptions', $settings['include_exceptions']))>
                        <label class="form-check-label" for="dse-exc">Late arrivals, early leaving and missed clock-outs</label>
                    </div>
                    END HIDDEN --}}
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="dse-branch" name="include_branches" value="1"
                               @checked(old('include_branches', $settings['include_branches']))>
                        <label class="form-check-label" for="dse-branch">Branch-wise counts (only when you have 2 or more branches)</label>
                    </div>

                    <button type="submit" class="btn btn-primary">Save Settings</button>
                </form>
            </div>
        </div>

        {{-- Test email --}}
        <div class="policy-card">
            <div class="policy-header">
                <div>
                    <h5>Send a test email</h5>
                    <p>Sends this month's summary (up to now) right now to one address, with your current settings. Does not affect the daily email.</p>
                </div>
            </div>
            <div class="policy-body">
                <form action="{{ route('settings.daily-summary-email.test') }}" method="POST" class="d-flex gap-2 flex-wrap">
                    @csrf
                    <input type="email" class="form-control" style="max-width:320px" name="test_email" required
                           value="{{ old('test_email', auth()->user()->email) }}">
                    <button type="submit" class="btn btn-outline-primary"><i class="feather-send me-1"></i> Send test</button>
                </form>
            </div>
        </div>

        {{-- History --}}
        <div class="policy-card">
            <div class="policy-header">
                <div>
                    <h5>Send history</h5>
                    <p>The last {{ $history->count() ?: 30 }} emails, newest first.</p>
                </div>
            </div>
            <div class="policy-body p-0">
                @if ($history->isEmpty())
                    <div class="p-4 form-text">No emails sent yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 history-table">
                            <thead>
                                <tr>
                                    <th class="ps-4">When</th>
                                    <th>Covers</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th class="pe-4">Recipients / note</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($history as $h)
                                    @php $covered = \Carbon\Carbon::parse($h->summary_date); @endphp
                                    <tr>
                                        <td class="ps-4 text-nowrap">{{ \Carbon\Carbon::parse($h->sent_at ?? $h->updated_at)->timezone($tenant->timezone ?: config('app.timezone'))->format('d M Y, h:i A') }}</td>
                                        <td class="text-nowrap">{{ $covered->copy()->startOfMonth()->format('d M') }} – {{ $covered->format('d M Y') }}</td>
                                        <td>{{ ucfirst($h->trigger === 'schedule' ? 'daily' : $h->trigger) }}</td>
                                        <td><span class="dse-badge dse-{{ $h->status }}">{{ ucfirst($h->status) }}</span></td>
                                        <td class="pe-4">
                                            @if ($h->recipients)
                                                <div>{{ implode(', ', $h->recipients) }}</div>
                                            @endif
                                            @if ($h->error)
                                                <div class="text-muted small" style="white-space:pre-line;">{{ \Illuminate\Support\Str::limit($h->error, 300) }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div></div>
@endsection
