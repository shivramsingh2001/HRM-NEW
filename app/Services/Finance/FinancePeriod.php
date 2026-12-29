<?php

namespace App\Services\Finance;

use Carbon\CarbonImmutable;

/**
 * The dates of a finance report. A period is written as `fy:2026` (Apr 2026 – Mar
 * 2027), `h:2026-1` and `q:2026-3` (halves / quarters of that financial year),
 * `m:2026-12`, `cy:2026` (Jan – Dec) or `custom` with two dates.
 */
final class FinancePeriod
{
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {
    }

    /** What was asked for; the current financial year when it makes no sense. Two dates without a period are a custom one. */
    public static function from(mixed $key, mixed $start = null, mixed $end = null): self
    {
        $key = is_string($key) ? $key : '';

        return ($key === '' || $key === 'custom' ? self::custom($start, $end) : self::parse($key)) ?? self::current();
    }

    public static function current(): self
    {
        return self::financialYear(self::yearOf(CarbonImmutable::now()));
    }

    /** @return array<string, array<string, string>> group => [key => label], newest first */
    public static function options(): array
    {
        $now = CarbonImmutable::now()->startOfMonth();
        $year = self::yearOf($now);
        $halves = $quarters = [];
        foreach ([$year, $year - 1] as $y) {
            foreach ([2, 1] as $n) {
                $halves[] = self::part('h', $y, $n, 6);
            }
            foreach ([4, 3, 2, 1] as $n) {
                $quarters[] = self::part('q', $y, $n, 3);
            }
        }
        $groups = [
            'Financial Year' => array_map(fn ($i) => self::financialYear($year - $i), range(0, 3)),
            'Half Year' => $halves,
            'Quarter' => $quarters,
            'Month' => array_map(fn ($i) => self::month($now->subMonths($i)), range(0, 14)),
            'Calendar Year' => array_map(fn ($i) => self::calendarYear($now->year - $i), range(0, 3)),
        ];

        return array_map(fn (array $periods) => collect($periods)->filter(fn (self $p) => $p->from <= $now)
            ->mapWithKeys(fn (self $p) => [$p->key => $p->label])->all(), $groups);
    }

    private static function parse(string $key): ?self
    {
        return match (true) {
            (bool) preg_match('/^fy:(20\d{2})$/', $key, $m) => self::financialYear((int) $m[1]),
            (bool) preg_match('/^cy:(20\d{2})$/', $key, $m) => self::calendarYear((int) $m[1]),
            (bool) preg_match('/^h:(20\d{2})-([12])$/', $key, $m) => self::part('h', (int) $m[1], (int) $m[2], 6),
            (bool) preg_match('/^q:(20\d{2})-([1-4])$/', $key, $m) => self::part('q', (int) $m[1], (int) $m[2], 3),
            (bool) preg_match('/^m:(20\d{2})-(0[1-9]|1[0-2])$/', $key, $m) => self::month(CarbonImmutable::create((int) $m[1], (int) $m[2])),
            default => null,
        };
    }

    private static function custom(mixed $start, mixed $end): ?self
    {
        $date = function (mixed $v): ?CarbonImmutable {
            return is_string($v) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]) : null;
        };
        [$from, $to] = [$date($start), $date($end)];
        if (! $from || ! $to) {
            return null;
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return new self('custom', $from->format('d M Y').' – '.$to->format('d M Y'), $from, $to);
    }

    /** The year a financial year starts in. */
    private static function yearOf(CarbonImmutable $date): int
    {
        return $date->month >= 4 ? $date->year : $date->year - 1;
    }

    private static function financialYear(int $year): self
    {
        return self::months("fy:{$year}", 'FY '.self::span($year), CarbonImmutable::create($year, 4), 12);
    }

    private static function calendarYear(int $year): self
    {
        return self::months("cy:{$year}", "Jan – Dec {$year}", CarbonImmutable::create($year, 1), 12);
    }

    private static function month(CarbonImmutable $month): self
    {
        return self::months('m:'.$month->format('Y-m'), $month->format('F Y'), $month, 1);
    }

    private static function part(string $kind, int $year, int $n, int $months): self
    {
        $from = CarbonImmutable::create($year, 4)->addMonths(($n - 1) * $months);

        return self::months("{$kind}:{$year}-{$n}", strtoupper($kind).$n.' FY '.self::span($year).' ('.$from->format('M').' – '.$from->addMonths($months - 1)->format('M Y').')', $from, $months);
    }

    private static function months(string $key, string $label, CarbonImmutable $from, int $months): self
    {
        return new self($key, $label, $from, $from->addMonths($months)->subDay());
    }

    private static function span(int $year): string
    {
        return $year.'-'.substr((string) ($year + 1), 2);
    }
}
