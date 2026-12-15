<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\DailyAttendanceSummary;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DailyAttendanceSummary — the per-day present / half day / leave / holiday /
 * week-off / absent counts shared by the Admin Dashboard and the daily
 * summary email. Runs on the dev DB with a throw-away employee (cleaned up).
 */
class DailyAttendanceSummaryTest extends TestCase
{
    private User $employee;
    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        app()->instance('current_tenant', Tenant::withoutGlobalScopes()->findOrFail($this->tenantId));

        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit Daily Summary '.uniqid(),
            'email' => 'dsum.'.uniqid().'@phpunit.test',
            'employee_id' => 'DS'.random_int(100000, 999999),
            'password' => bcrypt('secret'),
            'role' => 'employee',
            'status' => 1,
            'tenant_id' => $this->tenantId,
        ]);
    }

    protected function tearDown(): void
    {
        $uid = $this->employee->id;
        DB::table('attendances')->where('user_id', $uid)->delete();
        DB::table('user_weekoffs')->where('user_id', $uid)->delete();
        DB::table('leaves')->where('user_id', $uid)->delete();
        DB::table('user_job_details')->where('user_id', $uid)->delete();
        User::withoutGlobalScopes()->where('id', $uid)->forceDelete();
        DB::table('audit_logs')->where('entity_type', 'users')->where('entity_id', $uid)->delete();
        app()->forgetInstance('current_tenant');
        parent::tearDown();
    }

    public function test_each_day_puts_the_employee_in_exactly_one_bucket(): void
    {
        $monday = Carbon::today()->subWeeks(2)->startOfWeek();
        $sunday = $monday->copy()->addDays(6);
        $uid = $this->employee->id;

        DB::table('user_weekoffs')->insert(['tenant_id' => $this->tenantId, 'user_id' => $uid, 'off_type' => 'day_based',
            'day_name' => 'Sunday', 'start_date' => null, 'end_date' => null, 'created_by' => $uid, 'status' => 1, 'created_at' => now()]);
        DB::table('leaves')->insert(['tenant_id' => $this->tenantId, 'leave_id' => 'PHPU-'.random_int(1000, 9999), 'user_id' => $uid,
            'leave_type' => 1, 'start_date' => $monday->toDateString(), 'start_session' => 'fullday',
            'end_date' => $monday->toDateString(), 'end_session' => 'fullday', 'status' => 'approved', 'created_at' => now()]);
        $this->attendance($monday->copy()->addDays(1), 'present');   // Tue
        $this->attendance($monday->copy()->addDays(2), 'half_day');  // Wed
        $this->attendance($monday->copy()->addDays(5), 'present', true); // Sat: clocked in, not out yet → present
        // Thu, Fri: nothing → absent. Sun: week-off.

        $summary = app(DailyAttendanceSummary::class)->forRangeWithUsers($monday, $sunday);
        $this->assertCount(7, $summary['days']);

        $expected = ['on_leave', 'present', 'half_day', 'absent', 'absent', 'present', 'week_off'];
        foreach ($summary['days'] as $i => $row) {
            // Buckets always add up to the day's headcount.
            $this->assertSame($row['total'], array_sum(array_intersect_key($row, array_flip(DailyAttendanceSummary::BUCKETS))), $row['date']);

            $found = collect($row['users'])->filter(fn ($ids) => in_array($uid, $ids, true))->keys()->all();
            $this->assertCount(1, $found, $row['date']);
            if ($row['holiday_name'] !== null && ! in_array($expected[$i], ['present', 'half_day', 'on_leave'], true)) {
                $this->assertSame('holiday', $found[0], $row['date']); // a real dev-DB holiday that day
                continue;
            }
            $this->assertSame($expected[$i], $found[0], $row['date']);
        }
    }

    public function test_an_employee_is_not_counted_before_joining(): void
    {
        $uid = $this->employee->id;
        $joined = Carbon::today()->subDays(3);
        DB::table('user_job_details')->insert(['tenant_id' => $this->tenantId, 'user_id' => $uid,
            'joining_date' => $joined->toDateString(), 'created_at' => now()]);

        $summary = app(DailyAttendanceSummary::class)->forRangeWithUsers(Carbon::today()->subDays(6), Carbon::today()->subDay());

        foreach ($summary['days'] as $row) {
            $counted = collect($row['users'])->flatten()->contains($uid);
            $this->assertSame($row['date'] >= $joined->toDateString(), $counted, $row['date']);
        }
    }

    public function test_future_days_are_dropped_and_averages_cover_the_rows(): void
    {
        $summary = app(DailyAttendanceSummary::class)->forRange(Carbon::today()->subDays(2), Carbon::today()->addDays(5));

        $this->assertCount(3, $summary['days']);
        $this->assertSame(Carbon::today()->toDateString(), end($summary['days'])['date']);
        $this->assertSame((int) round($summary['totals']['absent'] / 3), $summary['average']['absent']);
    }

    public function test_row_bucket_reads_hand_marked_and_graded_rows(): void
    {
        $row = fn (array $a) => (object) ($a + ['clock_in' => '09:00', 'clock_out' => '18:00', 'attendance_status' => 'present',
            'effective_status' => null, 'attendance_type' => 'app', 'marked_by' => null]);

        $this->assertSame('present', DailyAttendanceSummary::rowBucket($row(['clock_out' => null, 'effective_status' => 'absent'])));
        $this->assertSame('half_day', DailyAttendanceSummary::rowBucket($row(['effective_status' => 'half_day'])));
        $this->assertSame('absent', DailyAttendanceSummary::rowBucket($row(['effective_status' => 'absent'])));
        $this->assertSame('week_off', DailyAttendanceSummary::rowBucket($row(['attendance_type' => 'manual', 'attendance_status' => 'weekoff', 'effective_status' => 'present'])));
        $this->assertSame('present', DailyAttendanceSummary::rowBucket($row(['effective_status' => 'late'])));
    }

    private function attendance(Carbon $day, string $status, bool $open = false): void
    {
        $d = $day->toDateString();
        DB::table('attendances')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $d,
            'clock_in' => "$d 09:00:00", 'clock_out' => $open ? null : "$d 18:00:00",
            'attendance_status' => $status, 'effective_status' => $status, 'attendance_type' => 'app', 'status' => 1,
        ]);
    }
}
