<?php

namespace Tests\Feature;

use App\Services\FieldTracking\PointFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Archiving and dropping the old GPS table. Uses a scratch copy of it, never attendance_tracks itself. */
class FieldTrackingRetireLegacyTest extends TestCase
{
    private const TABLE = 'phpunit_old_tracks';

    private const TENANT = 990002; // no such company

    private const QUESTION = 'Archive phpunit_old_tracks to files and then drop it?';

    private string $storage;

    private int $attendance;

    private int $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/phpunit-legacy-'.uniqid();
        File::ensureDirectoryExists($this->storage.'/logs');
        $this->app->useStoragePath($this->storage);
        $this->clean();
        Schema::create(self::TABLE, function ($t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('attendance_id');
            $t->timestamp('track_time')->nullable();
            $t->decimal('lat', 10, 7);
            $t->decimal('long', 10, 7);
        });
        $this->attendance = (int) DB::table('attendances')->insertGetId(['tenant_id' => self::TENANT, 'user_id' => 1, 'date' => '2019-05-06']);
        $this->session = (int) DB::table('attendance_tracking_sessions')->insertGetId(['tenant_id' => self::TENANT, 'user_id' => 1, 'date' => '2019-05-06', 'attendance_id' => $this->attendance,
            'punch_in_id' => 960000001, 'session_seq' => 1, 'started_at' => '2019-05-06 09:00:00', 'status' => 'closed']);
        foreach (['09:00:00', '09:00:00', '10:00:00'] as $time) { // one point twice, as the old app sent them
            DB::table(self::TABLE)->insert(['tenant_id' => self::TENANT, 'user_id' => 1, 'attendance_id' => $this->attendance, 'track_time' => "2019-05-06 {$time}", 'lat' => 26.9, 'long' => 75.8]);
        }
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
        foreach ([\App\Models\AttendanceTrackingPoint::table(), 'attendance_tracking_sessions', 'attendance_tracking_daily', 'attendances'] as $table) {
            DB::table($table)->where('tenant_id', self::TENANT)->delete();
        }
    }

    private function copyPoints(int $count): void
    {
        foreach (range(1, $count) as $i) {
            DB::table(\App\Models\AttendanceTrackingPoint::table())->insert(['tenant_id' => self::TENANT, 'user_id' => 1, 'session_id' => $this->session, 'point_id' => "p{$i}",
                'track_time' => "2019-05-06 0{$i}:00:00", 'lat' => 26.9, 'long' => 75.8]);
        }
    }

    private function retire(array $options = [])
    {
        return $this->artisan('field-tracking:retire-legacy', ['--table' => self::TABLE] + $options);
    }

    public function test_the_check_changes_nothing_and_finds_missing_days(): void
    {
        $this->copyPoints(1);
        $this->retire()->expectsOutputToContain('1 not complete')->assertFailed();
        $this->retire(['--drop' => true])->expectsOutputToContain('Not dropped')->assertFailed();
        $this->assertSame(3, DB::table(self::TABLE)->count());
        $this->assertFalse(File::isDirectory(PointFiles::directory()));
    }

    public function test_it_archives_every_row_and_drops_the_table(): void
    {
        $this->copyPoints(2);
        DB::table(self::TABLE)->insert(['tenant_id' => null, 'user_id' => 1, 'attendance_id' => $this->attendance, 'track_time' => '2019-05-06 10:00:00', 'lat' => 26.9, 'long' => 75.8]);
        $rows = DB::table(self::TABLE)->where('tenant_id', self::TENANT)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->retire()->expectsOutputToContain('0 not complete')->assertSuccessful();
        $this->assertTrue(Schema::hasTable(self::TABLE));

        $this->retire(['--drop' => true])->expectsConfirmation(self::QUESTION, 'no')->assertFailed();
        $this->assertTrue(Schema::hasTable(self::TABLE));

        $this->retire(['--drop' => true])->expectsConfirmation(self::QUESTION, 'yes')->expectsOutputToContain('4 point(s) archived in 2 file(s)')->assertSuccessful();
        $this->assertFalse(Schema::hasTable(self::TABLE));
        $lines = gzfile(PointFiles::directory(self::TENANT).'/legacy-tracks.ndjson.gz');
        $this->assertEquals($rows, array_map(fn ($line) => json_decode($line, true), $lines));
        $this->retire(['--drop' => true])->expectsOutputToContain('does not exist')->assertSuccessful();
    }

    public function test_a_day_whose_new_points_are_archived_counts_by_its_daily_row(): void
    {
        DB::table('attendance_tracking_daily')->insert(['tenant_id' => self::TENANT, 'user_id' => 1, 'date' => '2019-05-06', 'km' => 1, 'point_count' => 2, 'first_at' => '2019-05-06', 'last_at' => '2019-05-06', 'route' => '[]', 'computed_at' => now()]);
        $this->retire()->expectsOutputToContain('0 not complete')->assertSuccessful();
    }

    public function test_the_table_stays_when_the_files_cannot_be_written(): void
    {
        $this->copyPoints(2);
        File::ensureDirectoryExists(PointFiles::directory());
        file_put_contents(PointFiles::directory(self::TENANT), 'a file where the folder should be');
        $this->retire(['--drop' => true])->expectsConfirmation(self::QUESTION, 'yes')->expectsOutputToContain('was NOT dropped')->assertFailed();
        $this->assertSame(3, DB::table(self::TABLE)->count());
    }
}
