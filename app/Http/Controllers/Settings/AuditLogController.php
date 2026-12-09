<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Audit\ActivityLogger;
use App\Services\Audit\AuditLogPresenter;
use App\Services\Audit\AuditLogQuery;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Settings → Audit Log (audit log plan Phase 3, 2026-12-09). Admin + HR only
 * (route middleware), always the signed-in user's company. Read-only: who
 * changed what, when, before → after, across audit_logs + attendance / shift /
 * payroll logs (App\Services\Audit\AuditLogQuery).
 */
class AuditLogController extends Controller
{
    public function __construct(private AuditLogQuery $logs, private AuditLogPresenter $presenter, private ActivityLogger $activity) {}

    public function index(Request $request): View
    {
        $tenantId = (int) Auth::user()->tenant_id;
        $f = $this->logs->filters($request, $tenantId);
        $page = $this->logs->query($f)->paginate(AuditLogQuery::PER_PAGE)->withQueryString();

        return view('client.settings.audit-log', [
            'page' => $page,
            'rows' => $this->presenter->present($page->items(), $tenantId),
            'stats' => $this->logs->stats($f),
            'filters' => $f,
            'people' => $this->logs->people($tenantId),
            'modules' => collect($this->logs->modules($tenantId))
                ->mapWithKeys(fn ($m) => [$m => AuditLogPresenter::MODULE_LABELS[$m] ?? \Illuminate\Support\Str::headline($m)])->sort()->all(),
            'sources' => AuditLogQuery::SOURCES,
            'events' => AuditLogQuery::EVENTS,
            'activity' => [
                'platform' => (bool) config('audit.activity_enabled'),
                'on' => $this->activity->companySwitch($tenantId),
                'days' => (int) config('audit.activity_retention_days'),
            ],
        ]);
    }

    /** Company switch: record who views / exports what (activity log, auto-deleted after the retention period). */
    public function toggleActivity(Request $request): RedirectResponse
    {
        $on = $request->boolean('enabled');
        $this->activity->setEnabled((int) Auth::user()->tenant_id, $on);

        return back()->with('success', $on
            ? 'Views & exports will be recorded from now on (kept '.(int) config('audit.activity_retention_days').' days).'
            : 'Views & exports are no longer recorded. Entries already recorded stay until they expire.');
    }

    public function export(Request $request): StreamedResponse
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        $f = $this->logs->filters($request, $tenantId);
        app(AuditLogger::class)->record('tenant_user', (int) $user->id, $tenantId, 'audit_log.exported', null, null, [], array_filter($f));

        return response()->streamDownload(function () use ($f, $tenantId) {
            $out = fopen('php://output', 'w');
            $safe = fn (array $cells) => array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $cells); // no spreadsheet formulas
            fputcsv($out, ['When', 'Source', 'Module', 'Event', 'Employee', 'Changed By', 'Record', 'Summary', 'All changes (before → after)', 'Reason', 'Via', 'IP']);
            foreach ($this->logs->query($f)->cursor()->chunk(200) as $chunk) {
                foreach ($this->presenter->present($chunk, $tenantId) as $r) {
                    fputcsv($out, $safe([
                        $r['at']->format('Y-m-d H:i:s'), AuditLogQuery::SOURCES[$r['src']] ?? $r['src'], $r['module_label'], $r['event_label'],
                        $r['subject'] ?? '', $r['actor'], $r['record'], $r['summary'],
                        collect($r['changes'])->map(fn ($c) => $c['label'].': '.$c['old'].' → '.$c['new'])->implode('; '),
                        $r['reason'] ?? '', $r['channel'], $r['ip'] ?? '',
                    ]));
                }
            }
            fclose($out);
        }, 'audit-log-'.$f['start'].'-to-'.$f['end'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
