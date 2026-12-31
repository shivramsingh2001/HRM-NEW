<?php

namespace Tests\Feature;

use App\Services\FieldTracking\TrackingDaySummary;
use App\Services\FieldTracking\TravelDistanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** attendance_tracking_daily: same km as the reports, short route, never overwritten with less. Shared dev DB, rolled back. */
class FieldTrackingDailySummaryTest extends TestCase
{
    private const DATE = '2019-05-06'; // no real data that old

    private int $tenant;

    private int $user;

    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('attendance_tracking_daily')) {
            $this->markTestSkipped('Run migration 2026_12_30_000005 first.');
        }
        DB::beginTransaction();
        $row = DB::table('users')->whereNotNull('tenant_id')->orderBy('id')->first(['id', 'tenant_id']);
        [$this->user, $this->tenant] = [(int) $row->id, (int) $row->tenant_id];
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function trackingSession(int $seq = 1, string $date = self::DATE): int
    {
        return (int) DB::table('attendance_tracking_sessions')->insertGetId(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'date' => $date,
            'punch_in_id' => 990000000 + $seq + (int) str_replace('-', '', $date), 'session_seq' => $seq, 'started_at' => "{$date} 09:00:00", 'status' => 'closed']);
    }

    /** @param list<array{0:string,1:float,2:float}> $points [date time, lat, long] */
    private function points(int $session, array $points): void
    {
        DB::table(\App\Models\AttendanceTrackingPoint::table())->insert(array_map(fn (array $p) => ['tenant_id' => $this->tenant, 'user_id' => $this->user, 'session_id' => $session,
            'point_id' => 'phpunit'.$this->point++, 'track_time' => $p[0], 'lat' => $p[1], 'long' => $p[2]], $points));
    }

    private function row(string $date = self::DATE): ?object
    {
        return DB::table('attendance_tracking_daily')->where(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'date' => $date])->first();
    }

    public function test_a_day_with_two_sessions_becomes_one_row_with_the_report_km(): void
    {
        [$morning, $evening] = [$this->trackingSession(1), $this->trackingSession(2)];
        $this->points($morning, [['2019-05-06 09:00:00', 0, 0], ['2019-05-06 09:01:00', 26.90, 75.80], ['2019-05-06 09:20:00', 26.91, 75.80]]);
        $this->points($evening, [['2019-05-06 15:00:00', 26.91, 75.81], ['2019-05-07 01:30:00', 26.93, 75.81]]); // night shift: ends the next day

        $this->assertSame(['saved' => 1, 'kept' => 0], app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE));
        $row = $this->row();
        $report = app(TravelDistanceService::class)->kmFromPoints($this->tenant, [$this->user], self::DATE, self::DATE)[$this->user][self::DATE];
        $this->assertGreaterThan(4, $report);
        $this->assertEqualsWithDelta($report, (float) $row->km, 0.001);
        $this->assertSame([5, '2019-05-06 09:00:00', '2019-05-07 01:30:00'], [(int) $row->point_count, $row->first_at, $row->last_at]);
        $this->assertSame([26.9, 26.93], [(float) $row->first_lat, (float) $row->last_lat], 'a 0,0 fix is no place');

        $route = json_decode($row->route, true);
        $this->assertSame([$morning, $evening], array_column($route, 's'));
        $this->assertCount(2, $route[0]['p'], 'without the 0,0 point');
        $this->assertSame([25.5 * 3600, 26.93, 75.81], [(float) $route[1]['p'][1][0], $route[1]['p'][1][1], $route[1]['p'][1][2]]);
    }

    public function test_late_points_are_added_and_archived_points_never_shrink_a_day(): void
    {
        $service = app(TrackingDaySummary::class);
        $session = $this->trackingSession();
        $this->points($session, [['2019-05-06 09:00:00', 26.90, 75.80], ['2019-05-06 10:00:00', 26.91, 75.80]]);
        $service->summarize($this->tenant, self::DATE);
        $before = (float) $this->row()->km;

        $this->points($session, [['2019-05-06 11:00:00', 26.95, 75.80]]);
        $service->summarize($this->tenant, self::DATE);
        $full = $this->row();
        $this->assertGreaterThan($before, (float) $full->km);
        $this->assertSame([], $service->differences($this->tenant, self::DATE));

        DB::table(\App\Models\AttendanceTrackingPoint::table())->where('session_id', $session)->where('track_time', '<', '2019-05-06 10:30:00')->delete();
        $this->assertSame(['saved' => 0, 'kept' => 1], $service->summarize($this->tenant, self::DATE));
        DB::table(\App\Models\AttendanceTrackingPoint::table())->where('session_id', $session)->delete();
        $service->summarize($this->tenant, self::DATE);
        $this->assertEquals($full, $this->row());
    }

    public function test_command_saves_verifies_and_leaves_today_alone(): void
    {
        $this->points($this->trackingSession(), [['2019-05-06 09:00:00', 26.90, 75.80], ['2019-05-06 10:00:00', 26.91, 75.80]]);
        $today = today()->toDateString();
        $this->points($this->trackingSession(1, $today), [["{$today} 00:00:01", 26.90, 75.80]]);
        $only = ['--tenant' => $this->tenant, '--from' => self::DATE, '--to' => self::DATE];

        $this->artisan('field-tracking:summarize', $only + ['--verify' => true])->expectsOutputToContain('saved nothing')->assertFailed();
        $this->assertNull($this->row(), 'verify writes nothing');
        $this->artisan('field-tracking:summarize', $only)->expectsOutputToContain('1 employee-day(s) saved')->assertSuccessful();
        $this->artisan('field-tracking:summarize', $only + ['--verify' => true])->expectsOutputToContain('0 difference(s)')->assertSuccessful();
        $this->artisan('field-tracking:summarize', ['--tenant' => $this->tenant, '--from' => $today, '--to' => $today])->assertSuccessful();
        $this->assertNull($this->row($today), 'today is not finished');
        $this->artisan('field-tracking:summarize', ['--from' => '06-05-2019'])->assertExitCode(2);
    }

    public function test_it_runs_every_night_before_old_points_are_pruned(): void
    {
        $times = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->mapWithKeys(fn ($e) => [preg_replace('/.*(field-tracking:[a-z-]+).*/', '$1', (string) $e->command) => $e->expression]);
        $this->assertSame(['20 1 * * *', '45 3 * * *'], [$times['field-tracking:summarize'], $times['field-tracking:sweep-sessions']]);
    }
}
