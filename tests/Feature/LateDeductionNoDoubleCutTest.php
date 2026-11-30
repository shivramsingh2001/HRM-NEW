<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Attendance\LatePolicyService;
use App\Services\Attendance\PolicyResolver;
use App\Services\Payroll\LateEarlyDeductionCalculator;
use App\Services\Payroll\PayrollCalculationEngine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Late Arrival "Mark half day" + "Deduct from payroll" both on: the dynamic
 * payroll already pays the downgraded day as a half day, so the late deduction
 * must charge only what its rule asks BEYOND that — never the same half day
 * twice. The legacy engine (grades by hours, ignores the action) keeps the
 * full deduction. Dev DB; the company's policy versions are restored after.
 */
class LateDeductionNoDoubleCutTest extends TestCase
{
    private User $employee;

    private int $tenantId;

    private array $policies;

    private string $month;

    private float $rate;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        $this->policies = DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->get()->map(fn ($r) => (array) $r)->all();
        $this->month = Carbon::today()->subMonthNoOverflow()->format('Y-m');
        $this->rate = 18000 / Carbon::createFromFormat('Y-m', $this->month)->daysInMonth;
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit LDC '.uniqid(), 'email' => 'ldc.'.uniqid().'@phpunit.test',
            'employee_id' => 'LD'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        // No salary set up for the throwaway employee: basic ₹18,000 a month.
        $this->partialMock(PayrollCalculationEngine::class, fn ($m) => $m->shouldReceive('rawComponentAmount')->andReturn(18000.0));
    }

    protected function tearDown(): void
    {
        DB::table('attendances')->where('user_id', $this->employee->id)->delete();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->delete();
        foreach ($this->policies as $p) {
            DB::table('attendance_policies')->insert($p);
        }
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        app(PolicyResolver::class)->forget();
        parent::tearDown();
    }

    /** One policy for the whole month: allowance 0, so every late day is in excess. */
    private function policy(array $fields): void
    {
        $from = "{$this->month}-01";
        $resolver = app(PolicyResolver::class);
        $resolver->forget();
        $base = $resolver->forTenantDate($this->tenantId, $from)->toPersistableArray();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '>=', $from)->delete();
        DB::table('attendance_policies')->insert(array_merge($base, [
            'day_classification_enabled' => false, 'grace_mode' => 'fixed', 'fixed_grace_minutes' => 10,
            'monthly_late_allowance' => 0, 'late_deduction_enabled' => true,
            'monthly_early_allowance' => 30, 'early_attendance_action' => 'none', 'early_deduction_enabled' => false,
        ], $fields, ['tenant_id' => $this->tenantId, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now()]));
        $resolver->forget();
    }

    private function day(string $dd, int $late = 30, int $early = 0): void
    {
        $date = "{$this->month}-{$dd}";
        DB::table('attendances')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $date,
            'clock_in' => "$date 09:30:00", 'clock_out' => "$date 18:30:00", 'worked_hours' => 9,
            'late_minutes' => $late, 'early_departure_minutes' => $early, 'attendance_status' => $late ? 'late' : 'present',
            'attendance_type' => 'app', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0:float,1:float} [dynamic engine late, legacy engine late] */
    private function lateDeduction(): array
    {
        app(LatePolicyService::class)->recalculateMonth($this->employee->id, $this->tenantId, $this->month);
        $calc = app(LateEarlyDeductionCalculator::class);

        return [
            $calc->calculate($this->employee, $this->tenantId, $this->month, payableDaysAlreadyCut: true)['late_deduction_amount'],
            $calc->calculate($this->employee, $this->tenantId, $this->month)['late_deduction_amount'],
        ];
    }

    public function test_half_day_mark_and_half_day_deduction_cut_once(): void
    {
        $this->policy(['late_attendance_action' => 'half_day', 'late_deduction_mode' => 'half_day']);
        $this->day('05');
        $this->day('06');

        [$dynamic, $legacy] = $this->lateDeduction();
        $this->assertSame(0.0, $dynamic);                                   // already paid as half days
        $this->assertEqualsWithDelta(2 * 0.5 * $this->rate, $legacy, 0.02); // legacy: deduction is the only cut
    }

    public function test_full_day_deduction_on_a_half_day_mark_charges_the_remaining_half(): void
    {
        $this->policy(['late_attendance_action' => 'half_day', 'late_deduction_mode' => 'full_day']);
        $this->day('05');
        $this->day('06');

        $this->assertEqualsWithDelta(2 * 0.5 * $this->rate, $this->lateDeduction()[0], 0.02);
    }

    public function test_absent_mark_already_covers_a_half_day_deduction(): void
    {
        $this->policy(['late_attendance_action' => 'absent', 'late_deduction_mode' => 'half_day']);
        $this->day('05');

        $this->assertSame(0.0, $this->lateDeduction()[0]);
    }

    public function test_without_the_attendance_action_the_deduction_is_charged_in_full(): void
    {
        $this->policy(['late_attendance_action' => 'none', 'late_deduction_mode' => 'half_day']);
        $this->day('05');
        $this->day('06');

        $this->assertEqualsWithDelta(2 * 0.5 * $this->rate, $this->lateDeduction()[0], 0.02);
    }

    public function test_early_rule_on_the_same_day_is_still_charged_once(): void
    {
        $this->policy(['late_attendance_action' => 'half_day', 'late_deduction_mode' => 'half_day',
            'monthly_early_allowance' => 0, 'early_deduction_enabled' => true, 'early_deduction_mode' => 'half_day']);
        $this->day('05', late: 30, early: 30);

        app(LatePolicyService::class)->recalculateMonth($this->employee->id, $this->tenantId, $this->month);
        $r = app(LateEarlyDeductionCalculator::class)->calculate($this->employee, $this->tenantId, $this->month, payableDaysAlreadyCut: true);
        // The half-day mark used up the late half; the separate early rule still charges its half.
        $this->assertSame(0.0, $r['late_deduction_amount']);
        $this->assertEqualsWithDelta(0.5 * $this->rate, $r['early_deduction_amount'], 0.02);
    }
}
