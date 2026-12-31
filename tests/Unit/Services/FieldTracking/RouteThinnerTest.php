<?php

namespace Tests\Unit\Services\FieldTracking;

use App\Services\FieldTracking\RouteThinner;
use PHPUnit\Framework\TestCase;

class RouteThinnerTest extends TestCase
{
    public function test_a_short_route_is_not_touched(): void
    {
        $trails = [7 => [[0, 26.9, 75.8], [60, 26.9, 75.8], [120, 26.91, 75.8]]];
        $this->assertSame($trails, (new RouteThinner)->thin($trails, 3));
    }

    public function test_the_corner_and_the_ends_stay(): void
    {
        $trail = [];
        for ($i = 0; $i <= 100; $i++) { // 100 steps north, then 100 east
            $trail[] = [$i, 26.9 + $i * 0.0001, 75.8];
        }
        for ($i = 1; $i <= 100; $i++) {
            $trail[] = [100 + $i, 26.91, 75.8 + $i * 0.0001];
        }
        $this->assertSame([5 => [$trail[0], $trail[100], $trail[200]]], (new RouteThinner)->thin([5 => $trail], 50));
    }

    public function test_never_more_than_the_maximum_and_every_session_keeps_its_ends(): void
    {
        mt_srand(3);
        $trails = [];
        foreach ([1, 2] as $session) {
            [$lat, $long] = [26.9, 75.8];
            for ($i = 0; $i < 3000; $i++) {
                $lat += mt_rand(-10, 10) / 10000;
                $long += mt_rand(-10, 10) / 10000;
                $trails[$session][] = [$i, $lat, $long];
            }
        }
        $thin = (new RouteThinner)->thin($trails, 120);
        $this->assertLessThanOrEqual(120, count($thin[1]) + count($thin[2]));
        $this->assertGreaterThan(30, count($thin[1]) + count($thin[2]));
        $this->assertSame([$trails[2][0], $trails[2][2999]], [$thin[2][0], $thin[2][count($thin[2]) - 1]]);
    }
}
