<?php

namespace Tests\Feature;

use App\Models\AttendanceDayAdjustment;
use App\Models\User;
use App\Services\Attendance\DayAdjustmentService;
use App\Services\Attendance\PayrollDaysService;
use App\Services\Attendance\PolicyResolver;
use App\Services\AttendanceSummaryService;
use App\Services\Payroll\LateEarlyDeductionCalculator;
use App\Services\Payroll\Legacy\LegacyPayrollCalculator;
use App\Services\Payroll\PayrollCalculationEngine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Half-day plan, Phase 2 — attendance_day_adjustments: a waiver pays the lost
 * part of a day back, a leave debit takes it from a leave balance instead;
 * capped at what the day lacks, skipped by the late fine, refused for a locked
 * month / short balance / LWP / a day already adjusted, and undo gives the
 * leave back. Both payroll engines. Dev DB, throwaway employee, cleaned up.
 */
class DayAdjustmentTest extends TestCase
{
    private User $employee;

    private int $tenantId;

    private string $month;

    /** @var list<string> */
    private array $days;

    private int $paidType;

    private array $policies;

    private ?array $lock;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        $this->month = Carbon::today()->subMonthNoOverflow()->format('Y-m');
        $this->policies = DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->get()->map(fn ($r) => (array) $r)->all();
        $lock = DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)->where('year_month', $this->month)->first();
        $this->lock = $lock ? (array) $lock : null;
        DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)->where('year_month', $this->month)->delete();

        $holidays = DB::table('holidays')->where('tenant_id', $this->tenantId)->where('status', 1)->get(['start_date', 'end_date'])
            ->flatMap(fn ($h) => collect(\Carbon\CarbonPeriod::create($h->start_date, $h->end_date ?: $h->start_date))->map->format('Y-m-d'))->all();
        $this->days = collect(\Carbon\CarbonPeriod::create("{$this->month}-01", Carbon::parse("{$this->month}-01")->endOfMonth()))
            ->filter(fn ($d) => $d->isWeekday() && ! in_array($d->format('Y-m-d'), $holidays, true))
            ->map->format('Y-m-d')->values()->all();

        $type = DB::table('leave_types')->where('tenant_id', $this->tenantId)->where(fn ($q) => $q->where('is_unpaid', false)->orWhereNull('is_unpaid'))->value('id');
        if (! $type) {
            $this->markTestSkipped('the company has no paid leave type');
        }
        $this->paidType = (int) $type;

        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit DAJ '.uniqid(), 'email' => 'daj.'.uniqid().'@phpunit.test',
            'employee_id' => 'DJ'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        DB::table('leave_balances')->insert(['tenant_id' => $this->tenantId, 'user_id' => $this->employee->id,
            'leave_type_id' => $this->paidType, 'balance' => 2, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        $uid = $this->employee->id;
        DB::table('attendance_day_adjustments')->where('user_id', $uid)->delete();
        DB::table('leave_transactions')->where('user_id', $uid)->delete();
        DB::table('leave_balances')->where('user_id', $uid)->delete();
        DB::table('attendances')->where('user_id', $uid)->delete();
        DB::table('attendance_summaries')->where('user_id', $uid)->delete();
        DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)->where('year_month', $this->month)->delete();
        if ($this->lock) {
            DB::table('attendance_period_locks')->insert($this->lock);
        }
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->delete();
        foreach ($this->policies as $p) {
            DB::table('attendance_policies')->insert($p);
        }
        app(PolicyResolver::class)->forget();
        User::withoutGlobalScopes()->where('id', $uid)->forceDelete();
        parent::tearDown();
    }

    private function worked(string $date, string $effective, float $hours = 4.5, int $late = 0): void
    {
        $out = Carbon::parse("$date 10:00:00")->addMinutes((int) round($hours * 60));
        DB::table('attendances')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $date,
            'clock_in' => "$date 10:00:00", 'clock_out' => $out->format('Y-m-d H:i:s'), 'worked_hours' => $hours, 'late_minutes' => $late,
            'scheduled_shift_start' => '10:00:00', 'scheduled_shift_end' => '19:00:00',
            'attendance_status' => $late ? 'late' : 'present', 'effective_status' => $effective, 'attendance_type' => 'app', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payable(): float
    {
        app(AttendanceSummaryService::class)->updateMonthlySummary($this->employee->id, $this->month, $this->tenantId);

        return (float) app(PayrollDaysService::class)->forMonth($this->employee->id, $this->month, $this->tenantId)['payable_days'];
    }

    private function balance(): float
    {
        return (float) DB::table('leave_balances')->where('user_id', $this->employee->id)->where('leave_type_id', $this->paidType)->value('balance');
    }

    private function service(): DayAdjustmentService
    {
        return app(DayAdjustmentService::class);
    }

    public function test_waiver_pays_a_half_day_back_but_never_more_than_it_lost(): void
    {
        $d = $this->days[0];
        $this->worked($d, 'half_day');
        $before = $this->payable();

        $this->service()->add($this->tenantId, $this->employee->id, $d, 'waiver', 1.0, reason: 'client visit');

        $this->assertEqualsWithDelta(0.5, $this->payable() - $before, 0.001);  // capped at the lost half
        $this->assertSame(2.0, $this->balance());                               // no leave used
    }

    public function test_leave_debit_takes_leave_instead_of_salary_and_undo_gives_it_back(): void
    {
        $d = $this->days[1];                                   // no attendance: absent
        $before = $this->payable();

        $adj = $this->service()->add($this->tenantId, $this->employee->id, $d, 'leave_debit', 1.0, $this->paidType, 'forgot to apply');

        $this->assertEqualsWithDelta(1.0, $this->payable() - $before, 0.001);
        $this->assertSame(1.0, $this->balance());
        $sub = DB::table('leave_transactions')->where('id', $adj->leave_transaction_id)->first();
        $this->assertSame('sub', $sub->transaction_type);
        $this->assertEquals(1, $sub->leaves_count);

        $this->service()->undo($adj, null, 'wrong day');

        $this->assertSame(2.0, $this->balance());
        $this->assertSame(0, DB::table('attendance_day_adjustments')->where('user_id', $this->employee->id)->count());
        $this->assertSame(1, DB::table('leave_transactions')->where('user_id', $this->employee->id)->where('transaction_type', 'add')->count());
        $this->assertEqualsWithDelta(0.0, $this->payable() - $before, 0.001);
    }

    public function test_refusals(): void
    {
        $d = $this->days[2];
        $svc = $this->service();

        foreach ([
            'short balance' => fn () => $svc->add($this->tenantId, $this->employee->id, $d, 'leave_debit', 1.0, $this->paidType)
                && $svc->add($this->tenantId, $this->employee->id, $this->days[3], 'leave_debit', 1.0, $this->paidType)
                && $svc->add($this->tenantId, $this->employee->id, $this->days[4], 'leave_debit', 0.5, $this->paidType),
            'same day twice' => fn () => $svc->add($this->tenantId, $this->employee->id, $d, 'waiver', 0.5),
            'odd fraction' => fn () => $svc->add($this->tenantId, $this->employee->id, $this->days[5], 'waiver', 0.3),
            'future day' => fn () => $svc->add($this->tenantId, $this->employee->id, Carbon::tomorrow()->toDateString(), 'waiver', 1.0),
        ] as $case => $call) {
            try {
                $call();
                $this->fail("expected a refusal: {$case}");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0.0, $this->balance());   // the two full days went through, the third was refused

        $lwp = DB::table('leave_types')->where('tenant_id', $this->tenantId)->where('is_unpaid', true)->value('id');
        if ($lwp) {
            $this->expectException(\DomainException::class);
            $svc->add($this->tenantId, $this->employee->id, $this->days[6], 'leave_debit', 1.0, (int) $lwp);
        }
    }

    public function test_a_locked_month_cannot_be_adjusted(): void
    {
        DB::table('attendance_period_locks')->insert(['tenant_id' => $this->tenantId, 'year_month' => $this->month, 'status' => 'locked', 'created_at' => now(), 'updated_at' => now()]);

        $this->expectException(\DomainException::class);
        $this->service()->add($this->tenantId, $this->employee->id, $this->days[0], 'waiver', 1.0);
    }

    public function test_an_adjusted_day_is_not_fined_for_being_late(): void
    {
        $this->partialMock(PayrollCalculationEngine::class, fn ($m) => $m->shouldReceive('rawComponentAmount')->andReturn(18000.0));
        $resolver = app(PolicyResolver::class);
        $from = "{$this->month}-01";
        $resolver->forget();
        $base = $resolver->forTenantDate($this->tenantId, $from)->toPersistableArray();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '>=', $from)->delete();
        DB::table('attendance_policies')->insert(array_merge($base, [
            'grace_mode' => 'fixed', 'fixed_grace_minutes' => 10, 'monthly_late_allowance' => 0,
            'late_attendance_action' => 'none', 'late_deduction_enabled' => true, 'late_deduction_mode' => 'half_day',
            'tenant_id' => $this->tenantId, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $resolver->forget();
        [$a, $b] = [$this->days[0], $this->days[1]];
        $this->worked($a, 'late', 9.0, 30);
        $this->worked($b, 'late', 9.0, 30);

        $fine = fn () => app(LateEarlyDeductionCalculator::class)->calculate($this->employee, $this->tenantId, $this->month, payableDaysAlreadyCut: true)['late_deduction_amount'];
        $rate = 18000 / Carbon::createFromFormat('Y-m', $this->month)->daysInMonth;
        $this->assertEqualsWithDelta(2 * 0.5 * $rate, $fine(), 0.02);

        $this->service()->add($this->tenantId, $this->employee->id, $a, 'waiver', 1.0);
        $this->assertEqualsWithDelta(0.5 * $rate, $fine(), 0.02);   // only the other late day
    }

    public function test_legacy_engine_pays_adjusted_days_back_too(): void
    {
        if (! DB::table('leave_types')->where('tenant_id', $this->tenantId)->where('is_unpaid', true)->exists()) {
            $this->markTestSkipped('the company has no unpaid leave type (legacy engine refuses to run)');
        }
        [$absentWaived, $absentFromLeave] = [$this->days[0], $this->days[1]];
        $legacy = fn () => app(LegacyPayrollCalculator::class)->calculateDayBreakdownWithPriority($this->employee->id, $absentWaived, $absentFromLeave, [], [], $this->tenantId);

        $before = $legacy();
        $this->service()->add($this->tenantId, $this->employee->id, $absentWaived, 'waiver', 1.0);
        $this->service()->add($this->tenantId, $this->employee->id, $absentFromLeave, 'leave_debit', 0.5, $this->paidType);
        $after = $legacy();

        $this->assertEqualsWithDelta(1.0, $after['present_days'] - $before['present_days'], 0.001);
        $this->assertEqualsWithDelta(0.5, $after['paid_leaves'] - $before['paid_leaves'], 0.001);
        $this->assertEqualsWithDelta(1.5, $before['absent_days'] - $after['absent_days'], 0.001);
        $this->assertSame(AttendanceDayAdjustment::LEAVE_DEBIT, AttendanceDayAdjustment::withoutGlobalScopes()->where('user_id', $this->employee->id)->whereDate('date', $absentFromLeave)->value('type'));
    }
}
