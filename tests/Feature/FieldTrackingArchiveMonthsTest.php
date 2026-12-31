<?php

namespace Tests\Feature;

use App\Services\FieldTracking\PointFiles;
use App\Services\FieldTracking\PointsTable;
use App\Services\FieldTracking\TrackHistory;
use App\Services\FieldTracking\TravelDistanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Archiving old GPS months. Points live in a scratch table and files in a temporary storage folder. */
class FieldTrackingArchiveMonthsTest extends TestCase
{
    private const TABLE = 'phpunit_points_month';

    private const TENANT = 990001; // no such company

    private string $storage;

    private string $day;

    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('attendance_tracking_daily')) {
            $this->markTestSkipped('Run migration 2026_12_30_000005 first.');
        }
        $this->storage = sys_get_temp_dir().'/phpunit-gps-'.uniqid();
        File::ensureDirectoryExists($this->storage.'/logs');
        $this->app->useStoragePath($this->storage);
        $this->clean();
        DB::statement('CREATE TABLE '.self::TABLE.'_src LIKE attendance_tracking_points');
        $this->day = today()->startOfMonth()->subMonths(4)->addDays(9)->toDateString();
        DB::table(self::TABLE.'_src')->insert($this->row(0, $this->day.' 00:00:00')); // the oldest point decides the first partition
        app(PointsTable::class)->createPartitioned(self::TABLE.'_src', self::TABLE, 1);
        config(['location.points_table' => self::TABLE, 'location.raw_months' => 2, 'location.archive_months' => 0]);
    }

    protected function tearDown(): void
    {
        $this->clean();
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function clean(): void
    {
        Schema::dropIfExists(self::TABLE);
        Schema::dropIfExists(self::TABLE.'_src');
        foreach (['attendance_tracking_sessions', 'attendance_tracking_daily', 'attendances'] as $table) {
            DB::table($table)->where('tenant_id', self::TENANT)->delete();
        }
    }

    private function row(int $session, string $time, float $lat = 26.9): array
    {
        return ['tenant_id' => self::TENANT, 'user_id' => 1, 'session_id' => $session, 'point_id' => 'p'.$this->point++, 'track_time' => $time, 'lat' => $lat, 'long' => 75.8, 'address' => 'जयपुर / road'];
    }

    /** One employee-day of 3 points, the last one after midnight. Returns the attendance id. */
    private function employeeDay(string $date): int
    {
        $attendance = (int) DB::table('attendances')->insertGetId(['tenant_id' => self::TENANT, 'user_id' => 1, 'date' => $date, 'clock_in' => "{$date} 09:00:00"]);
        $session = (int) DB::table('attendance_tracking_sessions')->insertGetId(['tenant_id' => self::TENANT, 'user_id' => 1, 'date' => $date, 'attendance_id' => $attendance,
            'punch_in_id' => 970000000 + (int) str_replace('-', '', $date), 'session_seq' => 1, 'started_at' => "{$date} 09:00:00", 'status' => 'closed']);
        $next = date('Y-m-d', strtotime("{$date} +1 day"));
        DB::table(self::TABLE)->insert([$this->row($session, "{$date} 09:00:00"), $this->row($session, "{$date} 12:00:00", 26.95), $this->row($session, "{$next} 01:00:00", 26.99)]);

        return $attendance;
    }

    private function km(string $date): ?float
    {
        return app(TravelDistanceService::class)->kmByUserAndDate(self::TENANT, [1], $date, $date)[1][$date] ?? null;
    }

    private function partition(string $date): string
    {
        return 'p'.str_replace('-', '_', substr($date, 0, 7));
    }

    private function files(): array
    {
        return array_map('basename', File::glob(PointFiles::directory(self::TENANT).'/*'));
    }

    public function test_an_old_month_goes_to_a_file_and_km_and_map_stay(): void
    {
        $attendance = $this->employeeDay($this->day);
        $recent = today()->startOfMonth()->subMonths(2)->toDateString(); // first day that is kept
        $this->employeeDay($recent);
        [$km, $recentKm] = [$this->km($this->day), $this->km($recent)];
        $rows = DB::table(self::TABLE)->where('track_time', '<', $recent)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->artisan('field-tracking:archive-months', ['--dry-run' => true])->expectsOutputToContain('3 point(s) would be archived, 1 employee-day(s)')->assertSuccessful();
        $this->assertSame([], $this->files());

        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('3 point(s) archived in 1 file(s)')->assertSuccessful();
        $this->assertSame(['points-'.substr($this->day, 0, 7).'.ndjson.gz'], $this->files());
        $lines = gzfile(PointFiles::directory(self::TENANT).'/'.$this->files()[0]);
        $this->assertEquals($rows, array_map(fn ($line) => json_decode($line, true), $lines), 'every column is in the file');

        $this->assertSame(3, DB::table(self::TABLE)->count(), 'the recent month stays');
        $this->assertNotContains($this->partition($this->day), app(PointsTable::class)->partitions(self::TABLE));
        $this->assertEqualsWithDelta($km, $this->km($this->day), 0.001);
        $this->assertEqualsWithDelta($recentKm, $this->km($recent), 0.001);
        $this->assertCount(3, (new TrackHistory)->forAttendance($attendance));
        $this->artisan('field-tracking:archive-months')->doesntExpectOutputToContain('archived in')->assertSuccessful();
    }

    public function test_a_night_shift_over_the_month_end_keeps_its_km(): void
    {
        $lastDay = today()->startOfMonth()->subMonths(2)->subDay()->toDateString(); // its last point is in the first kept month
        $attendance = $this->employeeDay($lastDay);
        $km = $this->km($lastDay);
        $this->artisan('field-tracking:archive-months')->assertSuccessful();
        $this->assertSame(1, DB::table(self::TABLE)->count());
        $this->assertEqualsWithDelta($km, $this->km($lastDay), 0.001);
        $this->assertCount(3, (new TrackHistory)->forAttendance($attendance));
    }

    public function test_nothing_is_dropped_when_a_day_cannot_be_saved_or_the_file_cannot_be_written(): void
    {
        $this->employeeDay($this->day);
        $this->mock(\App\Services\FieldTracking\TrackingDaySummary::class)->shouldReceive('summarize')->andReturn(['saved' => 0, 'kept' => 0]);
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('NOT archived')->assertFailed();
        $this->assertSame(3, DB::table(self::TABLE)->count());

        $this->app->forgetInstance(\App\Services\FieldTracking\TrackingDaySummary::class);
        app()->offsetUnset(\App\Services\FieldTracking\TrackingDaySummary::class);
        File::ensureDirectoryExists(dirname(PointFiles::directory(self::TENANT)));
        file_put_contents(PointFiles::directory(self::TENANT), 'a file where the folder should be');
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('NOT archived')->assertFailed();
        $this->assertSame(3, DB::table(self::TABLE)->count());
    }

    public function test_when_the_drop_fails_no_double_file_stays(): void
    {
        $this->employeeDay($this->day);
        $this->partialMock(PointsTable::class)->shouldReceive('dropPartition')->andThrow(new \RuntimeException('table is busy'));
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('table is busy')->assertFailed();
        $this->assertSame([[], 3], [$this->files(), DB::table(self::TABLE)->count()]);
    }

    public function test_an_earlier_archive_is_never_overwritten(): void
    {
        $this->employeeDay($this->day);
        File::ensureDirectoryExists(PointFiles::directory(self::TENANT));
        $first = PointFiles::directory(self::TENANT).'/points-'.substr($this->day, 0, 7).'.ndjson.gz';
        file_put_contents($first, 'earlier');
        $this->artisan('field-tracking:archive-months')->assertSuccessful();
        $this->assertSame('earlier', file_get_contents($first));
        $this->assertCount(2, $this->files());
    }

    public function test_it_is_off_by_default_and_without_partitions(): void
    {
        $this->employeeDay($this->day);
        config(['location.raw_months' => 0]);
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('all points stay')->assertSuccessful();
        config(['location.raw_months' => 2, 'location.points_table' => self::TABLE.'_src']);
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('has no monthly partitions')->assertSuccessful();
        $this->assertSame(3, DB::table(self::TABLE)->count());
    }

    public function test_only_archive_files_past_their_time_are_deleted(): void
    {
        $directory = PointFiles::directory(self::TENANT);
        File::ensureDirectoryExists($directory);
        $month = fn (int $back) => today()->startOfMonth()->subMonths($back)->format('Y-m');
        $old = ["points-{$month(13)}.ndjson.gz", "points-{$month(13)}-2.ndjson.gz", "points-{$month(14)}.ndjson"];
        $keep = ["points-{$month(12)}.ndjson.gz", "points-{$month(1)}.ndjson.gz", "{$month(20)}.ndjson", 'notes.txt'];
        foreach ([...$old, ...$keep] as $name) {
            touch("{$directory}/{$name}");
        }
        $this->artisan('field-tracking:archive-months')->assertSuccessful();
        $this->assertCount(7, $this->files(), 'off by default');
        config(['location.archive_months' => 12]);
        $this->artisan('field-tracking:archive-months')->expectsOutputToContain('3 archive file(s)')->assertSuccessful();
        $this->assertEqualsCanonicalizing($keep, $this->files());
    }
}
