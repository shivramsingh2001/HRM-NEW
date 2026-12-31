<?php

namespace App\Services\FieldTracking;

use Illuminate\Support\Facades\DB;

/**
 * Writes attendance_tracking_daily: one row per employee per day from that day's GPS points.
 * The km come from the same points and the same rule as the reports (TravelDistanceService::days(), routeKm()).
 *
 * `route` = [{"s": session id, "p": [[seconds since 00:00 of `date`, lat, long], ...]}, ...], at most
 * config('location.daily_route_points') points in all; seconds go past 86400 for a night shift.
 *
 * A day is computed again as often as needed, but a stored row is never replaced by one with FEWER points:
 * then the raw points were already (partly) archived and the stored row is the better one.
 */
class TrackingDaySummary
{
    public function __construct(private TravelDistanceService $distance, private RouteThinner $thinner) {}

    /** @return array{saved:int, kept:int} employees written / left as they are because the stored row has more points */
    public function summarize(int $tenantId, string $date): array
    {
        $stored = DB::table('attendance_tracking_daily')->where('tenant_id', $tenantId)->where('date', $date)->pluck('point_count', 'user_id');
        [$rows, $kept] = [[], 0];

        foreach ($this->distance->days($tenantId, $this->usersOn($tenantId, $date), $date, $date, true) as [$userId, , $points]) {
            if (count($points) < (int) ($stored[$userId] ?? 0)) {
                $kept++;

                continue;
            }
            $rows[] = ['tenant_id' => $tenantId, 'user_id' => $userId, 'date' => $date] + $this->row($date, $points);
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('attendance_tracking_daily')->upsert($chunk, ['tenant_id', 'user_id', 'date'], ['km', 'point_count', 'first_at', 'first_lat',
                'first_long', 'last_at', 'last_lat', 'last_long', 'route', 'computed_at']);
        }

        return ['saved' => count($rows), 'kept' => $kept];
    }

    /**
     * Compares the stored km with what the reports calculate from the raw points now.
     *
     * @return list<array{user_id:int, stored:?float, report:float}> the differences; stored = null: no row yet
     */
    public function differences(int $tenantId, string $date): array
    {
        $stored = DB::table('attendance_tracking_daily')->where('tenant_id', $tenantId)->where('date', $date)->pluck('km', 'user_id');
        $different = [];
        foreach ($this->distance->kmFromPoints($tenantId, $this->usersOn($tenantId, $date), $date, $date) as $userId => $days) {
            $km = isset($stored[$userId]) ? (float) $stored[$userId] : null;
            if ($km === null || abs($km - $days[$date]) > 0.005) {
                $different[] = ['user_id' => $userId, 'stored' => $km, 'report' => $days[$date]];
            }
        }

        return $different;
    }

    /** @return list<int> */
    private function usersOn(int $tenantId, string $date): array
    {
        return DB::table('attendance_tracking_sessions')->where('tenant_id', $tenantId)->where('date', $date)
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  non-empty-list<array{0:mixed,1:mixed,2:string,3:int}>  $points  [lat, long, track_time, session id] in travel order
     * @return array<string, mixed>
     */
    private function row(string $date, array $points): array
    {
        $midnight = strtotime($date.' 00:00:00');
        $trails = [];
        foreach ($points as [$lat, $long, $time, $session]) {
            if ($this->distance->isFix($lat, $long)) {
                $trails[$session][] = [strtotime($time) - $midnight, round((float) $lat, 5), round((float) $long, 5)];
            }
        }
        $fixes = array_values(array_filter($points, fn (array $p) => $this->distance->isFix($p[0], $p[1])));
        $first = $fixes[0] ?? null;
        $last = $fixes ? $fixes[count($fixes) - 1] : null;

        $route = [];
        foreach ($this->thinner->thin($trails, (int) config('location.daily_route_points', 120)) as $session => $trail) {
            $route[] = ['s' => $session, 'p' => $trail];
        }

        return [
            'km' => $this->distance->routeKm($points),
            'point_count' => count($points),
            'first_at' => $points[0][2],
            'first_lat' => $first[0] ?? null,
            'first_long' => $first[1] ?? null,
            'last_at' => $points[count($points) - 1][2],
            'last_lat' => $last[0] ?? null,
            'last_long' => $last[1] ?? null,
            'route' => json_encode($route, JSON_PRESERVE_ZERO_FRACTION),
            'computed_at' => now()->format('Y-m-d H:i:s'),
        ];
    }
}
