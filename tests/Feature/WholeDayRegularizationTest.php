<?php

namespace Tests\Feature;

use App\Models\AttendanceRegularization;
use App\Models\User;
use App\Services\Attendance\AttendanceEntryService;
use App\Services\Attendance\TenantShiftResolver;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Full day missed punch / WFH not marked / system issue: an approved request
 * on a day with no punches used to save only the "regularized" flags (no
 * times, no hours) and the day still counted as absent. Now an empty side
 * takes the shift time and times given by the employee are used as-is.
 * Dev DB, throwaway employee, cleaned up.
 */
class WholeDayRegularizationTest extends TestCase
{
    private User $admin;

    private User $employee;

    private int $tenantId;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
        $this->date = Carbon::today()->subDays(10)->toDateString();
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit WDR '.uniqid(), 'email' => 'wdr.'.uniqid().'@phpunit.test',
            'employee_id' => 'WD'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        app()->instance('current_tenant', \App\Models\Tenant::find($this->tenantId));
    }

    protected function tearDown(): void
    {
        foreach (['attendance_punches', 'attendance_logs', 'attendances', 'attendance_regularizations', 'attendance_summaries'] as $t) {
            DB::table($t)->where('user_id', $this->employee->id)->delete();
        }
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        parent::tearDown();
    }

    private function approve(string $type, ?string $in = null, ?string $out = null)
    {
        $reg = AttendanceRegularization::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $this->date,
            'request_type' => $type, 'in_time' => $in, 'out_time' => $out,
            'reason' => 'Forgot to punch the whole day', 'status' => 'approved',
        ]);
        app(AttendanceEntryService::class)->applyRegularization($reg, $this->admin);

        return DB::table('attendances')->where('user_id', $this->employee->id)->where('date', $this->date)->first();
    }

    public function test_full_day_with_no_times_takes_the_shift_times_and_is_a_worked_day(): void
    {
        $shift = app(TenantShiftResolver::class)->forUserDate($this->employee->id, $this->tenantId, $this->date);
        if (! $shift || ! $shift->start_time || ! $shift->end_time) {
            $this->markTestSkipped('the company has no shift to take times from');
        }

        $row = $this->approve('full_day');

        $this->assertSame(substr((string) $shift->start_time, 0, 5), Carbon::parse($row->clock_in)->format('H:i'));
        $this->assertSame(substr((string) $shift->end_time, 0, 5), Carbon::parse($row->clock_out)->format('H:i'));
        $this->assertGreaterThan(0, (float) $row->worked_hours);
        $this->assertSame(1, (int) $row->is_regularized);
    }

    public function test_wfh_with_the_employees_own_times_uses_them(): void
    {
        $row = $this->approve('wfh_not_marked', '09:15', '18:45');

        $this->assertSame('09:15', Carbon::parse($row->clock_in)->format('H:i'));
        $this->assertSame('18:45', Carbon::parse($row->clock_out)->format('H:i'));
        $this->assertSame(9.5, (float) $row->worked_hours);
    }

    public function test_a_system_issue_keeps_the_punched_in_time_and_fills_only_the_out(): void
    {
        $shift = app(TenantShiftResolver::class)->forUserDate($this->employee->id, $this->tenantId, $this->date);
        if (! $shift || ! $shift->end_time) {
            $this->markTestSkipped('the company has no shift to take times from');
        }
        app(\App\Services\Attendance\AttendancePunchService::class)->capture(new \App\Services\Attendance\PunchInput(
            $this->employee->id, $this->tenantId, 'in', Carbon::parse($this->date.' '.substr((string) $shift->start_time, 0, 5).':00')->addMinutes(7), 'web'
        ));

        $row = $this->approve('technical_issue');

        $this->assertSame(Carbon::parse($this->date.' '.$shift->start_time)->addMinutes(7)->format('H:i'), Carbon::parse($row->clock_in)->format('H:i'));
        $this->assertSame(substr((string) $shift->end_time, 0, 5), Carbon::parse($row->clock_out)->format('H:i'));
    }

    public function test_in_time_only_changes_only_the_in_time_even_if_an_out_time_was_sent(): void
    {
        $punches = app(\App\Services\Attendance\AttendancePunchService::class);
        $punches->capture(new \App\Services\Attendance\PunchInput($this->employee->id, $this->tenantId, 'in', Carbon::parse($this->date.' 10:40:00'), 'web'));
        $punches->capture(new \App\Services\Attendance\PunchInput($this->employee->id, $this->tenantId, 'out', Carbon::parse($this->date.' 19:20:00'), 'web'));

        // Older app builds also send out_time with "In Time Only": it must be ignored.
        $row = $this->approve('in_time', '10:00', '18:00');

        $this->assertSame('10:00', Carbon::parse($row->clock_in)->format('H:i'));
        $this->assertSame('19:20', Carbon::parse($row->clock_out)->format('H:i'));
    }

    public function test_mobile_store_keeps_only_the_requested_side_and_the_lists_add_the_new_keys(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\EnsureFeatureEnabled::class]);
        $this->actingAs($this->employee, 'api')->postJson('/api/user/attendance/regularization', [
            'date' => $this->date, 'request_type' => 'in_time', 'in_time' => '10:00', 'out_time' => '18:00',
            'out_next_day' => 1, 'reason' => 'Forgot to punch in',
        ])->assertOk()->assertJson(['success' => true]);

        $reg = AttendanceRegularization::withoutGlobalScopes()->where('user_id', $this->employee->id)->firstOrFail();
        $this->assertNull($reg->out_time);
        $this->assertSame(0, (int) $reg->out_next_day);

        $row = $this->actingAs($this->employee, 'api')->getJson('/api/user/attendance/view-regularization')
            ->assertOk()->json('data.0');
        // Existing keys unchanged, new keys added.
        foreach (['id', 'date', 'request_type', 'in_time', 'out_time', 'out_next_day', 'status', 'approved_by', 'approved_date',
            'shift_start_time', 'shift_end_time', 'original_in_time', 'original_out_time', 'original_out_next_day'] as $key) {
            $this->assertArrayHasKey($key, $row);
        }
    }

    public function test_the_list_shows_the_original_punch_and_the_shift(): void
    {
        $punches = app(\App\Services\Attendance\AttendancePunchService::class);
        $punches->capture(new \App\Services\Attendance\PunchInput($this->employee->id, $this->tenantId, 'in', Carbon::parse($this->date.' 10:25:00'), 'web'));

        $reg = AttendanceRegularization::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $this->date,
            'request_type' => 'both', 'in_time' => '10:00', 'out_time' => '19:00',
            'reason' => 'Punched late by mistake', 'status' => 'pending',
        ]);
        $times = app(\App\Services\Attendance\RegularizationTimesService::class);
        $this->assertSame('10:25:00', $times->forOne($reg)['punched_in']);
        $this->assertNull($times->forOne($reg)['punched_out']);

        // Approved: the replaced punch is voided, the list still shows it as the original.
        $reg->update(['status' => 'approved']);
        app(AttendanceEntryService::class)->applyRegularization($reg, $this->admin);
        $this->assertSame('10:25:00', $times->forOne($reg->fresh())['punched_in']);
    }
}
