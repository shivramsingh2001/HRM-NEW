<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Which month the performance pages open on, and how far a running month is
 * scored. Daily scores are calculated at 02:30 for the previous day
 * (performance:calculate-daily), so the latest scored day is yesterday: the
 * pages open on yesterday's month — the current month every day except the
 * 1st, when the new month has no scores yet and they stay on the month just
 * finished. A running month's monthly row is a month-to-date rollup, refreshed
 * nightly (performance:rollup-monthly --month=<this month> --force at 03:15).
 */
final class PerformanceMonth
{
    /** Default month (Y-m) for the performance pages: the month of the latest scored day. */
    public static function default(): string
    {
        return Carbon::yesterday()->format('Y-m');
    }

    /**
     * For a month still in progress, the last scored day (Y-m-d) — shown as
     * "Month to date, scored up to …". Null for a finished month, or a month
     * with no scored days yet.
     */
    public static function scoredUpTo(string $month): ?string
    {
        $start = Carbon::parse($month . '-01')->startOfMonth();
        $yesterday = Carbon::yesterday();

        if ($start->gt($yesterday) || $start->copy()->endOfMonth()->startOfDay()->lte($yesterday)) {
            return null;
        }

        return $yesterday->toDateString();
    }

    /**
     * Should the monthly row be (re)built from the daily rows now? When there
     * is none, or the month is still running and the row wasn't refreshed
     * today — so a month-to-date row never sticks at its first view's numbers.
     */
    public static function needsRollup(?\App\Models\EmployeeKpiScore $row, string $month): bool
    {
        if (! $row) {
            return true;
        }
        if (! self::scoredUpTo($month)) {
            return false;
        }
        $calculatedAt = $row->getAttribute('calculated_at');

        return ! $calculatedAt || Carbon::parse($calculatedAt)->lt(Carbon::today());
    }
}
