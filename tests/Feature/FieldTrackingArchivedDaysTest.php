<?php

namespace Tests\Feature;

use App\Models\AttendanceTrackingPoint;
use App\Services\FieldTracking\TrackHistory;
use App\Services\FieldTracking\TrackingDaySummary;
use App\Services\FieldTracking\TravelDistanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Reports and maps of old days work from attendance_tracking_daily once the raw points are archived. Rolled back. */
class FieldTrackingArchivedDaysTest extends TestCase
{
    private const DATE = '2019-05-06'; // no real data that old

    private int $tenant;

    private int $user;

    private int $attendance;

    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('attendance_tracking_daily')) {
            $this->markTestSkipped('Run migration 2026_12_30_000005 first.');
        }
        DB::beginTransaction();
        $row = DB::table('users')->whereNotNull('tenant_id')->where('status', 1)->orderBy('id')->first(['id', 'tenant_id']);
        [$this->user, $this->tenant] = [(int) $row->id, (int) $row->tenant_id];
        $this->attendance = $this->day(self::DATE);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    /** An attendance with one session of 5 points: four up to 23:00, one at 01:30 the next day. Returns the attendance id. */
    private function day(string $date): int
    {
        $next = date('Y-m-d', strtotime("{$date} +1 day"));
        $attendance = (int) DB::table('attendances')->insertGetId(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'date' => $date, 'clock_in' => "{$date} 09:00:00"]);
        $session = (int) DB::table('attendance_tracking_sessions')->insertGetId(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'date' => $date, 'attendance_id' => $attendance,
            'punch_in_id' => 980000000 + (int) str_replace('-', '', $date), 'session_seq' => 1, 'started_at' => "{$date} 09:00:00", 'status' => 'closed']);
        foreach ([["{$date} 09:00:00", 26.90], ["{$date} 10:00:00", 26.905], ["{$date} 11:00:00", 26.91], ["{$date} 23:00:00", 26.95], ["{$next} 01:30:00", 26.97]] as [$time, $lat]) {
            DB::table(\App\Models\AttendanceTrackingPoint::table())->insert(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'session_id' => $session, 'point_id' => 'phpunitA'.$this->point++,
                'track_time' => $time, 'lat' => $lat, 'long' => 75.8, 'address' => 'Test road', 'battery_per' => 50]);
        }

        return $attendance;
    }

    private function km(string $from = self::DATE, string $to = self::DATE): array
    {
        return app(TravelDistanceService::class)->kmByUserAndDate($this->tenant, [$this->user], $from, $to)[$this->user] ?? [];
    }

    private function archive(string $date = self::DATE): void
    {
        DB::table(\App\Models\AttendanceTrackingPoint::table())->whereIn('session_id', DB::table('attendance_tracking_sessions')->where('user_id', $this->user)->where('date', $date)->pluck('id'))->delete();
    }

    public function test_report_km_is_the_same_before_and_after_archiving(): void
    {
        $this->day('2019-05-07');
        $unsaved = $this->km(self::DATE, '2019-05-07');
        $this->assertCount(2, $unsaved, 'days not summarised yet come from the points');

        app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE); // only the first day is saved
        $this->assertEqualsWithDelta($unsaved, $this->km(self::DATE, '2019-05-07'), 0.001);
        $this->archive();
        $this->assertEqualsWithDelta($unsaved, $this->km(self::DATE, '2019-05-07'), 0.001);
        $this->assertSame([], app(TravelDistanceService::class)->kmFromPoints($this->tenant, [$this->user], self::DATE, self::DATE));
    }

    public function test_recent_days_are_always_calculated_from_the_points(): void
    {
        $yesterday = today()->subDay()->toDateString();
        $old = today()->subDays(4)->toDateString();
        foreach ([$yesterday, $old] as $date) {
            DB::table('attendance_tracking_daily')->where('user_id', $this->user)->where('date', $date)->delete();
            DB::table('attendance_tracking_daily')->insert(['tenant_id' => $this->tenant, 'user_id' => $this->user, 'date' => $date, 'km' => 777, 'point_count' => 1, 'first_at' => $date, 'first_lat' => 1, 'first_long' => 1, 'last_at' => $date, 'last_lat' => 1, 'last_long' => 1, 'route' => '[]', 'computed_at' => now()]);
        }
        $km = $this->km($old, $yesterday);
        $this->assertSame(777.0, $km[$old]);
        $this->assertNotSame(777.0, $km[$yesterday] ?? null);
    }

    public function test_the_map_gets_the_raw_points_and_after_archiving_the_saved_route(): void
    {
        app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE);
        $raw = app(TrackHistory::class)->forAttendance($this->attendance);
        $this->assertCount(5, $raw);
        $this->assertSame('Test road', $raw->first()->address);
        $this->assertNull(app(TrackHistory::class)->archivedDay($this->attendance));

        $this->archive();
        $history = new TrackHistory;
        $saved = $history->forAttendance($this->attendance);
        $this->assertInstanceOf(AttendanceTrackingPoint::class, $saved->first());
        $this->assertSame([5, 5], [$history->archivedDay($this->attendance)->point_count, $saved->count()]);
        $this->assertSame($raw->map(fn ($p) => [$p->track_time->format('Y-m-d H:i:s'), (float) $p->lat, (float) $p->long])->all(),
            $saved->map(fn ($p) => [$p->track_time->format('Y-m-d H:i:s'), (float) $p->lat, (float) $p->long])->all());
        $this->assertSame([gettype($raw->first()->lat), null, null], [gettype($saved->first()->lat), $saved->first()->address, $saved->first()->battery_per]);
        $this->assertCount(4, $history->forAttendance($this->attendance, self::DATE), 'one calendar day only, as before');
        $this->assertCount(5, $history->forAttendances([$this->attendance])[$this->attendance]);
    }

    public function test_a_half_archived_day_shows_the_whole_saved_route(): void
    {
        app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE);
        DB::table(\App\Models\AttendanceTrackingPoint::table())->where('user_id', $this->user)->whereBetween('track_time', [self::DATE.' 00:00:00', self::DATE.' 10:30:00'])->delete();
        $this->assertCount(5, (new TrackHistory)->forAttendance($this->attendance));
    }

    public function test_a_day_never_summarised_still_shows_its_points(): void
    {
        $this->assertCount(5, (new TrackHistory)->forAttendance($this->attendance));
    }

    /** @return array<string, string> JWT + device token, as the app sends them */
    private function mobileHeaders(): array
    {
        DB::table('users')->where('id', $this->user)->update(['last_login_token' => 'phpunit-device']);

        return ['Authorization' => 'Bearer '.auth('api')->login(\App\Models\User::findOrFail($this->user)), 'Device-Token' => 'phpunit-device'];
    }

    public function test_mobile_track_api_keeps_its_response_shape(): void
    {
        app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE);
        $headers = $this->mobileHeaders();
        $get = fn () => $this->getJson('/api/user/location/tracks?date='.self::DATE.'&user_id='.$this->user, $headers)->assertOk()->json('data');
        $before = $get();
        $this->archive();
        $after = $get();
        $this->assertCount(4, $before['location_tracks']);
        $this->assertCount(4, $after['location_tracks']);
        $this->assertSame([array_keys($before), $before['statistics']], [array_keys($after), $after['statistics']]);
        foreach ($before['location_tracks'] as $i => $track) {
            $saved = $after['location_tracks'][$i];
            $this->assertSame(array_keys($track), array_keys($saved));
            foreach (['track_time', 'latitude', 'longitude'] as $key) {
                $this->assertSame($track[$key], $saved[$key]);
            }
        }
    }

    public function test_sessions_page_of_an_archived_day(): void
    {
        $admin = \App\Models\User::where('tenant_id', $this->tenant)->where('role', 'admin')->where('status', 1)->firstOrFail();
        app(TrackingDaySummary::class)->summarize($this->tenant, self::DATE);
        $km = $this->km()[self::DATE];
        $open = fn () => $this->actingAs($admin)->get(route('attendance.sessions', ['user_id' => encrypt($this->user), 'date' => self::DATE]));

        $before = $open()->assertOk()->assertViewHas('hasTracks', true)->viewData('statistics');
        $this->archive();
        $this->app->forgetInstance(TrackHistory::class);
        $page = $open()->assertOk()->assertViewHas('hasTracks', true)->assertSee('shortened route');
        $this->assertSame([5, (string) $km], [(int) $page->viewData('statistics')['total_tracks'], (string) (float) $page->viewData('statistics')['distance_km']]);
        $this->assertSame(array_keys($before), array_keys($page->viewData('statistics')));
        $this->assertCount(4, $page->viewData('locationTracks'));
    }
}
