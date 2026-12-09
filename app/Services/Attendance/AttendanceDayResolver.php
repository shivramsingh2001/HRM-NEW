<?php

namespace App\Services\Attendance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The one place "what is this employee's status on this day" is decided.
 *
 * Extracted from AttendanceSummaryService so every consumer (summary writer,
 * team screens, reports, payroll, performance) can classify a day the same way
 * instead of re-implementing the precedence with subtle drift.
 *
 * Pure: no DB. Callers pass the already-loaded context for the day.
 */
class AttendanceDayResolver
{
    public function __construct(private AttendanceCalculator $calc = new AttendanceCalculator())
    {
    }

    /**
     * @param iterable $dayRows      attendance rows for this (user, date) — normally 1
     * @param iterable $leaves       approved leave rows overlapping the period (objects with
     *                               start_date, end_date, start_session, end_session, id)
     * @param array    $leaveDetail  [leave_id => 'paid'|'unpaid'|'mixed']
     * @param bool     $isHoliday    a tenant holiday falls on this date
     * @param bool     $isWeekoff    the user's week-off pattern hits this date
     * @param string   $date         'Y-m-d'
     *
     * @return array{
     *   token:string, worked_hours:float, worked_seconds:int, late_minutes:int,
     *   early_departure_minutes:int, overtime_minutes:int, expected_seconds:int,
     *   day_fraction:float, is_manual:bool, is_regularized:bool, has_row:bool,
     *   half_worked:?bool, leave_paid:?bool
     * }
     *
     * half_worked / leave_paid are set for first_half_leave / second_half_leave:
     * whether the other half was worked (0.5 worked + 0.5 leave = a full day) or
     * not (0.5 leave + 0.5 absent), and whether the leave half is paid (LWP = no).
     */
    public function resolve(
        iterable $dayRows,
        iterable $leaves,
        array $leaveDetail,
        bool $isHoliday,
        bool $isWeekoff,
        string $date,
        ?AttendancePolicySnapshot $policy = null
    ): array {
        $policy ??= AttendancePolicySnapshot::default();
        $agg = $this->aggregate($dayRows);
        $today = Carbon::today();
        $current = Carbon::parse($date);

        $mk = fn (string $token, float $fraction, ?bool $halfWorked = null, ?bool $leavePaid = null) => [
            'half_worked' => $halfWorked,
            'leave_paid' => $leavePaid,
            'token' => $token,
            'worked_hours' => $agg['worked_hours'],
            'worked_seconds' => $agg['worked_seconds'],
            'late_minutes' => $agg['late_minutes'],
            'early_departure_minutes' => $agg['early_departure_minutes'],
            'overtime_minutes' => $agg['overtime_minutes'],
            'expected_seconds' => $agg['expected_seconds'],
            'day_fraction' => $fraction,
            'is_manual' => $agg['is_manual'],
            'is_regularized' => $agg['is_regularized'],
            'has_row' => $agg['has_row'],
        ];

        // Future day, nothing done yet.
        if ($current->gt($today) && !$agg['has_row']) {
            return $mk('upcoming', 1.00);
        }

        // Tenant holiday / week-off pattern — a worked holiday still reads as
        // "holiday"; the caller decides how to count holiday_work.
        if ($isHoliday) {
            return $mk('holiday', 0.00);
        }
        if ($isWeekoff) {
            return $mk('week_off', 0.00);
        }

        // A per-employee holiday / week-off / leave / absent set by hand.
        $persisted = $agg['persisted_status'];
        if ($persisted === 'holiday') {
            return $mk('holiday', 0.00);
        }
        if ($persisted === 'weekoff') {
            return $mk('week_off', 0.00);
        }
        if ($persisted === 'on_leave') {
            $detail = $this->leaveDetailFor($current, $leaves, $leaveDetail);
            return $mk($detail === 'unpaid' ? 'unpaid_leave' : 'paid_leave', 0.00);
        }
        // Marked "first / second half leave" by hand: the other half was worked.
        if ($persisted === 'first_half_leave' || $persisted === 'second_half_leave') {
            return $mk($persisted, 0.50, true, $this->leaveDetailFor($current, $leaves, $leaveDetail) !== 'unpaid');
        }
        // Absent set by hand is final. An absent written by the late / early
        // rule (effective_status) is judged below, so an approved leave can cover it.
        if ($persisted === 'absent' && $agg['is_manual']) {
            return $mk('absent', 0.00);
        }

        $cover = $this->leaveCover($current, $leaves, $leaveDetail);

        // Completed work — LatePolicyService's effective_status wins for the
        // present / half_day / late distinction.
        if ($agg['completed'] && $agg['worked_hours'] > 0) {
            $token = match ($agg['effective_status']) {
                'half_day' => 'half_day',
                'present' => 'present',
                'late' => 'late',
                'overtime' => 'overtime',
                'early_departure' => 'early_departure',
                'absent' => 'absent',
                default => $this->classifyWorked($agg['classify_hours'], $agg['expected_seconds'], $policy),
            };

            // An approved leave covers the half (or day) the employee lost:
            // a half day + leave = half worked + half leave (a full-day leave
            // only uses its missing half); a day downgraded to absent + a
            // full-day leave = leave, + a half-day leave = half leave + half absent.
            if ($cover && $token === 'half_day') {
                return $mk($cover['second'] && ! $cover['first'] ? 'second_half_leave' : 'first_half_leave', 0.50, true, $cover['paid']);
            }
            if ($cover && $token === 'absent') {
                if ($cover['first'] && $cover['second']) {
                    return $mk($cover['paid'] ? 'paid_leave' : 'unpaid_leave', 0.00);
                }

                return $mk($cover['first'] ? 'first_half_leave' : 'second_half_leave', 0.00, false, $cover['paid']);
            }

            $fraction = in_array($token, ['half_day'], true) ? 0.50 : ($token === 'absent' ? 0.00 : 1.00);
            return $mk($token, $fraction);
        }

        // Punched in but never out.
        if ($agg['has_clock_in'] && !$agg['has_clock_out']) {
            return $mk('checked_in_only', 1.00);
        }

        // Approved leave covering this date (before treating an empty row as
        // absent). Only half of the day on leave and nothing worked: the other
        // half is absent (it used to be counted as worked).
        if ($cover) {
            if ($cover['first'] && $cover['second']) {
                return $mk($cover['paid'] ? 'paid_leave' : 'unpaid_leave', 0.00);
            }

            return $mk($cover['first'] ? 'first_half_leave' : 'second_half_leave', 0.00, false, $cover['paid']);
        }

        return $mk('absent', 0.00);
    }

    /**
     * Which halves of $date approved leaves cover, and whether that leave is
     * paid — null when no leave covers the day. Multi-day leaves follow
     * LeaveService::halvesOn(): a Session 2 start leaves the first half of the
     * start day free, a Session 1 end leaves the second half of the end day free.
     *
     * @return array{first:bool, second:bool, paid:bool}|null
     */
    private function leaveCover(Carbon $date, iterable $leaves, array $leaveDetail): ?array
    {
        $first = false;
        $second = false;
        $paid = null;

        foreach ($leaves as $leave) {
            $start = Carbon::parse($leave->start_date);
            $end = Carbon::parse($leave->end_date);
            if (! $date->betweenIncluded($start->copy()->startOfDay(), $end->copy()->endOfDay())) {
                continue;
            }
            $s = $this->sessionOf($leave->start_session ?? null);
            $e = $this->sessionOf($leave->end_session ?? null);
            $coversFirst = ! ($date->isSameDay($start) && $s === 'session2');
            $coversSecond = ! ($date->isSameDay($end) && $e === 'session1');
            if (! $coversFirst && ! $coversSecond) {
                continue;
            }
            $first = $first || $coversFirst;
            $second = $second || $coversSecond;
            // Unpaid only when every covering leave is unpaid (LWP).
            $isPaid = ($leaveDetail[$leave->id] ?? 'paid') !== 'unpaid';
            $paid = ($paid ?? false) || $isPaid;
        }

        return ($first || $second) ? ['first' => $first, 'second' => $second, 'paid' => (bool) $paid] : null;
    }

    /** Older rows store sessions as 1 / 2; anything else is a full day. */
    private function sessionOf(?string $session): string
    {
        return match ((string) $session) {
            'session1', '1' => 'session1',
            'session2', '2' => 'session2',
            default => 'full',
        };
    }

    /**
     * Worked-hours -> present/half_day/absent against a scheduled expectation,
     * falling back to an absolute-hours ladder when no shift is known.
     */
    public function classifyWorked(float $workedHours, int $expectedSeconds, ?AttendancePolicySnapshot $policy = null): string
    {
        return ($policy ?? AttendancePolicySnapshot::default())
            ->classify($workedHours, $expectedSeconds);
    }

    // ------------------------------------------------------------------

    private function aggregate(iterable $rows): array
    {
        $totalSeconds = 0;
        $classifySeconds = 0;
        $late = 0;
        $overtime = 0;
        $early = 0;
        $expected = 0;
        $completed = false;
        $hasClockIn = false;
        $hasClockOut = false;
        $hasRow = false;
        $isManual = false;
        $isRegularized = false;
        $effectiveStatus = null;
        $persistedStatus = null;
        $max = AttendanceCalculator::MAX_SESSION_SECONDS;

        foreach ($rows as $entry) {
            $hasRow = true;
            if (!empty($entry->clock_in)) {
                $hasClockIn = true;
            }
            if (!empty($entry->clock_out)) {
                $hasClockOut = true;
            }

            if (!empty($entry->clock_in) && !empty($entry->clock_out)) {
                $seconds = $this->calc->workedSeconds(
                    Carbon::parse($entry->clock_in),
                    Carbon::parse($entry->clock_out)
                );
                // Multi-shift day: first-in → last-out spans the gap between
                // shifts; the punched sessions' own total is the work done.
                if ((int) ($entry->shift_count ?? 0) > 1 && isset($entry->worked_hours)) {
                    $seconds = (int) round(((float) $entry->worked_hours) * 3600);
                }
                if ($seconds > $max) {
                    Log::warning('AttendanceDayResolver: session exceeds 48h, clamping', [
                        'entry_id' => $entry->id ?? null,
                    ]);
                    $seconds = $max;
                }
                if ($seconds > 0) {
                    $totalSeconds += $seconds;
                    // Multi-shift: only the primary shift's work classifies the day.
                    $classifySeconds += $this->calc->primaryWorkedSeconds($entry, $seconds);
                    $completed = true;
                }
            }

            $late += abs((int) ($entry->late_minutes ?? 0));
            $overtime += abs((int) ($entry->overtime_minutes ?? 0));
            $early += abs((int) ($entry->early_departure_minutes ?? 0));

            if (!empty($entry->scheduled_shift_start) && !empty($entry->scheduled_shift_end)) {
                $expected = max($expected, $this->calc->expectedWorkSeconds([
                    'start_time' => $entry->scheduled_shift_start,
                    'end_time' => $entry->scheduled_shift_end,
                ]));
            }

            if (!empty($entry->is_regularized)) {
                $isRegularized = true;
            }

            if (!empty($entry->effective_status)) {
                $effectiveStatus = $entry->effective_status;
            }

            $rowIsManual = (($entry->attendance_type ?? null) === 'manual') || !empty($entry->marked_by ?? null);
            if ($rowIsManual) {
                $isManual = true;
            }
            $rowStatus = $rowIsManual
                ? ($entry->attendance_status ?? null)
                : ($entry->effective_status ?? null);
            if (!empty($rowStatus)) {
                $persistedStatus = $rowStatus;
            }
        }

        return [
            'worked_hours' => $this->calc->decimalHours($totalSeconds),
            'worked_seconds' => $totalSeconds,
            'classify_hours' => $this->calc->decimalHours($classifySeconds),
            'late_minutes' => $late,
            'overtime_minutes' => $overtime,
            'early_departure_minutes' => $early,
            'expected_seconds' => $expected,
            'completed' => $completed,
            'has_clock_in' => $hasClockIn,
            'has_clock_out' => $hasClockOut,
            'has_row' => $hasRow,
            'is_manual' => $isManual,
            'is_regularized' => $isRegularized,
            'effective_status' => $effectiveStatus,
            'persisted_status' => $persistedStatus,
        ];
    }

    private function leaveDetailFor(Carbon $date, iterable $leaves, array $leaveDetail): string
    {
        foreach ($leaves as $leave) {
            if ($date->betweenIncluded(Carbon::parse($leave->start_date), Carbon::parse($leave->end_date))) {
                return $leaveDetail[$leave->id] ?? 'paid';
            }
        }
        return 'paid';
    }
}
