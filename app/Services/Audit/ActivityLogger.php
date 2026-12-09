<?php

namespace App\Services\Audit;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit log Phase 4 — activity log (#3): who VIEWED or EXPORTED what.
 *
 * Called by App\Http\Middleware\LogActivity after the response was sent. Writes one
 * activity_logs row for:
 *   - web: every full page (GET, HTML, not AJAX)            → view
 *   - any GET that returns a file / route name says export  → export | download | print
 *   - API: GET detail endpoints (a route parameter) and payslip / export / download → view | export | download
 * AJAX data calls, polling, notifications, assets and failed responses are skipped.
 *
 * Only when config('audit.activity_enabled') AND the company switched it on
 * (tenants.activity_log_enabled — Settings → Audit Log). Best-effort: never breaks a page.
 */
class ActivityLogger
{
    /** Route names (substring) never logged — background calls, not something a person looked at. */
    private const SKIP = ['notification', 'poll', 'heartbeat', '/ping', '.ping', 'unread', 'select2', 'lang', 'maintenance', 'location-track', 'tracking-point'];

    private static ?bool $tableExists = null;

    public function enabledFor(?int $tenantId): bool
    {
        if (! $tenantId || ! config('audit.activity_enabled') || ! $this->tableExists()) {
            return false;
        }

        return Cache::remember("activity_log_enabled:{$tenantId}", 300,
            fn () => (bool) DB::table('tenants')->where('id', $tenantId)->value('activity_log_enabled'));
    }

    /** The company's own switch, whatever the platform setting. */
    public function companySwitch(int $tenantId): bool
    {
        return $this->tableExists() && (bool) DB::table('tenants')->where('id', $tenantId)->value('activity_log_enabled');
    }

    /** Company switch (Settings → Audit Log). Saved through the Tenant model, so the switch itself is in the audit log. */
    public function setEnabled(int $tenantId, bool $on): void
    {
        \App\Models\Tenant::find($tenantId)?->forceFill(['activity_log_enabled' => $on])->save();
        Cache::forget("activity_log_enabled:{$tenantId}");
    }

    /** view | export | download | print, or null = don't log. */
    public function classify(Request $request, Response $response): ?string
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            return null;
        }
        $route = $request->route();
        $name = (string) ($route?->getName() ?? '');
        $uri = '/'.ltrim($request->path(), '/');
        foreach (self::SKIP as $s) {
            if (str_contains($name, $s) || str_contains($uri, $s)) {
                return null;
            }
        }

        $disposition = (string) $response->headers->get('Content-Disposition', '');
        $isFile = $response instanceof BinaryFileResponse || $response instanceof StreamedResponse || str_contains($disposition, 'attachment');
        $hay = strtolower($name.' '.$uri);
        if ($isFile || preg_match('/export|download|print|pdf|csv|excel/', $hay)) {
            if (str_contains($hay, 'print')) {
                return 'print';
            }

            return str_contains($hay, 'export') || str_contains($hay, 'report') ? 'export' : ($isFile ? 'download' : 'export');
        }

        if ($request->is('api/*')) {
            $hasParam = $route && $route->parameters() !== [];

            return ($hasParam || str_contains($hay, 'payslip') || str_contains($hay, 'detail')) ? 'view' : null;
        }

        $html = str_contains((string) $response->headers->get('Content-Type', ''), 'text/html');

        return ($html && ! $request->ajax() && ! $request->expectsJson() && $name !== '') ? 'view' : null;
    }

    public function record(Request $request, Response $response): void
    {
        try {
            $user = Auth::user();
            $tenantId = $user?->tenant_id ? (int) $user->tenant_id : null;
            if (! $user || ! $this->enabledFor($tenantId)) {
                return;
            }
            $action = $this->classify($request, $response);
            if ($action === null) {
                return;
            }
            [$subject, $entityType, $entityId] = $this->target($request, $tenantId);
            $filters = collect($request->query())->except(['page', '_token', '_', 'draw', 'tenant_id'])->all();
            $imp = $request->hasSession() ? $request->session()->get('impersonation') : null;

            DB::table('activity_logs')->insert([
                'tenant_id' => $tenantId,
                'user_id' => (int) $user->id,
                'impersonating_super_admin_id' => is_array($imp) && ! empty($imp['by']) ? (int) $imp['by'] : null,
                'action' => $action,
                'route_name' => Str::limit((string) ($request->route()?->getName() ?? ''), 150, '') ?: null,
                'url' => Str::limit('/'.ltrim($request->path(), '/'), 500, ''),
                'subject_user_id' => $subject,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'filters' => $filters ? Str::limit((string) json_encode($filters, JSON_UNESCAPED_UNICODE), 2000, '') : null,
                'source' => $request->is('api/*') ? 'api' : 'web',
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // never break the page
        }
    }

    /** Delete rows older than $days. @return int rows deleted */
    public function prune(int $days): int
    {
        if (! $this->tableExists()) {
            return 0;
        }
        $cutoff = now()->subDays(max(1, $days));
        $total = 0;
        do {
            $n = DB::table('activity_logs')->where('created_at', '<', $cutoff)->limit(5000)->delete();
            $total += $n;
        } while ($n > 0);

        return $total;
    }

    /**
     * Whose data / which record: an employee id in the route (encrypted or plain) on an
     * employee / profile / payslip page, or ?user_id= / ?employee_id= on reports.
     *
     * @return array{0:?int, 1:?string, 2:?int}
     */
    private function target(Request $request, int $tenantId): array
    {
        $route = $request->route();
        $name = (string) ($route?->getName() ?? '');
        $id = null;
        foreach (($route?->parameters() ?? []) as $value) {
            $id = $this->plainId($value);
            if ($id !== null) {
                break;
            }
        }
        $isPersonPage = (bool) preg_match('/employee|user|team|profile|payslip|staff|member/', $name.' '.$request->path());
        $subject = $isPersonPage ? $id : null;
        foreach (['user_id', 'employee_id', 'employee'] as $q) {
            if ($subject === null && is_numeric($request->query($q))) {
                $subject = (int) $request->query($q);
            }
        }
        if ($subject !== null && ! DB::table('users')->where('id', $subject)->where('tenant_id', $tenantId)->exists()) {
            $subject = null; // not an employee of this company (e.g. a payslip id) — keep it as the record id only
        }
        $entityType = $name !== '' ? Str::limit(Str::beforeLast($name, '.'), 100, '') : null;

        return [$subject, $entityType, $id];
    }

    private function plainId(mixed $value): ?int
    {
        if (is_object($value) && method_exists($value, 'getKey')) {
            return is_numeric($value->getKey()) ? (int) $value->getKey() : null;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }
        if (is_string($value) && strlen($value) > 40) {
            try {
                $plain = decrypt($value);

                return is_numeric($plain) ? (int) $plain : null;
            } catch (\Throwable) {
                return null; // not an encrypted id
            }
        }

        return null;
    }

    private function tableExists(): bool
    {
        return self::$tableExists ??= Schema::hasTable('activity_logs');
    }
}
