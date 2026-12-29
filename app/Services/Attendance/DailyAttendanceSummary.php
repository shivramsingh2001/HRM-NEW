<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use App\Models\UserWeekoffs;
use App\Support\WeekOffPredicate;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * One attendance bucket per active non-admin employee per day — the single
 * source of truth shared by the Admin Dashboard and the daily summary email.
 *
 * Order (first match wins): the day's attendance row (hand-marked status, or
 * the graded effective_status; an open row is present) → approved leave →
 * company holiday → the employee's week-off → absent. Employees count only
 * from their joining date, so each day's buckets add up to that day's total
 * and week-offs / holidays are never shown as absent.
 *
 * Runs in the current tenant (models use TenantTrait): a console caller must
 * bind app('current_tenant') first.
 */
class DailyAttendanceSummary
{
    public const BUCKETS = ['present', 'half_day', 'on_leave', 'holiday', 'week_off', 'absent'];

    /**
     * Per-day rows for $start..$end (days after $today are dropped), of one group company when given.
     *
     * @return array{
     *   days: array<int,array{date:string,holiday_name:?string,total:int,present:int,half_day:int,on_leave:int,holiday:int,week_off:int,absent:int}>,
     *   totals: array<string,int>,
     *   average: array<string,float|int>,
     *   employee_ids: Collection,
     * }
     */
    public function forRange(Carbon $start, Carbon $end, ?Carbon $today = null, ?int $companyId = null): array
    {
        return $this->classify($start, $end, $today, false, $companyId);
    }

    /**
     * Same as forRange(), plus each day's user ids per bucket
     * (days[i]['users'][bucket] = int[]), for lists such as "absent employees".
     */
    public function forRangeWithUsers(Carbon $start, Carbon $end, ?Carbon $today = null): array
    {
        return $this->classify($start, $end, $today, true);
    }

    private function classify(Carbon $start, Carbon $end, ?Carbon $today, bool $withUsers, ?int $companyId = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $start = $start->copy()->startOfDay();
        $lastDay = $end->copy()->startOfDay()->min($today); // no future days
        $from = $start->toDateString();
        $to = $lastDay->toDateString();

        $employees = app(\App\Services\Company\EmployeeCompany::class)->only(User::where('users.status', 1)->where('users.role', '!=', 'admin'), 'users.id', $companyId)
            ->leftJoin('user_job_details as j', 'j.user_id', '=', 'users.id')
            ->toBase()->get(['users.id', 'j.joining_date as joined_on'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => $u->joined_on ? substr((string) $u->joined_on, 0, 10) : null]);
        $employeeIds = $employees->keys();

        $days = [];
        $totals = array_fill_keys(self::BUCKETS, 0) + ['total' => 0];

        if ($start->lte($lastDay)) {
            // The day's graded status — the same one the Team page, reports and
            // payroll use (Day Classification, late / early allowance, hand
            // marking), not just "clocked in".
            $dayStatus = Attendance::whereIn('user_id', $employeeIds)->whereBetween('date', [$from, $to])->whereNotNull('clock_in')->toBase()
                ->get(['user_id', 'date', 'clock_in', 'clock_out', 'attendance_status', 'effective_status', 'attendance_type', 'marked_by'])
                ->mapWithKeys(fn ($a) => [$a->user_id.'|'.substr((string) $a->date, 0, 10) => self::rowBucket($a)]);

            $leaves = Leave::where('status', 'approved')->whereIn('user_id', $employeeIds)
                ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
                ->get(['user_id', 'start_date', 'end_date'])->groupBy('user_id');

            $holidays = Holiday::where('status', 1)->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)
                ->toBase()->get(['name', 'start_date', 'end_date']);

            $weekoffs = UserWeekoffs::where('status', 1)->whereIn('user_id', $employeeIds)->get()->groupBy('user_id');

            foreach (CarbonPeriod::create($start, $lastDay) as $day) {
                $d = $day->toDateString();
                $holiday = $holidays->first(fn ($h) => substr((string) $h->start_date, 0, 10) <= $d && substr((string) $h->end_date, 0, 10) >= $d);
                $row = ['date' => $d, 'holiday_name' => $holiday?->name, 'total' => 0] + array_fill_keys(self::BUCKETS, 0);
                $users = $withUsers ? array_fill_keys(self::BUCKETS, []) : null;

                foreach ($employees as $id => $joinedOn) {
                    if ($joinedOn && $joinedOn > $d) {
                        continue; // not employed yet that day
                    }
                    $bucket = $dayStatus[$id.'|'.$d] ?? null;
                    if ($bucket === null) {
                        if (($l = $leaves->get($id)) && $l->contains(fn ($x) => substr((string) $x->start_date, 0, 10) <= $d && substr((string) $x->end_date, 0, 10) >= $d)) {
                            $bucket = 'on_leave';
                        } elseif ($holiday) {
                            $bucket = 'holiday';
                        } elseif (($w = $weekoffs->get($id)) && WeekOffPredicate::isWeekOff($w, $day)) {
                            $bucket = 'week_off';
                        } else {
                            $bucket = 'absent';
                        }
                    }
                    $row[$bucket]++;
                    $row['total']++;
                    if ($withUsers) {
                        $users[$bucket][] = $id;
                    }
                }

                foreach (self::BUCKETS as $b) {
                    $totals[$b] += $row[$b];
                }
                $totals['total'] += $row['total'];
                if ($withUsers) {
                    $row['users'] = $users;
                }
                $days[] = $row;
            }
        }

        return [
            'days' => $days,
            'totals' => $totals,
            'average' => $this->average($days, $totals),
            'employee_ids' => $employeeIds,
        ];
    }

    /**
     * Per-day averages of every bucket (rounded) and the present rate:
     * (present + ½ half day) ÷ (total − week off − holiday), as a percent.
     */
    private function average(array $days, array $totals): array
    {
        return self::averageOf($days, $totals);
    }

    /**
     * average() for any list of day rows (e.g. only the finished days of a
     * month); totals are summed from the rows when not given.
     */
    public static function averageOf(array $days, ?array $totals = null): array
    {
        if ($totals === null) {
            $totals = array_fill_keys(array_merge(['total'], self::BUCKETS), 0);
            foreach ($days as $d) {
                foreach ($totals as $k => $v) {
                    $totals[$k] += (int) ($d[$k] ?? 0);
                }
            }
        }
        $n = count($days);
        $avg = [];
        foreach (array_merge(['total'], self::BUCKETS) as $k) {
            $avg[$k] = $n ? (int) round($totals[$k] / $n) : 0;
        }
        $workingDays = $totals['total'] - $totals['week_off'] - $totals['holiday'];
        $avg['present_rate'] = $workingDays > 0
            ? round(($totals['present'] + 0.5 * $totals['half_day']) / $workingDays * 100, 1)
            : 0;

        return $avg;
    }

    /**
     * Bucket for one clocked-in attendance row — the same reading as
     * TeamController::persistedDayStatus(): a hand-marked row keeps its marked
     * status, an automatic row its graded effective_status; a row still open
     * (clocked in, no clock-out yet) is present.
     */
    public static function rowBucket($a): string
    {
        if ($a->clock_in && ! $a->clock_out) {
            return 'present';
        }
        $isManual = ($a->attendance_type === 'manual') || ! empty($a->marked_by);
        $status = $isManual ? $a->attendance_status : ($a->effective_status ?: $a->attendance_status);

        return match ($status) {
            'half_day', 'first_half_leave', 'second_half_leave' => 'half_day',
            'absent' => 'absent',
            'on_leave' => 'on_leave',
            'holiday' => 'holiday',
            'weekoff' => 'week_off',
            default => 'present',
        };
    }
}
