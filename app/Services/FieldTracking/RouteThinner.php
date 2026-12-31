<?php

namespace App\Services\FieldTracking;

/**
 * Shortens a GPS route to at most a given number of points and keeps its shape (Douglas-Peucker):
 * a point stays when the route would otherwise move by more than the tolerance; the tolerance grows
 * until the route is short enough. Only for drawing: the km come from all points (TravelDistanceService).
 */
class RouteThinner
{
    private const START_TOLERANCE_METRES = 10.0;

    /**
     * @param  array<int|string, list<array{0:int,1:float,2:float}>>  $trails  one list of [time, lat, long] per session
     * @return array<int|string, list<array{0:int,1:float,2:float}>> same keys; the first and last point of a trail always stay
     */
    public function thin(array $trails, int $max): array
    {
        $tolerance = self::START_TOLERANCE_METRES;
        // 25 doublings is more than the size of the earth, so only the ends of each trail are left by then.
        for ($i = 0; $i < 25 && array_sum(array_map('count', $trails)) > $max; $i++) {
            $trails = array_map(fn (array $trail) => $this->simplify($trail, $tolerance), $trails);
            $tolerance *= 2;
        }

        return $trails;
    }

    /**
     * @param  list<array{0:int,1:float,2:float}>  $trail
     * @return list<array{0:int,1:float,2:float}>
     */
    private function simplify(array $trail, float $tolerance): array
    {
        $last = count($trail) - 1;
        if ($last < 2) {
            return $trail;
        }
        // Flat metres around the first point: exact enough for one day's travel.
        $perLong = 111320 * cos(deg2rad($trail[0][1]));
        $xy = array_map(fn (array $p) => [($p[2] - $trail[0][2]) * $perLong, ($p[1] - $trail[0][1]) * 111320], $trail);

        $keep = [0 => true, $last => true];
        $stack = [[0, $last]];
        while ($stack) {
            [$from, $to] = array_pop($stack);
            [$far, $distance] = [0, 0.0];
            for ($i = $from + 1; $i < $to; $i++) {
                $d = $this->distance($xy[$i], $xy[$from], $xy[$to]);
                if ($d > $distance) {
                    [$far, $distance] = [$i, $d];
                }
            }
            if ($distance > $tolerance) {
                $keep[$far] = true;
                array_push($stack, [$from, $far], [$far, $to]);
            }
        }

        return array_values(array_intersect_key($trail, $keep));
    }

    /**
     * Distance of $p from the line piece $a-$b, in metres.
     *
     * @param  array{0:float,1:float}  $p
     * @param  array{0:float,1:float}  $a
     * @param  array{0:float,1:float}  $b
     */
    private function distance(array $p, array $a, array $b): float
    {
        [$dx, $dy] = [$b[0] - $a[0], $b[1] - $a[1]];
        $length = $dx * $dx + $dy * $dy;
        $t = $length > 0 ? max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $length)) : 0;

        return hypot($p[0] - $a[0] - $t * $dx, $p[1] - $a[1] - $t * $dy);
    }
}
