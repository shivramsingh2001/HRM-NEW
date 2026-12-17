<?php

namespace App\Services\Shift;

use App\Models\Tenant;
use App\Support\WeekOffRule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Company-wide weekly offs (Shift Settings, fixed-shift mode), e.g. every
 * Sunday + Saturday in the 2nd & 4th week.
 *
 * "Company rows" = user_weekoffs day_based rows with no shift_assignment_id;
 * rows a shift assignment owns are never touched (before 2026-12-17 a save
 * deleted every day_based row of the company).
 *
 * A change takes effect from TOMORROW: a company row that no longer matches is
 * ended today and the new rule starts tomorrow, so past attendance / payroll
 * keep the week-offs they were worked out with. An employee with no company
 * rows yet (first setup, new employee) gets rows with no start date (every
 * week, from the beginning).
 */
class CompanyWeekOffService
{
    /**
     * Normalised company config: day name => weeks list ([] = every week).
     *
     * @param  array<int, string>  $days
     * @param  array<string, mixed>  $weeksByDay
     * @return array<string, list<int|string>>
     */
    public static function config(array $days, array $weeksByDay): array
    {
        $config = [];
        foreach (array_values(array_unique($days)) as $day) {
            $config[$day] = WeekOffRule::normalize($weeksByDay[$day] ?? null);
        }

        return $config;
    }

    /**
     * The tenant's saved config (default_weekoff_days + default_weekoff_weeks).
     *
     * @return array<string, list<int|string>>
     */
    public static function forTenant(Tenant $tenant): array
    {
        return self::config((array) ($tenant->default_weekoff_days ?? []), (array) ($tenant->default_weekoff_weeks ?? []));
    }

    /**
     * Map to store in tenants.default_weekoff_weeks: only the days that are
     * not every week; null when every day is every week.
     *
     * @param  array<string, list<int|string>>  $config
     * @return array<string, list<int|string>>|null
     */
    public static function weeksForStorage(array $config): ?array
    {
        $map = array_filter($config, fn ($weeks) => $weeks !== []);

        return $map === [] ? null : $map;
    }

    /**
     * One employee's weekly offs as they stand from tomorrow (Employee 360
     * form): day => weeks list. Ended rows and assignment-owned rows are left out.
     *
     * @return array<string, list<int|string>>
     */
    public function currentConfig(int $tenantId, int $userId): array
    {
        $today = Carbon::today()->toDateString();
        $config = [];
        foreach ($this->companyRows($tenantId, [$userId]) as $r) {
            if ((int) $r->status === 1 && ($r->end_date === null || $r->end_date > $today) && ! isset($config[$r->day_name])) {
                $config[$r->day_name] = WeekOffRule::normalize($r->weeks_of_month);
            }
        }

        return $config;
    }

    /**
     * "Saturday (2nd & 4th), Sunday" for messages / audit.
     *
     * @param  array<string, list<int|string>>  $config
     */
    public static function describe(array $config): string
    {
        return implode(', ', array_map(fn ($day) => WeekOffRule::label($day, $config[$day]), array_keys($config)));
    }

    /**
     * Apply the config to every active employee of the tenant.
     *
     * @param  array<string, list<int|string>>  $config
     * @return array{kept:int, ended:int, created:int}
     */
    public function applyToCompany(int $tenantId, array $config, int $actorId, ?Carbon $today = null): array
    {
        $userIds = DB::table('users')->where('tenant_id', $tenantId)->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $stats = ['kept' => 0, 'ended' => 0, 'created' => 0];

        foreach (array_chunk($userIds, 500) as $chunk) {
            foreach ($this->applyToEmployees($tenantId, $chunk, $config, $actorId, $today) as $k => $n) {
                $stats[$k] += $n;
            }
        }

        return $stats;
    }

    /**
     * Give one employee the company week-offs if they have none yet (a new
     * or re-activated employee). No-op when they already have company rows.
     */
    public function applyToNewEmployee(int $tenantId, int $userId, array $config, int $actorId): bool
    {
        $today = Carbon::today()->toDateString();
        $hasActive = $this->companyRows($tenantId, [$userId])
            ->contains(fn ($r) => (int) $r->status === 1 && ($r->end_date === null || $r->end_date >= $today));
        if ($config === [] || $hasActive) {
            return false;
        }

        return $this->applyToEmployees($tenantId, [$userId], $config, $actorId)['created'] > 0;
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, list<int|string>>  $config
     * @return array{kept:int, ended:int, created:int}
     */
    public function applyToEmployees(int $tenantId, array $userIds, array $config, int $actorId, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $todayStr = $today->toDateString();
        $tomorrowStr = $today->copy()->addDay()->toDateString();
        $stats = ['kept' => 0, 'ended' => 0, 'created' => 0];

        // Not started yet (an earlier save today / a future rule): replaced outright.
        $this->companyQuery($tenantId, $userIds)->where('start_date', '>', $todayStr)->delete();

        $rows = $this->companyRows($tenantId, $userIds)->groupBy('user_id');
        $now = now();
        $insert = [];

        foreach ($userIds as $userId) {
            $mine = $rows->get($userId, collect());
            $hadAny = $mine->isNotEmpty();
            $covered = [];

            foreach ($mine as $row) {
                $activeAfterToday = (int) $row->status === 1 && ($row->end_date === null || $row->end_date > $todayStr);
                if (! $activeAfterToday) {
                    continue;
                }
                $same = array_key_exists($row->day_name, $config)
                    && WeekOffRule::normalize($row->weeks_of_month) === $config[$row->day_name]
                    && $row->end_date === null;
                if ($same && ! isset($covered[$row->day_name])) {
                    $covered[$row->day_name] = true;
                    $stats['kept']++;
                    continue;
                }
                DB::table('user_weekoffs')->where('id', $row->id)->where('tenant_id', $tenantId)
                    ->update(['end_date' => $todayStr, 'updated_at' => $now]);
                $stats['ended']++;
            }

            foreach ($config as $day => $weeks) {
                if (isset($covered[$day])) {
                    continue;
                }
                $insert[] = [
                    'tenant_id' => $tenantId,
                    'user_id' => $userId,
                    'off_type' => 'day_based',
                    'day_name' => $day,
                    'weeks_of_month' => $weeks === [] ? null : json_encode($weeks),
                    // First setup / new employee: every week from the start; a change: from tomorrow.
                    'start_date' => $hadAny ? $tomorrowStr : null,
                    'end_date' => null,
                    'status' => 1,
                    'created_by' => $actorId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('user_weekoffs')->insert($chunk);
        }
        $stats['created'] = count($insert);

        return $stats;
    }

    /** @param  list<int>  $userIds */
    private function companyQuery(int $tenantId, array $userIds)
    {
        return DB::table('user_weekoffs')
            ->where('tenant_id', $tenantId)
            ->whereIn('user_id', $userIds)
            ->where('off_type', 'day_based')
            ->whereNull('shift_assignment_id');
    }

    /** @param  list<int>  $userIds */
    private function companyRows(int $tenantId, array $userIds)
    {
        return $this->companyQuery($tenantId, $userIds)
            ->get(['id', 'user_id', 'day_name', 'weeks_of_month', 'start_date', 'end_date', 'status'])
            ->map(function ($r) {
                $r->user_id = (int) $r->user_id;
                $r->end_date = $r->end_date ? substr((string) $r->end_date, 0, 10) : null;

                return $r;
            });
    }
}
