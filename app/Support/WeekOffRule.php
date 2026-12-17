<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * "Which weeks of the month" for a weekly (day_based) week-off.
 *
 * weeks_of_month is a list of 1-5 and/or "last"; empty / NULL = every week.
 * Week n of a month = dates 7n-6 .. 7n, so the 2nd Saturday is the Saturday
 * falling on date 8-14. "last" = the last such weekday of the month (date
 * within the final 7 days), which works for 4- and 5-week months alike.
 */
class WeekOffRule
{
    public const LAST = 'last';

    /** @var list<int|string> */
    public const OPTIONS = [1, 2, 3, 4, 5, self::LAST];

    /**
     * Normalise a stored / posted value (JSON string, array or null) to a
     * sorted unique list of ints 1-5 plus "last". Empty list = every week.
     *
     * @return list<int|string>
     */
    public static function normalize(mixed $weeks): array
    {
        if (is_string($weeks)) {
            $decoded = json_decode($weeks, true);
            // JSON (stored column) or a plain "2,4" / "last" list (Assign Shift select)
            $weeks = is_array($decoded) ? $decoded : explode(',', $weeks);
        }
        if (! is_array($weeks)) {
            return [];
        }

        $nums = [];
        $last = false;
        foreach ($weeks as $w) {
            if (is_string($w) && strtolower(trim($w)) === self::LAST) {
                $last = true;
            } elseif (is_numeric($w) && (int) $w >= 1 && (int) $w <= 5) {
                $nums[(int) $w] = true;
            }
        }
        ksort($nums);
        $out = array_keys($nums);
        if ($last) {
            $out[] = self::LAST;
        }

        return $out;
    }

    /** Null for "every week", else the normalised list — the value to store. */
    public static function forStorage(mixed $weeks): ?array
    {
        $list = self::normalize($weeks);

        return $list === [] ? null : $list;
    }

    public static function everyWeek(mixed $weeks): bool
    {
        return self::normalize($weeks) === [];
    }

    /** 1-5: which occurrence of its weekday this date is in its month. */
    public static function weekOfMonth(Carbon $date): int
    {
        return intdiv($date->day - 1, 7) + 1;
    }

    /** The last occurrence of its weekday in the month. */
    public static function isLastOfMonth(Carbon $date): bool
    {
        return $date->day + 7 > $date->daysInMonth;
    }

    /** Does a rule with these weeks cover $date (weekday already matched)? */
    public static function coversWeek(mixed $weeks, Carbon $date): bool
    {
        $list = self::normalize($weeks);
        if ($list === []) {
            return true;
        }
        if (in_array(self::weekOfMonth($date), $list, true)) {
            return true;
        }

        return in_array(self::LAST, $list, true) && self::isLastOfMonth($date);
    }

    /** "2nd & 4th", "1st, 3rd & last", "" for every week. */
    public static function weeksLabel(mixed $weeks): string
    {
        $parts = array_map(fn ($w) => $w === self::LAST ? 'last' : self::ordinal((int) $w), self::normalize($weeks));
        if (count($parts) <= 1) {
            return $parts[0] ?? '';
        }
        $tail = array_pop($parts);

        return implode(', ', $parts) . ' & ' . $tail;
    }

    /** "Saturday (2nd & 4th)" or "Sunday" for every week. */
    public static function label(string $dayName, mixed $weeks): string
    {
        $weeksLabel = self::weeksLabel($weeks);

        return $weeksLabel === '' ? $dayName : "{$dayName} ({$weeksLabel})";
    }

    /**
     * The dates (Y-m-d) in a month that this weekly rule makes a day off.
     *
     * @return list<string>
     */
    public static function datesInMonth(string $dayName, mixed $weeks, int $year, int $month): array
    {
        $dates = [];
        $d = Carbon::create($year, $month, 1)->startOfDay();
        $end = $d->copy()->endOfMonth();
        for (; $d->lte($end); $d->addDay()) {
            if (strcasecmp($d->format('l'), $dayName) === 0 && self::coversWeek($weeks, $d)) {
                $dates[] = $d->format('Y-m-d');
            }
        }

        return $dates;
    }

    /**
     * Add the "weeks of the month" condition to a query on day_based week-off
     * rows for one date (same rule as coversWeek(), in SQL): NULL / [] = every
     * week, else the date's week number or "last" must be in the list.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    public static function whereCoversDate($query, Carbon $date, string $column = 'weeks_of_month'): void
    {
        $week = self::weekOfMonth($date);
        $isLast = self::isLastOfMonth($date);

        $query->where(function ($q) use ($column, $week, $isLast) {
            $q->whereNull($column)
                ->orWhereRaw("JSON_LENGTH({$column}) = 0")
                ->orWhereRaw("JSON_CONTAINS({$column}, ?)", [(string) $week]);
            if ($isLast) {
                $q->orWhereRaw("JSON_CONTAINS({$column}, ?)", ['"' . self::LAST . '"']);
            }
        });
    }

    /**
     * Plain SQL fragment of whereCoversDate() for a raw query whose date is a
     * SQL expression (e.g. a calendar column `d.date`).
     */
    public static function sqlCoversDateExpr(string $column, string $dateExpr): string
    {
        $week = "(FLOOR((DAY({$dateExpr}) - 1) / 7) + 1)";
        $last = "(DAY({$dateExpr}) + 7 > DAY(LAST_DAY({$dateExpr})))";

        return "({$column} IS NULL OR JSON_LENGTH({$column}) = 0"
            . " OR JSON_CONTAINS({$column}, CAST({$week} AS CHAR))"
            . " OR ({$last} AND JSON_CONTAINS({$column}, '\"" . self::LAST . "\"')))";
    }

    private static function ordinal(int $n): string
    {
        return $n . match ($n) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
}
