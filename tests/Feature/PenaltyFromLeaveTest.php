<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Attendance\DayAdjustmentService;
use App\Services\Attendance\PayrollDaysService;
use App\Services\Attendance\PenaltySettlementService;
use App\Services\Attendance\PolicyResolver;
use App\Services\AttendanceSummaryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Half-day plan, Phase 3 — Company Policies → "Penalty from leave": penalty
 * half days (and worked days the rules made absent) are paid from leave
 * balance first, in the policy order; no balance = salary cut; plain absences
 * untouched; re-running takes nothing more; policy off = nothing. Also the
 * settings card. Dev DB, throwaway employee, everything restored.
 */
class PenaltyFromLeaveTest extends TestCase
{
    private User $admin;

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
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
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

        $type = PenaltySettlementService::leaveTypeOptions($this->tenantId)->keys()->first();
        if (! $type) {
            $this->markTestSkipped('the company has no paid leave type');
        }
        $this->paidType = (int) $type;

        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit PFL '.uniqid(), 'email' => 'pfl.'.uniqid().'@phpunit.test',
            'employee_id' => 'PF'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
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

    private function policy(bool $on): void
    {
        $resolver = app(PolicyResolver::class);
        $from = "{$this->month}-01";
        $resolver->forget();
        $base = $resolver->forTenantDate($this->tenantId, $from)->toPersistableArray();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '>=', $from)->delete();
        DB::table('attendance_policies')->insert(array_merge($base, [
            'penalty_from_leave' => $on, 'penalty_leave_order' => (string) $this->paidType,
            'tenant_id' => $this->tenantId, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $resolver->forget();
    }

    private function balance(?float $set = null): float
    {
        if ($set !== null) {
            DB::table('leave_balances')->updateOrInsert(['tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'leave_type_id' => $this->paidType], ['balance' => $set]);
        }

        return (float) DB::table('leave_balances')->where('user_id', $this->employee->id)->where('leave_type_id', $this->paidType)->value('balance');
    }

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

    private function payable(): float
    {
        app(AttendanceSummaryService::class)->updateMonthlySummary($this->employee->id, $this->month, $this->tenantId);

        return (float) app(PayrollDaysService::class)->forMonth($this->employee->id, $this->month, $this->tenantId)['payable_days'];
    }

    private function settle(bool $dry = false): array
    {
        return app(PenaltySettlementService::class)->settle($this->tenantId, $this->month, [$this->employee->id], $dry);
    }

    public function test_penalty_days_are_paid_from_leave_once_and_plain_absences_are_left_alone(): void
    {
        $this->policy(true);
        $this->balance(2);
        [$half, $madeAbsent] = [$this->days[0], $this->days[1]];
        $this->worked($half, 'half_day');            // late / short hours half day
        $this->worked($madeAbsent, 'absent', 8.5);   // worked, but the late rule made it absent
        $before = $this->payable();                  // every other weekday is a plain absence

        $dry = $this->settle(true);
        $this->assertEqualsWithDelta(1.5, $dry['from_leave'], 0.001);
        $this->assertSame(2.0, $this->balance());    // dry run changed nothing

        $r = $this->settle();
        $this->assertEqualsWithDelta(1.5, $r['from_leave'], 0.001);
        $this->assertSame(0.5, $this->balance());
        $this->assertEqualsWithDelta(1.5, $this->payable() - $before, 0.001);

        $again = $this->settle();                    // payroll re-run: nothing more taken
        $this->assertSame(0.0, $again['from_leave']);
        $this->assertSame(0.5, $this->balance());

        $words = app(DayAdjustmentService::class)->describeMonth($this->employee->id, $this->tenantId, $this->month);
        $this->assertCount(2, $words);
        $this->assertStringContainsString('0.5 ', $words[0]);
    }

    public function test_no_balance_left_means_the_salary_is_cut_and_half_a_day_covers_half_an_absent(): void
    {
        $this->policy(true);
        $this->balance(0.5);
        [$a, $b] = [$this->days[0], $this->days[1]];
        $this->worked($a, 'absent', 8.5);            // needs 1 day, only 0.5 left → takes 0.5
        $this->worked($b, 'half_day');               // nothing left → stays a cut

        $r = $this->settle();

        $this->assertEqualsWithDelta(0.5, $r['from_leave'], 0.001);
        $this->assertEqualsWithDelta(1.0, $r['left_unpaid'], 0.001);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_policy_off_takes_nothing(): void
    {
        $this->policy(false);
        $this->balance(2);
        $this->worked($this->days[0], 'half_day');

        $this->assertSame(0.0, $this->settle()['from_leave']);
        $this->assertSame(2.0, $this->balance());
    }

    public function test_company_policies_card_saves_the_setting(): void
    {
        $this->actingAs($this->admin)->get(route('workforce-settings.index'))->assertOk()->assertSee('Penalty from leave');

        $this->actingAs($this->admin)->put(route('penalty-from-leave-settings.update'), [
            'penalty_from_leave' => '1', 'penalty_leave_order' => [(string) $this->paidType, '', ''],
        ])->assertSessionHasNoErrors()->assertRedirect();

        app(PolicyResolver::class)->forget();
        $p = app(PolicyResolver::class)->forTenantDate($this->tenantId, now()->toDateString());
        $this->assertTrue($p->penaltyFromLeave);
        $this->assertSame([$this->paidType], $p->penaltyLeaveTypeIds());

        $this->actingAs($this->admin)->put(route('penalty-from-leave-settings.update'), ['penalty_from_leave' => '1', 'penalty_leave_order' => ['', '', '']])
            ->assertSessionHasErrors('penalty_leave_order');
    }
}
