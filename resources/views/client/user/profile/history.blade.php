{{-- Employee 360 — change history (EmployeeProfileController::tabHistory → App\Services\Audit\AuditLogQuery / AuditLogPresenter) --}}
<div class="d-flex align-items-center justify-content-between mb-2">
    <h5 class="section-title mb-0"><i class="feather-git-commit"></i> Change history</h5>
    @if ($auditUrl)
        <a href="{{ $auditUrl }}" class="btn btn-sm btn-light" style="font-size:11.5px;"><i class="feather-external-link me-1"></i> Open in Audit Log</a>
    @endif
</div>
<p class="p360-note">Every change to this employee's data in the last 12 months — who changed it, when, and before → after (latest 50).</p>
@if ($changes->isEmpty())
    <p class="p360-note">No changes recorded yet — changes are recorded from the day the audit log was switched on.</p>
@else
    <table class="p360-table">
        <thead><tr><th>When</th><th>What changed</th><th>By</th></tr></thead>
        <tbody>
            @foreach ($changes as $c)
                <tr>
                    <td style="white-space:nowrap">{{ $c['at']->format('d M Y, h:i A') }}<div style="font-size:11px;color:#64748b">{{ $c['channel'] }}</div></td>
                    <td>
                        <span class="p360-chip">{{ $c['module_label'] }}</span>
                        <span class="p360-chip muted">{{ $c['event_label'] }}</span>
                        @if (count($c['changes']) && $c['event'] === 'updated')
                            <ul class="mb-0 mt-1 ps-3" style="font-size:12px;">
                                @foreach ($c['changes'] as $d)
                                    <li><strong>{{ $d['label'] }}:</strong> <span style="color:#b91c1c">{{ $d['old'] }}</span> → <span style="color:#15803d">{{ $d['new'] }}</span></li>
                                @endforeach
                            </ul>
                        @else
                            <div class="mt-1">{{ $c['summary'] }}</div>
                        @endif
                    </td>
                    <td>{{ $c['actor'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h5 class="section-title mt-4"><i class="feather-eye"></i> Who viewed / exported this employee's data</h5>
@if (! $activityOn && $viewed->isEmpty())
    <p class="p360-note">Not recorded — turn on "Record views &amp; exports" in Settings → Audit Log.</p>
@elseif ($viewed->isEmpty())
    <p class="p360-note">Nobody has opened or exported this employee's data in the last {{ (int) config('audit.activity_retention_days') }} days.</p>
@else
    <table class="p360-table">
        <thead><tr><th>When</th><th>What</th><th>By</th></tr></thead>
        <tbody>
            @foreach ($viewed as $v)
                <tr>
                    <td style="white-space:nowrap">{{ $v['at']->format('d M Y, h:i A') }}<div style="font-size:11px;color:#64748b">{{ $v['channel'] }}</div></td>
                    <td>{{ $v['summary'] }}</td>
                    <td>{{ $v['actor'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
