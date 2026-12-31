<?php

namespace App\Services\FieldTracking;

use App\Models\AttendanceTrackingPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Distance an employee travelled, from their field-tracking GPS points
 * (attendance_tracking_points). One day = every tracking session whose
 * `date` is that day, walked in track_time order — the same route the
 * attendance sessions map draws, so the report and the map agree.
 *
 * Used by the Daywise and Monthly Summary attendance reports and the
 * attendance sessions page.
 */
class TravelDistanceService
{
    /** Days this old are finished: field-tracking:summarize (last 3 days, nightly) does not change them any more. */
    private const SETTLED_DAYS = 4;

    /** GPS jitter: hops shorter than this (metres) are not counted. */
    private const MIN_HOP_METRES = 10;

    /** Field tracking is a paid add-on — no distance column without it. */
    public function enabledFor(int $tenantId): bool
    {
        return (bool) DB::table('tenants')->where('id', $tenantId)->value('field_tracking_enabled');
    }

    /**
     * Kilometres travelled per employee per day in [$from, $to] (Y-m-d).
     * Days without GPS points are absent from the result. Finished days are read from
     * attendance_tracking_daily, so their km stay after the raw points are archived; new days
     * and finished days not saved there yet are calculated from the points.
     *
     * @param  iterable<int>  $userIds
     * @return array<int, array<string, float>> user_id => [Y-m-d => km]
     */
    public function kmByUserAndDate(int $tenantId, iterable $userIds, string $from, string $to): array
    {
        $settled = today()->subDays(self::SETTLED_DAYS)->toDateString();
        $userIds = collect($userIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($from > $settled || ! self::hasDailyTable()) {
            return $this->kmFromPoints($tenantId, $userIds, $from, $to);
        }

        $until = min($to, $settled);
        $result = $this->savedKm($tenantId, $userIds, $from, $until);
        $rest = [];
        foreach ($this->daysNotSaved($tenantId, $userIds, $from, $until) as $date => $people) {
            $rest[] = $this->kmFromPoints($tenantId, $people, $date, $date);
        }
        if ($to > $settled) {
            $rest[] = $this->kmFromPoints($tenantId, $userIds, Carbon::parse($settled)->addDay()->toDateString(), $to);
        }
        foreach ($rest as $people) {
            foreach ($people as $userId => $days) {
                $result[$userId] = ($result[$userId] ?? []) + $days;
            }
        }

        return $result;
    }

    /** False only between a deploy and its migration: then everything is calculated from the points. */
    public static function hasDailyTable(): bool
    {
        static $exists = false;

        return $exists = $exists || Schema::hasTable('attendance_tracking_daily');
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, float>>
     */
    private function savedKm(int $tenantId, array $userIds, string $from, string $to): array
    {
        $result = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $rows = DB::table('attendance_tracking_daily')->where('tenant_id', $tenantId)->whereIn('user_id', $chunk)
                ->whereBetween('date', [$from, $to])->orderBy('date')->get(['user_id', 'date', 'km']);
            foreach ($rows as $row) {
                $result[(int) $row->user_id][substr((string) $row->date, 0, 10)] = (float) $row->km;
            }
        }

        return $result;
    }

    /**
     * Finished days that have GPS points but no saved row (older days before the first field-tracking:summarize --from).
     *
     * @param  list<int>  $userIds
     * @return array<string, list<int>> Y-m-d => user ids
     */
    private function daysNotSaved(int $tenantId, array $userIds, string $from, string $to): array
    {
        $missing = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $rows = DB::table('attendance_tracking_sessions as s')
                ->leftJoin('attendance_tracking_daily as d', fn ($join) => $join->on('d.tenant_id', '=', 's.tenant_id')->on('d.user_id', '=', 's.user_id')->on('d.date', '=', 's.date'))
                ->where('s.tenant_id', $tenantId)->whereIn('s.user_id', $chunk)->whereBetween('s.date', [$from, $to])->whereNull('d.id')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from(AttendanceTrackingPoint::table().' as p')->whereColumn('p.tenant_id', 's.tenant_id')->whereColumn('p.session_id', 's.id'))
                ->distinct()->get(['s.user_id', 's.date']);
            foreach ($rows as $row) {
                $missing[substr((string) $row->date, 0, 10)][] = (int) $row->user_id;
            }
        }

        return $missing;
    }

    /**
     * The same, always calculated from the raw points.
     *
     * @param  iterable<int>  $userIds
     * @return array<int, array<string, float>> user_id => [Y-m-d => km]
     */
    public function kmFromPoints(int $tenantId, iterable $userIds, string $from, string $to): array
    {
        $result = [];
        foreach ($this->days($tenantId, $userIds, $from, $to) as [$userId, $date, $points]) {
            $result[$userId][$date] = $this->routeKm($points);
        }

        return $result;
    }

    /**
     * The GPS points of every employee-day in [$from, $to], one employee-day at a time.
     *
     * @param  iterable<int>  $userIds
     * @return \Generator<int, array{0:int, 1:string, 2:non-empty-list<array{0:mixed,1:mixed,2:string,3:int}>}>
     *         [user_id, Y-m-d, [[lat, long, track_time, session id], ...] in travel order]; time and session
     *         are only read with $details (a month of a big company is millions of rows, the reports need lat / long)
     */
    public function days(int $tenantId, iterable $userIds, string $from, string $to, bool $details = false): \Generator
    {
        foreach (array_chunk(array_values(array_unique(array_map('intval', collect($userIds)->all()))), 500) as $chunk) {
            $rows = DB::table(AttendanceTrackingPoint::table().' as p')
                ->join('attendance_tracking_sessions as s', 's.id', '=', 'p.session_id')
                ->where('s.tenant_id', $tenantId)
                ->where('p.tenant_id', $tenantId)
                ->whereIn('s.user_id', $chunk)
                ->whereBetween('s.date', [$from, $to])
                ->orderBy('s.user_id')
                ->orderBy('s.date')
                ->orderBy('p.track_time')
                ->orderBy('p.id') // several points of one second: always the same order, so always the same km
                ->select('s.user_id', 's.date', 'p.lat', 'p.long')
                ->when($details, fn ($q) => $q->addSelect('p.track_time', 'p.session_id'))
                ->cursor();

            $key = null;
            $points = [];
            foreach ($rows as $row) {
                $rowKey = $row->user_id.'|'.$row->date;
                if ($rowKey !== $key) {
                    if ($points) {
                        yield $this->day((string) $key, $points);
                    }
                    [$key, $points] = [$rowKey, []];
                }
                $points[] = [$row->lat, $row->long, (string) ($row->track_time ?? ''), (int) ($row->session_id ?? 0)];
            }
            if ($points) {
                yield $this->day((string) $key, $points);
            }
        }
    }

    /** A real position: not missing and not 0,0 (phone had no GPS). */
    public function isFix(mixed $lat, mixed $long): bool
    {
        return is_numeric($lat) && is_numeric($long) && ! ((float) $lat == 0.0 && (float) $long == 0.0);
    }

    /**
     * Route length in km over [lat, long] pairs in travel order. Skips
     * missing / 0,0 fixes and hops under MIN_HOP_METRES (GPS jitter).
     *
     * @param  iterable<array{0:mixed,1:mixed,2?:mixed,3?:mixed}>  $points
     */
    public function routeKm(iterable $points): float
    {
        $metres = 0.0;
        $previous = null;

        foreach ($points as [$lat, $long]) {
            if (! $this->isFix($lat, $long)) {
                continue;
            }

            $point = [deg2rad((float) $lat), deg2rad((float) $long)];

            if ($previous !== null) {
                $a = sin(($point[0] - $previous[0]) / 2) ** 2
                    + cos($previous[0]) * cos($point[0]) * sin(($point[1] - $previous[1]) / 2) ** 2;
                $hop = 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));

                if ($hop < self::MIN_HOP_METRES) {
                    continue;
                }

                $metres += $hop;
            }

            $previous = $point;
        }

        return round($metres / 1000, 2);
    }

    /**
     * @param  non-empty-list<array{0:mixed,1:mixed,2:string,3:int}>  $points
     * @return array{0:int, 1:string, 2:non-empty-list<array{0:mixed,1:mixed,2:string,3:int}>}
     */
    private function day(string $key, array $points): array
    {
        [$userId, $date] = explode('|', $key, 2);

        return [(int) $userId, substr($date, 0, 10), $points];
    }
}
