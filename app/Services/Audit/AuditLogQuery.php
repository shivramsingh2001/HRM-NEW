<?php

namespace App\Services\Audit;

use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Audit log Phase 3 — one searchable list over every history table of a company
 * (Settings → Audit Log, Employee 360 → Change history, CSV export).
 *
 * Reads, without copying, four tables mapped to one row shape:
 *   change     → audit_logs          (Auditable trait, AuditLogger::record, logins …)
 *   attendance → attendance_logs     (punches, manual / HR edits, policy re-calculations)
 *   shift      → shift_change_logs   (roster edits, swaps, requests, rotations)
 *   payroll    → payroll_audit_logs  (salary structures, payslips, bonuses …)
 *
 * Row shape: src, id, created_at, actor_type, actor_user_id (the tenant user to show),
 * subject_user_id (the employee), action ("module.event"), entity_type, entity_id,
 * old_values / new_values (JSON text), reason, channel, ip, batch_id
 * + actor_name / actor_role / subject_name / subject_code from users.
 *
 * Every branch is filtered by tenant_id and the date range before the UNION.
 */
class AuditLogQuery
{
    public const PER_PAGE = 25;

    public const MAX_DAYS = 366;

    public const SOURCES = ['change' => 'Changes', 'attendance' => 'Attendance', 'shift' => 'Shift', 'payroll' => 'Payroll', 'activity' => 'Activity (views & exports)'];

    public const EVENTS = ['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored', 'other' => 'Other actions'];

    /** @return array{tenant_id:int, start:string, end:string, source:string, module:string, event:string, actor_id:?int, user_id:?int, search:string} */
    public function filters(Request $request, int $tenantId): array
    {
        $date = function ($v, Carbon $default): Carbon {
            try {
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::parse($v) : $default;
            } catch (\Throwable) {
                return $default;
            }
        };
        $end = $date($request->query('end_date'), today());
        $start = $date($request->query('start_date'), $end->copy()->subDays(29));
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            $start = $end->copy()->subDays(self::MAX_DAYS);
        }
        $module = (string) $request->query('module', '');

        return [
            'tenant_id' => $tenantId,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'source' => array_key_exists((string) $request->query('source'), self::SOURCES) ? (string) $request->query('source') : '',
            'module' => preg_match('/^[a-z0-9_]{1,50}$/', $module) ? $module : '',
            'event' => array_key_exists((string) $request->query('event'), self::EVENTS) ? (string) $request->query('event') : '',
            'actor_id' => $request->filled('actor_id') ? (int) $request->query('actor_id') : null,
            'user_id' => $request->filled('user_id') ? (int) $request->query('user_id') : null,
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
        ];
    }

    /** Filtered rows, newest first (paginate / cursor it). */
    public function query(array $f): Builder
    {
        $q = DB::query()->fromSub($this->union($f), 's')
            ->leftJoin('users as au', 'au.id', '=', 's.actor_user_id')
            ->leftJoin('users as su', 'su.id', '=', 's.subject_user_id')
            ->select('s.*', 'au.name as actor_name', 'au.role as actor_role', 'su.name as subject_name', 'su.employee_id as subject_code');

        if ($f['module'] !== '') {
            $q->whereRaw("SUBSTRING_INDEX(s.action, '.', 1) = ?", [$f['module']]);
        }
        if ($f['event'] === 'other') {
            $q->whereRaw("SUBSTRING_INDEX(s.action, '.', -1) NOT IN ('created', 'updated', 'deleted', 'restored')");
        } elseif ($f['event'] !== '') {
            $q->whereRaw("SUBSTRING_INDEX(s.action, '.', -1) = ?", [$f['event']]);
        }
        if ($f['actor_id']) {
            $q->where('s.actor_user_id', $f['actor_id']);
        }
        if ($f['user_id']) {
            $q->where('s.subject_user_id', $f['user_id']);
        }
        app(\App\Services\Company\CompanyAccess::class)->limit($q, 's.subject_user_id'); // HR limited to some group companies
        if ($f['search'] !== '') {
            $like = '%'.addcslashes($f['search'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('s.action', 'like', $like)->orWhere('s.entity_type', 'like', $like)
                ->orWhere('s.old_values', 'like', $like)->orWhere('s.new_values', 'like', $like)->orWhere('s.reason', 'like', $like)
                ->orWhere('su.name', 'like', $like)->orWhere('su.employee_id', 'like', $like)->orWhere('au.name', 'like', $like));
        }

        return $q->orderByDesc('s.created_at')->orderByDesc('s.id');
    }

    /** Totals for the stat tiles over the whole filtered set. */
    public function stats(array $f): object
    {
        $base = $this->query($f);
        $base->orders = null;

        return DB::query()->fromSub($base, 'x')->selectRaw(
            "COUNT(*) as total, SUM(src = 'change') as changes, COUNT(DISTINCT subject_user_id) as employees, COUNT(DISTINCT actor_user_id) as actors"
        )->first() ?? (object) ['total' => 0, 'changes' => 0, 'employees' => 0, 'actors' => 0];
    }

    /** Module keys present for this company (audit_logs prefixes + the three log sources). */
    public function modules(int $tenantId): array
    {
        $keys = DB::table('audit_logs')->where('tenant_id', $tenantId)
            ->selectRaw("DISTINCT SUBSTRING_INDEX(action, '.', 1) as m")->pluck('m')->all();

        $keys = array_values(array_unique(array_merge($keys, ['attendance', 'shift', 'payroll'])));
        sort($keys);

        return $keys;
    }

    /** Company users for the "Changed by" / "Employee" filters. */
    public function people(int $tenantId)
    {
        return User::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->orderBy('name')->get(['id', 'name', 'employee_id', 'role', 'status']);
    }

    private function union(array $f): Builder
    {
        $t = $f['tenant_id'];
        $range = [$f['start'].' 00:00:00', $f['end'].' 23:59:59'];
        $ci = fn (string $expr) => "CONVERT($expr USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        $branches = [];

        if (in_array($f['source'], ['', 'change'], true)) {
            $extra = AuditLogger::hasChangeColumns();
            $branches[] = DB::table('audit_logs as l')->where('l.tenant_id', $t)->whereBetween('l.created_at', $range)->selectRaw(implode(', ', [
                "'change' as src", 'l.id', 'l.created_at', $ci('l.actor_type').' as actor_type',
                "CASE l.actor_type WHEN 'tenant_user' THEN l.actor_id WHEN 'super_admin_impersonating' THEN l.impersonating_user_id ELSE NULL END as actor_user_id",
                ($extra ? 'COALESCE(l.subject_user_id, ' : '(')."IF(l.entity_type = 'users', l.entity_id, NULL)) as subject_user_id",
                $ci('l.action').' as action', $ci('l.entity_type').' as entity_type', 'l.entity_id',
                $ci('l.old_values').' as old_values', $ci('l.new_values').' as new_values', 'NULL as reason',
                ($extra ? $ci('l.source') : 'NULL').' as channel', $ci('l.ip_address').' as ip', ($extra ? $ci('l.batch_id') : 'NULL').' as batch_id',
            ]));
        }

        if (in_array($f['source'], ['', 'attendance'], true)) {
            $branches[] = DB::table('attendance_logs as l')->where('l.tenant_id', $t)->whereBetween('l.created_at', $range)->selectRaw(implode(', ', [
                "'attendance' as src", 'l.id', 'l.created_at', "IF(l.actor_id IS NULL, 'system', 'tenant_user') as actor_type",
                'l.actor_id as actor_user_id', 'l.user_id as subject_user_id',
                $ci("CONCAT('attendance.', l.event_type)").' as action', "'attendances' as entity_type", 'l.attendance_id as entity_id',
                $ci('l.`before`').' as old_values', $ci('l.`after`').' as new_values', $ci('l.reason').' as reason',
                $ci('l.source').' as channel', $ci('l.ip_address').' as ip', 'NULL as batch_id',
            ]));
        }

        if (in_array($f['source'], ['', 'shift'], true)) {
            $branches[] = DB::table('shift_change_logs as l')
                ->leftJoin('shifts as fs', 'fs.id', '=', 'l.from_shift_id')->leftJoin('shifts as ts', 'ts.id', '=', 'l.to_shift_id')
                ->where('l.tenant_id', $t)->whereBetween('l.created_at', $range)->selectRaw(implode(', ', [
                    "'shift' as src", 'l.id', 'l.created_at', "IF(l.actor_id IS NULL, 'system', 'tenant_user') as actor_type",
                    'l.actor_id as actor_user_id', 'l.user_id as subject_user_id',
                    $ci("CONCAT('shift.', l.change_type)").' as action', "'shift_change_logs' as entity_type", 'l.id as entity_id',
                    $ci("JSON_OBJECT('shift_date', l.date, 'shift', COALESCE(fs.name, 'None'))").' as old_values',
                    $ci("JSON_OBJECT('shift_date', l.date, 'shift', COALESCE(ts.name, 'None'))").' as new_values',
                    $ci('l.reason').' as reason', $ci('l.source').' as channel', $ci('l.ip').' as ip', 'NULL as batch_id',
                ]));
        }

        if (in_array($f['source'], ['', 'payroll'], true)) {
            $branches[] = DB::table('payroll_audit_logs as l')->where('l.tenant_id', $t)->whereBetween('l.created_at', $range)->selectRaw(implode(', ', [
                "'payroll' as src", 'l.id', 'l.created_at', "IF(l.actor_id IS NULL, 'system', 'tenant_user') as actor_type",
                'l.actor_id as actor_user_id', 'NULL as subject_user_id',
                $ci("CONCAT('payroll.', l.action)").' as action', $ci("SUBSTRING_INDEX(l.auditable_type, '\\\\', -1)").' as entity_type', 'l.auditable_id as entity_id',
                $ci('l.old_values').' as old_values', $ci('l.new_values').' as new_values', 'NULL as reason',
                "'web' as channel", $ci('l.ip_address').' as ip', 'NULL as batch_id',
            ]));
        }

        // Activity (views & exports) is high-volume, so it is shown only when picked as the source.
        if ($f['source'] === 'activity' && \Illuminate\Support\Facades\Schema::hasTable('activity_logs')) {
            $branches[] = DB::table('activity_logs as l')->where('l.tenant_id', $t)->whereBetween('l.created_at', $range)->selectRaw(implode(', ', [
                "'activity' as src", 'l.id', 'l.created_at',
                "IF(l.impersonating_super_admin_id IS NULL, 'tenant_user', 'super_admin_impersonating') as actor_type",
                'l.user_id as actor_user_id', 'l.subject_user_id',
                $ci("CONCAT('activity.', l.action)").' as action', $ci("COALESCE(l.route_name, '')").' as entity_type', 'l.entity_id',
                'NULL as old_values', $ci('l.filters').' as new_values', $ci('l.url').' as reason',
                $ci('l.source').' as channel', $ci('l.ip_address').' as ip', 'NULL as batch_id',
            ]));
        }

        if ($branches === []) { // e.g. activity picked before its migration ran: an empty result with the same columns
            return DB::query()->selectRaw('NULL as src, NULL as id, NULL as created_at, NULL as actor_type, NULL as actor_user_id, NULL as subject_user_id, NULL as action, NULL as entity_type, NULL as entity_id, NULL as old_values, NULL as new_values, NULL as reason, NULL as channel, NULL as ip, NULL as batch_id')->whereRaw('1 = 0');
        }
        $union = array_shift($branches);
        foreach ($branches as $b) {
            $union->unionAll($b);
        }

        return $union;
    }
}
