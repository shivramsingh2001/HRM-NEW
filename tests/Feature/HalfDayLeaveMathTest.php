<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\User;
use App\Services\Attendance\PayrollDaysService;
use App\Services\Attendance\PolicyResolver;
use App\Services\AttendanceSummaryService;
use App\Services\Payroll\Legacy\LegacyPayrollCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Half-day plan, Phase 1 — an approved leave covers the half a day lost:
 *   worked half day + half-day leave = 1 day paid (0.5 worked + 0.5 leave);
 *   half-day leave, nothing worked   = 0.5 leave + 0.5 absent (was 1.5 paid);
 *   LWP half                         = not paid;
 *   full-day leave on a half day     = only the missing half is leave;
 *   late-downgraded absent + leave   = leave.
 * Same rules in the legacy engine. Dev DB, a throwaway employee in a past month;
 * everything it writes is removed again.
 */
class HalfDayLeaveMathTest extends TestCase
{
    private User $employee;

    private int $tenantId;

    private string $month;

    /** @var list<string> */
    private array $days;

    private int $leaveType;

    private array $policies;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        $this->policies = DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->get()->map(fn ($r) => (array) $r)->all();
        $this->month = Carbon::today()->subMonthNoOverflow()->format('Y-m');

        // Weekdays of last month that are not company holidays.
        $holidays = DB::table('holidays')->where('tenant_id', $this->tenantId)->where('status', 1)
            ->get(['start_date', 'end_date'])
            ->flatMap(fn ($h) => collect(\Carbon\CarbonPeriod::create($h->start_date, $h->end_date ?: $h->start_date))->map->format('Y-m-d'))
            ->all();
        $this->days = collect(\Carbon\CarbonPeriod::create("{$this->month}-01", Carbon::parse("{$this->month}-01")->endOfMonth()))
            ->filter(fn ($d) => $d->isWeekday() && ! in_array($d->format('Y-m-d'), $holidays, true))
            ->map->format('Y-m-d')->values()->all();

        $type = DB::table('leave_types')->where('tenant_id', $this->tenantId)->value('id');
        if (! $type) {
            $this->markTestSkipped('the company has no leave type');
        }
        $this->leaveType = (int) $type;

        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit HDL '.uniqid(), 'email' => 'hdl.'.uniqid().'@phpunit.test',
            'employee_id' => 'HD'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
    }

    protected function tearDown(): void
    {
        $leaveIds = DB::table('leaves')->where('user_id', $this->employee->id)->pluck('id');
        DB::table('leave_transactions')->whereIn('leave_id', $leaveIds)->delete();
        DB::table('leaves')->where('user_id', $this->employee->id)->delete();
        DB::table('attendances')->where('user_id', $this->employee->id)->delete();
        DB::table('attendance_summaries')->where('user_id', $this->employee->id)->delete();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->delete();
        foreach ($this->policies as $p) {
            DB::table('attendance_policies')->insert($p);
        }
        app(PolicyResolver::class)->forget();
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        parent::tearDown();
    }

    /** A completed day the late / day-classification rules graded $effective (09:00–18:00 shift). */
    private function worked(string $date, string $effective, float $hours = 4.5): void
    {
        $out = Carbon::parse("$date 10:00:00")->addMinutes((int) round($hours * 60));
        DB::table('attendances')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $date,
            'clock_in' => "$date 10:00:00", 'clock_out' => $out->format('Y-m-d H:i:s'), 'worked_hours' => $hours,
            'scheduled_shift_start' => '10:00:00', 'scheduled_shift_end' => '19:00:00',
            'attendance_status' => 'present', 'effective_status' => $effective, 'attendance_type' => 'app', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function leave(string $date, string $startSession, string $endSession, bool $unpaid = false): Leave
    {
        $leave = Leave::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'leave_id' => 'LVT'.random_int(100000, 999999),
            'leave_type' => $this->leaveType, 'start_date' => $date, 'end_date' => $date,
            'start_session' => $startSession, 'end_session' => $endSession, 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('leave_transactions')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'leave_type' => $this->leaveType,
            'leave_id' => $leave->id, 'transaction_type' => 'sub', 'leave_detail' => $unpaid ? 'unpaid' : 'paid',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $leave;
    }

    /** @return array{0: array, 1: float} [summary, payable days] after a fresh recompute */
    private function month(): array
    {
        app(AttendanceSummaryService::class)->updateMonthlySummary($this->employee->id, $this->month, $this->tenantId);
        $summary = app(AttendanceSummaryService::class)->getMonthly($this->employee->id, $this->month, $this->tenantId, true);

        return [$summary, (float) app(PayrollDaysService::class)->forMonth($this->employee->id, $this->month, $this->tenantId)['payable_days']];
    }

    private function dayStatus(string $date): ?string
    {
        $meta = json_decode((string) DB::table('attendance_summaries')->where('user_id', $this->employee->id)
            ->where('year_month', $this->month)->value('metadata'), true);

        return $meta['daily_breakdown'][$date]['status'] ?? null;
    }

    public function test_worked_half_day_plus_half_day_leave_is_a_full_day(): void
    {
        $d = $this->days[0];
        $this->worked($d, 'half_day');
        [, $before] = $this->month();

        $this->leave($d, 'session1', 'session1');
        [$s, $after] = $this->month();

        $this->assertSame('first_half_leave', $this->dayStatus($d));
        $this->assertEquals(1, $s['half_days']);
        $this->assertEquals(0.5, $s['paid_leaves']);
        $this->assertEquals(0.5, $s['total_leaves']);
        $this->assertEqualsWithDelta(0.5, $after - $before, 0.001);  // the lost half is paid back
    }

    public function test_half_day_leave_with_no_work_pays_half_not_one_and_a_half(): void
    {
        $d = $this->days[1];
        [, $before] = $this->month();            // the day is absent

        $this->leave($d, 'session2', 'session2');
        [$s, $after] = $this->month();

        $this->assertSame('second_half_leave', $this->dayStatus($d));
        $this->assertEquals(0, $s['half_days']);
        $this->assertEquals(0.5, $s['paid_leaves']);
        $this->assertEquals(0.5, fmod((float) $s['absent_days'], 1.0));  // the other half stays absent
        $this->assertEqualsWithDelta(0.5, $after - $before, 0.001);      // used to be +1.5
    }

    public function test_unpaid_half_day_leave_is_not_paid(): void
    {
        $d = $this->days[2];
        $this->worked($d, 'half_day');
        [, $before] = $this->month();

        $this->leave($d, 'session1', 'session1', unpaid: true);
        [$s, $after] = $this->month();

        $this->assertEquals(0.5, $s['unpaid_leaves']);
        $this->assertEquals(0, $s['paid_leaves']);
        $this->assertEqualsWithDelta(0.0, $after - $before, 0.001);
    }

    public function test_full_day_leave_on_a_worked_half_day_uses_only_the_missing_half(): void
    {
        $d = $this->days[3];
        $this->worked($d, 'half_day');
        [, $before] = $this->month();

        $this->leave($d, 'fullday', 'fullday');
        [$s, $after] = $this->month();

        $this->assertSame('first_half_leave', $this->dayStatus($d));
        $this->assertEquals(0.5, $s['paid_leaves']);
        $this->assertEqualsWithDelta(0.5, $after - $before, 0.001);
    }

    public function test_day_downgraded_to_absent_by_the_late_rule_is_covered_by_a_full_day_leave(): void
    {
        $d = $this->days[4];
        $this->worked($d, 'absent', 8.5);
        [, $before] = $this->month();

        $this->leave($d, 'fullday', 'fullday');
        [$s, $after] = $this->month();

        $this->assertSame('paid_leave', $this->dayStatus($d));
        $this->assertEquals(1, $s['paid_leaves']);
        $this->assertEqualsWithDelta(1.0, $after - $before, 0.001);
    }

    public function test_approving_or_cancelling_a_leave_marks_the_month_for_recompute(): void
    {
        $d = $this->days[5];
        $this->month();
        DB::table('attendance_summaries')->where('user_id', $this->employee->id)->update(['stale_at' => null]);

        $leave = $this->leave($d, 'fullday', 'fullday');
        $this->assertNotNull(DB::table('attendance_summaries')->where('user_id', $this->employee->id)->where('year_month', $this->month)->value('stale_at'));

        DB::table('attendance_summaries')->where('user_id', $this->employee->id)->update(['stale_at' => null]);
        $leave->update(['status' => 'cancelled']);
        $this->assertNotNull(DB::table('attendance_summaries')->where('user_id', $this->employee->id)->where('year_month', $this->month)->value('stale_at'));
    }

    public function test_legacy_engine_counts_half_day_leaves_the_same_way(): void
    {
        if (! DB::table('leave_types')->where('tenant_id', $this->tenantId)->where('is_unpaid', true)->exists()) {
            $this->markTestSkipped('the company has no unpaid leave type (legacy engine refuses to run)');
        }
        // Day classification on: 9 h shift → ≥ 75% present, ≥ 40% half day.
        $resolver = app(PolicyResolver::class);
        $resolver->forget();
        $from = "{$this->month}-01";
        $base = $resolver->forTenantDate($this->tenantId, $from)->toPersistableArray();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '>=', $from)->delete();
        DB::table('attendance_policies')->insert(array_merge($base, [
            'day_classification_enabled' => true, 'present_ratio' => 0.75, 'half_day_ratio' => 0.40,
            'tenant_id' => $this->tenantId, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $resolver->forget();

        [$halfWorked, $noWork] = [$this->days[0], $this->days[1]];
        $this->worked($halfWorked, 'half_day', 5.0);            // 5 / 9 h = half day
        $this->leave($halfWorked, 'session1', 'session1');
        $this->leave($noWork, 'session2', 'session2');

        $r = app(LegacyPayrollCalculator::class)->calculateDayBreakdownWithPriority(
            $this->employee->id, $halfWorked, $noWork, [], [], $this->tenantId
        );

        $this->assertEqualsWithDelta(0.5, $r['present_days'], 0.001);  // the worked half
        $this->assertEqualsWithDelta(1.0, $r['paid_leaves'], 0.001);   // 0.5 + 0.5 (was 1)
        $this->assertEqualsWithDelta(0.5, $r['absent_days'], 0.001);   // the unworked half
    }
}
