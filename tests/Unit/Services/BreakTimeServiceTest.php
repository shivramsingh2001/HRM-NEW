<?php

namespace Tests\Unit\Services;

use App\Services\Attendance\BreakTimeService;
use App\Services\Attendance\PunchSessionCalculator;
use App\Services\FeatureService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Break time = gaps between one session's Out and the next session's In
 * (BreakTimeService::summarise, pure — no DB).
 */
class BreakTimeServiceTest extends TestCase
{
    private BreakTimeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $features = $this->createMock(FeatureService::class);
        $this->service = new BreakTimeService(new PunchSessionCalculator(), $features);
    }

    /** @param list<array{0:string,1:string}> $p  [direction, 'Y-m-d H:i'] */
    private function punches(array $p): Collection
    {
        return collect($p)->map(fn ($x) => (object) ['direction' => $x[0], 'punched_at' => $x[1] . ':00', 'timezone' => null]);
    }

    public function test_single_pair_has_no_break(): void
    {
        $r = $this->service->summarise($this->punches([['in', '2027-01-13 10:00'], ['out', '2027-01-13 19:00']]), '2027-01-13');

        $this->assertSame(0, $r['break_minutes']);
        $this->assertSame(0, $r['break_count']);
        $this->assertSame(540, $r['span_minutes']);
        $this->assertFalse($r['needs_review']);
    }

    public function test_one_break(): void
    {
        $r = $this->service->summarise($this->punches([
            ['in', '2027-01-13 10:02'], ['out', '2027-01-13 13:05'], ['in', '2027-01-13 13:45'], ['out', '2027-01-13 19:10'],
        ]), '2027-01-13');

        $this->assertSame(40, $r['break_minutes']);
        $this->assertSame(1, $r['break_count']);
        $this->assertSame(['start' => '2027-01-13 13:05:00', 'end' => '2027-01-13 13:45:00', 'minutes' => 40], $r['breaks'][0]);
        $this->assertSame(548, $r['span_minutes']); // 10:02 → 19:10
    }

    public function test_two_breaks_and_unordered_input(): void
    {
        $r = $this->service->summarise($this->punches([
            ['out', '2027-01-13 16:30'], ['in', '2027-01-13 10:00'], ['in', '2027-01-13 16:45'],
            ['out', '2027-01-13 13:00'], ['out', '2027-01-13 19:00'], ['in', '2027-01-13 13:40'],
        ]), '2027-01-13');

        $this->assertSame(55, $r['break_minutes']); // 40 + 15
        $this->assertSame(2, $r['break_count']);
    }

    public function test_break_on_a_night_shift_across_midnight(): void
    {
        $r = $this->service->summarise($this->punches([
            ['in', '2027-01-13 22:00'], ['out', '2027-01-13 23:50'], ['in', '2027-01-14 00:20'], ['out', '2027-01-14 06:00'],
        ]), '2027-01-13');

        $this->assertSame(30, $r['break_minutes']);
        $this->assertSame(1, $r['break_count']);
    }

    public function test_open_session_counts_breaks_so_far_and_has_no_span(): void
    {
        $r = $this->service->summarise($this->punches([
            ['in', '2027-01-13 10:00'], ['out', '2027-01-13 13:00'], ['in', '2027-01-13 13:30'],
        ]), '2027-01-13');

        $this->assertSame(30, $r['break_minutes']);
        $this->assertNull($r['span_minutes']);
        $this->assertNull($r['on_break_since']); // back at work
    }

    public function test_on_break_now_inside_the_shift(): void
    {
        $p = $this->punches([['in', '2027-01-13 10:00'], ['out', '2027-01-13 13:05']]);

        $r = $this->service->summarise($p, '2027-01-13', Carbon::parse('2027-01-13 19:00'), Carbon::parse('2027-01-13 13:20'));
        $this->assertSame('2027-01-13 13:05:00', $r['on_break_since']);

        // after the shift has ended: gone home, not on a break
        $r = $this->service->summarise($p, '2027-01-13', Carbon::parse('2027-01-13 19:00'), Carbon::parse('2027-01-13 19:30'));
        $this->assertNull($r['on_break_since']);

        // another day / no shift end known: never "on break"
        $this->assertNull($this->service->summarise($p, '2027-01-13', Carbon::parse('2027-01-13 19:00'), Carbon::parse('2027-01-14 11:00'))['on_break_since']);
        $this->assertNull($this->service->summarise($p, '2027-01-13', null, Carbon::parse('2027-01-13 13:20'))['on_break_since']);
    }

    public function test_missed_punch_is_flagged(): void
    {
        // forgot to punch back in after lunch: In, Out, Out
        $r = $this->service->summarise($this->punches([
            ['in', '2027-01-13 10:00'], ['out', '2027-01-13 13:00'], ['out', '2027-01-13 19:00'],
        ]), '2027-01-13');

        $this->assertTrue($r['needs_review']);
        $this->assertSame(0, $r['break_count']);
    }
}
