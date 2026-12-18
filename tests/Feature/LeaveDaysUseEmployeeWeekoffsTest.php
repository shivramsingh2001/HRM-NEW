<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LeaveService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Leave day count follows the employee's own week-offs, not a fixed
 * Saturday + Sunday. Regression (2026-12-18, SH001389): a custom-shift
 * employee with no fixed week-off took a "Week off" leave Sun 6 – Mon 7 Dec
 * and only 1 day was deducted, because Sunday was skipped for everyone.
 * Runs on the dev DB in a rolled-back transaction.
 *
 * March 2031: Sat 1, Sun 2, Mon 3, Tue 4, Wed 5 … Sat 8 (2nd week), Sat 15 (3rd week).
 */
class LeaveDaysUseEmployeeWeekoffsTest extends TestCase
{
    private User $employee;

    private LeaveService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->employee = User::withoutGlobalScopes()->where('role', 'employee')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->svc = app(LeaveService::class);
        DB::beginTransaction();
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        DB::table('holidays')->where('tenant_id', $this->employee->tenant_id)->whereBetween('start_date', ['2031-03-01', '2031-03-31'])->delete();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    private function days(string $from, string $to, string $fs = 'fullday', string $ts = 'fullday'): float
    {
        return $this->svc->computeLeaveDays(Carbon::parse($from), Carbon::parse($to), $fs, $ts, (int) $this->employee->tenant_id, (int) $this->employee->id);
    }

    private function weekoff(string $day, ?array $weeks = null, ?string $start = null, ?string $end = null): void
    {
        DB::table('user_weekoffs')->insert([
            'tenant_id' => $this->employee->tenant_id, 'user_id' => $this->employee->id, 'off_type' => 'day_based',
            'day_name' => $day, 'weeks_of_month' => $weeks ? json_encode($weeks) : null,
            'start_date' => $start, 'end_date' => $end, 'created_by' => $this->employee->id, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_no_week_off_counts_every_day_including_weekend(): void
    {
        $this->assertEquals(2, $this->days('2031-03-02', '2031-03-03'));   // Sun + Mon
        $this->assertEquals(3, $this->days('2031-03-01', '2031-03-03'));   // Sat + Sun + Mon
    }

    public function test_sunday_off_skips_sunday_but_counts_saturday(): void
    {
        $this->weekoff('Sunday');

        $this->assertEquals(1, $this->days('2031-03-02', '2031-03-03'));
        $this->assertEquals(2, $this->days('2031-03-01', '2031-03-03'));
    }

    public function test_weekday_off_from_shift_is_skipped_and_weekend_counts(): void
    {
        $this->weekoff('Tuesday');

        $this->assertEquals(2, $this->days('2031-03-03', '2031-03-05'));   // Mon, (Tue off), Wed
        $this->assertEquals(2, $this->days('2031-03-01', '2031-03-02'));   // Sat + Sun worked
    }

    public function test_second_and_fourth_saturday_only(): void
    {
        $this->weekoff('Saturday', [2, 4]);

        $this->assertEquals(0, $this->days('2031-03-08', '2031-03-08'));   // 2nd Saturday off
        $this->assertEquals(1, $this->days('2031-03-15', '2031-03-15'));   // 3rd Saturday works
    }

    public function test_ended_week_off_no_longer_applies(): void
    {
        $this->weekoff('Sunday', null, null, '2031-03-05');

        $this->assertEquals(0, $this->days('2031-03-02', '2031-03-02'));   // still Sunday off
        $this->assertEquals(1, $this->days('2031-03-09', '2031-03-09'));   // after the end date
    }

    public function test_company_holiday_is_still_skipped_and_sessions_still_count(): void
    {
        DB::table('holidays')->insert(['tenant_id' => $this->employee->tenant_id, 'start_date' => '2031-03-03', 'end_date' => '2031-03-03', 'name' => 'Test holiday', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertEquals(1, $this->days('2031-03-02', '2031-03-03'));               // Sun counts, Mon holiday
        $this->assertEquals(1.5, $this->days('2031-03-04', '2031-03-05', 'session1', 'session1'));
    }

    public function test_apply_check_uses_the_employees_week_offs(): void
    {
        $type = DB::table('leave_types')->where('tenant_id', $this->employee->tenant_id)->orderBy('id')->first();
        if (! $type) {
            $this->markTestSkipped('Needs a leave type.');
        }
        DB::table('leave_balances')->where('user_id', $this->employee->id)->where('leave_type_id', $type->id)->delete();
        DB::table('leave_balances')->insert(['tenant_id' => $this->employee->tenant_id, 'user_id' => $this->employee->id, 'leave_type_id' => $type->id, 'balance' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $days = $this->svc->checkApplication((int) $this->employee->id, (int) $this->employee->tenant_id, (int) $type->id,
            Carbon::parse('2031-03-02'), Carbon::parse('2031-03-03'), 'fullday', 'fullday');

        $this->assertEquals(2, $days);   // Sun 2 counts: this employee has no Sunday off
    }
}
