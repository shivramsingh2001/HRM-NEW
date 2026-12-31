<?php

namespace Tests\Feature;

use App\Models\AttendanceTrackingPoint;
use App\Services\FieldTracking\PointsTable;
use App\Support\TenantData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Moving the GPS points into a partitioned table. Works only on its own two scratch tables, dropped afterwards. */
class FieldTrackingMovePointsTest extends TestCase
{
    private const OLD = 'phpunit_points_old';

    private const NEW = 'phpunit_points_new';

    private int $point = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropScratchTables();
        DB::statement('CREATE TABLE '.self::OLD.' LIKE attendance_tracking_points');
    }

    protected function tearDown(): void
    {
        $this->dropScratchTables();
        parent::tearDown();
    }

    private function dropScratchTables(): void
    {
        Schema::dropIfExists(self::OLD);
        Schema::dropIfExists(self::NEW);
    }

    private function add(string $table, string $time): int
    {
        return (int) DB::table($table)->insertGetId(['tenant_id' => 1, 'user_id' => 1, 'session_id' => 1, 'point_id' => 'p'.$this->point++, 'track_time' => $time, 'lat' => 26.9, 'long' => 75.8]);
    }

    private function move(array $options = [])
    {
        return $this->artisan('field-tracking:move-points', ['--from' => self::OLD, '--to' => self::NEW, '--pause' => 0, '--chunk' => 100] + $options);
    }

    public function test_points_are_copied_into_months_and_late_ones_on_the_second_run(): void
    {
        $lastMonth = today()->startOfMonth()->subMonth();
        foreach (range(1, 250) as $i) {
            $this->add(self::OLD, $lastMonth->copy()->addHours($i)->toDateTimeString());
        }
        $this->move()->expectsOutputToContain('250 point(s) copied')->expectsOutputToContain('hold the same points')->assertSuccessful();

        $partitions = app(PointsTable::class)->partitions(self::NEW);
        $this->assertSame('p'.$lastMonth->format('Y_m'), $partitions[0]);
        $this->assertSame(['p'.today()->startOfMonth()->addMonths(3)->format('Y_m'), 'p_future'], array_slice($partitions, -2));
        $this->assertSame(250, (int) DB::selectOne('SELECT COUNT(*) c FROM '.self::NEW." PARTITION ({$partitions[0]})")->c);

        // Switched: the app writes to the new table, one point still went into the old one just before.
        config(['location.points_table' => self::NEW]);
        $late = $this->add(self::OLD, now()->toDateTimeString());
        $new = $this->add(self::NEW, now()->toDateTimeString());
        $this->assertGreaterThan($late + 1_000_000, $new, 'ids never clash');
        $this->move()->expectsOutputToContain('1 point(s) copied')->assertSuccessful();
        $this->assertSame(252, DB::table(self::NEW)->count());
        $this->assertSame(251, DB::table(self::OLD)->count(), 'the old table is never changed');
        $this->move()->expectsOutputToContain('0 point(s) copied')->assertSuccessful();
    }

    public function test_going_back_copies_only_the_newer_points(): void
    {
        $this->add(self::OLD, now()->toDateTimeString());
        $this->move()->assertSuccessful();
        $this->add(self::NEW, now()->toDateTimeString());
        $this->artisan('field-tracking:move-points', ['--from' => self::NEW, '--to' => self::OLD, '--pause' => 0])->expectsOutputToContain('1 point(s) copied')->assertSuccessful();
        $this->assertSame(2, DB::table(self::OLD)->count());
    }

    public function test_a_missing_point_is_found(): void
    {
        $this->move(['--verify' => true])->expectsOutputToContain('does not exist yet')->assertFailed();
        $this->assertFalse(Schema::hasTable(self::NEW), 'verify makes nothing');
        $id = $this->add(self::OLD, now()->toDateTimeString());
        $this->add(self::OLD, now()->toDateTimeString());
        $this->move()->assertSuccessful();
        DB::table(self::NEW)->where('id', $id)->delete();
        $this->move(['--verify' => true])->expectsOutputToContain('Not the same')->assertFailed();
    }

    public function test_a_point_sent_twice_is_still_saved_once(): void
    {
        $this->move()->assertSuccessful();
        $row = ['tenant_id' => 1, 'user_id' => 1, 'session_id' => 1, 'point_id' => 'same', 'track_time' => now()->toDateTimeString(), 'lat' => 1, 'long' => 1];
        $this->assertSame([1, 0], [DB::table(self::NEW)->insertOrIgnore($row), DB::table(self::NEW)->insertOrIgnore($row)]);
    }

    public function test_coming_months_are_added_and_keep_points_already_in_the_future_part(): void
    {
        $this->move()->assertSuccessful();
        $points = app(PointsTable::class);
        $this->assertSame([], $points->addMonths(self::NEW, 3));
        $far = today()->startOfMonth()->addMonths(4);
        $this->add(self::NEW, $far->toDateTimeString());
        $name = 'p'.$far->format('Y_m');
        $this->assertSame([$name, 'p'.$far->copy()->addMonth()->format('Y_m')], $points->addMonths(self::NEW, 5));
        $this->assertSame(1, (int) DB::selectOne('SELECT COUNT(*) c FROM '.self::NEW." PARTITION ({$name})")->c);

        config(['location.points_table' => self::OLD]);
        $this->artisan('field-tracking:partitions')->expectsOutputToContain('has no partitions')->assertSuccessful();
        config(['location.points_table' => self::NEW]);
        $this->artisan('field-tracking:partitions')->expectsOutputToContain('partitions are ready')->assertSuccessful();
    }

    public function test_wrong_tables_are_refused(): void
    {
        $this->artisan('field-tracking:move-points', ['--from' => self::OLD, '--to' => DB::getDatabaseName().'.'.self::OLD])->assertExitCode(2);
        $this->artisan('field-tracking:move-points', ['--from' => self::OLD, '--to' => 'phpunit_no_such_db.points'])->expectsOutputToContain('CREATE DATABASE phpunit_no_such_db')->assertFailed();
        $this->expectException(\InvalidArgumentException::class);
        app(PointsTable::class)->split('a; DROP TABLE b');
    }

    public function test_company_export_and_delete_include_the_moved_points(): void
    {
        config(['location.points_table' => 'hrm_tracking.attendance_tracking_points']);
        $cached = new \ReflectionProperty(TenantData::class, 'tables');
        $cached->setValue(null, null);
        try {
            $tables = TenantData::tables();
            $this->assertContains(AttendanceTrackingPoint::table(), $tables);
            $this->assertContains('attendance_tracking_daily', $tables);
        } finally {
            $cached->setValue(null, null);
        }
    }
}
