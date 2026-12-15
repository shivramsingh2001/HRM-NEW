<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data for the daily attendance summary email (7-day table + latest-day
 * details) for one company. The counting itself is DailyAttendanceSummary,
 * the same one the Admin Dashboard uses, so the email and the dashboard agree.
 *
 * Runs in the current tenant: bind app('current_tenant') first.
 *
 * Settings live in tenants.settings['daily_summary_email'] (written by the
 * company settings page and the superadmin panel); a missing key means the
 * default below.
 */
class DailySummaryEmail
{
    public const ABSENT_LIST_MAX = 50;
    public const EXCEPTION_LIST_MAX = 20;

    public const DEFAULTS = [
        'superadmin_enabled' => true,  // superadmin per-company switch
        'enabled' => true,             // company admin switch
        'send_time' => '09:00',        // company timezone
        'extra_recipients' => [],      // up to 10
        'include_admin_hr' => false,   // also mail the company's Admin / HR users
        'include_absent_list' => true,
        'include_exceptions' => true,
        'include_branches' => true,
    ];

    /** The company's settings merged over the defaults. */
    public static function settings(Tenant $tenant): array
    {
        $saved = (array) (($tenant->settings ?? [])['daily_summary_email'] ?? []);

        return array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    /** Keys the company admin / HR may change (superadmin_enabled belongs to the superadmin panel). */
    public const COMPANY_KEYS = ['enabled', 'send_time', 'extra_recipients', 'include_admin_hr',
        'include_absent_list', 'include_exceptions', 'include_branches'];

    /**
     * Save the company's own settings into tenants.settings['daily_summary_email'],
     * keeping every other key of tenants.settings (and the superadmin switch)
     * as it is. Goes through Eloquent so the change lands in the audit log.
     */
    public static function saveCompanySettings(Tenant $tenant, array $values): void
    {
        $all = (array) ($tenant->settings ?? []);
        $current = (array) ($all['daily_summary_email'] ?? []);
        $all['daily_summary_email'] = array_merge($current, array_intersect_key($values, array_flip(self::COMPANY_KEYS)));
        $tenant->update(['settings' => $all]);
    }

    /** Today in the company's timezone — the newest day a normal send covers (month to date). */
    public static function defaultLastDay(Tenant $tenant): Carbon
    {
        $tz = $tenant->timezone ?: config('app.timezone');

        return Carbon::parse(Carbon::now($tz)->toDateString());
    }

    /**
     * Everything the email needs: the current month from the 1st up to and
     * including $lastDay (normally today in the company's timezone). When
     * $lastDay is today its row is attendance "so far" and is left out of the
     * month average, which covers finished days only.
     */
    public function build(Tenant $tenant, Carbon $lastDay, ?array $settings = null): array
    {
        $settings ??= self::settings($tenant);
        $tz = $tenant->timezone ?: config('app.timezone');
        $now = Carbon::now($tz);
        $lastDay = $lastDay->copy()->startOfDay();
        $firstDay = $lastDay->copy()->startOfMonth();
        $todayStr = $now->toDateString();

        $summary = app(DailyAttendanceSummary::class)->forRangeWithUsers($firstDay, $lastDay, $lastDay);
        $days = array_reverse($summary['days']); // newest first
        $latest = $days[0] ?? null;

        $finished = array_values(array_filter($summary['days'], fn ($d) => $d['date'] !== $todayStr));
        $average = DailyAttendanceSummary::averageOf($finished ?: $summary['days']);

        $rows = array_map(function (array $d) use ($todayStr) {
            $c = Carbon::parse($d['date']);
            unset($d['users']);

            return $d + [
                'label' => $c->format('d M Y'),
                'weekday' => $c->format('D'),
                'is_today' => $d['date'] === $todayStr,
                // Mostly-off day (e.g. Sunday): greyed in the table.
                'mostly_off' => $d['total'] > 0 && $d['week_off'] > $d['total'] / 2,
            ];
        }, $days);

        return [
            'company' => [
                'name' => $tenant->company_name,
                'logo' => $tenant->logo ? file_url($tenant->logo, 'tenant_logo') : null,
                'email' => $tenant->email,
            ],
            'period' => [
                'from' => $firstDay->toDateString(),
                'to' => $lastDay->toDateString(),
                'label' => $firstDay->format('d M').' – '.$lastDay->format('d M Y'),
                'month' => $lastDay->format('F Y'),
                'includes_today' => $lastDay->toDateString() === $todayStr,
                'as_of' => $now->format('h:i A'),
                'finished_days' => count($finished),
            ],
            'rows' => $rows,
            'average' => $average,
            'latest' => $latest ? $this->latestDetails($latest, $settings) : null,
            'dashboard_url' => $this->dashboardUrl(),
            'settings' => $settings,
        ];
    }

    /** Lists for the newest day: absent employees, exceptions, branch split. */
    private function latestDetails(array $latest, array $settings): array
    {
        $date = $latest['date'];
        $out = ['date' => $date, 'label' => Carbon::parse($date)->format('d M Y (D)')];

        if ($settings['include_absent_list']) {
            $absentIds = $latest['users']['absent'];
            $out['absent'] = $this->people(array_slice($absentIds, 0, self::ABSENT_LIST_MAX));
            $out['absent_more'] = max(0, count($absentIds) - self::ABSENT_LIST_MAX);
        }

        if ($settings['include_exceptions']) {
            $day = fn () => Attendance::query()->join('users', 'users.id', '=', 'attendances.user_id')
                ->leftJoin('user_job_details as j', 'j.user_id', '=', 'users.id')
                ->leftJoin('departments as dp', 'dp.id', '=', 'j.department')
                ->where('users.status', 1)->where('users.role', '!=', 'admin')
                ->whereDate('attendances.date', $date)->whereNotNull('attendances.clock_in');
            $cols = ['users.name', 'users.employee_id', 'dp.name as department', 'attendances.clock_in', 'attendances.clock_out',
                'attendances.late_minutes', 'attendances.early_departure_minutes'];

            $late = $day()->where('attendances.late_minutes', '>', 0)->orderByDesc('attendances.late_minutes');
            $early = $day()->whereNotNull('attendances.clock_out')->where('attendances.early_departure_minutes', '>', 0)
                ->orderByDesc('attendances.early_departure_minutes');
            $open = $day()->whereNull('attendances.clock_out')->orderBy('users.name');

            $out['exceptions'] = [
                'late' => ['count' => (clone $late)->count(), 'list' => $late->limit(self::EXCEPTION_LIST_MAX)->toBase()->get($cols)->all()],
                'early' => ['count' => (clone $early)->count(), 'list' => $early->limit(self::EXCEPTION_LIST_MAX)->toBase()->get($cols)->all()],
                'no_clock_out' => ['count' => (clone $open)->count(), 'list' => $open->limit(self::EXCEPTION_LIST_MAX)->toBase()->get($cols)->all()],
            ];
        }

        if ($settings['include_branches']) {
            $out['branches'] = $this->branchSplit($latest);
        }

        return $out;
    }

    /**
     * The newest day's counts per organizational branch (company_branches via
     * user_job_details.branch_id). Empty when the company has fewer than two
     * branches in use — then the split adds nothing to the main table.
     */
    private function branchSplit(array $latest): array
    {
        $ids = collect($latest['users'])->flatten()->all();
        if (! $ids) {
            return [];
        }
        $branchOf = DB::table('user_job_details as j')
            ->leftJoin('company_branches as b', 'b.id', '=', 'j.branch_id')
            ->whereIn('j.user_id', $ids)
            ->pluck('b.name', 'j.user_id');

        $split = [];
        foreach ($latest['users'] as $bucket => $userIds) {
            foreach ($userIds as $uid) {
                $name = ($branchOf[$uid] ?? null) ?: 'No branch';
                $split[$name] ??= ['branch' => $name, 'total' => 0] + array_fill_keys(DailyAttendanceSummary::BUCKETS, 0);
                $split[$name][$bucket]++;
                $split[$name]['total']++;
            }
        }
        if (count(array_diff(array_keys($split), ['No branch'])) < 2) {
            return [];
        }
        uasort($split, fn ($a, $b) => $b['total'] <=> $a['total']);

        return array_values($split);
    }

    /** name / employee id / department for the given users, by name. */
    private function people(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return DB::table('users')
            ->leftJoin('user_job_details as j', 'j.user_id', '=', 'users.id')
            ->leftJoin('departments as dp', 'dp.id', '=', 'j.department')
            ->whereIn('users.id', $ids)
            ->orderBy('users.name')
            ->get(['users.name', 'users.employee_id', 'dp.name as department'])
            ->all();
    }

    /** Link to the dashboard (APP_URL — one login domain for every company). */
    private function dashboardUrl(): string
    {
        return route('dashboard');
    }
}
