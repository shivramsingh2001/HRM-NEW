<?php

namespace Tests\Feature;

use App\Models\AttendanceDayAdjustment;
use App\Models\User;
use App\Services\Attendance\DayAdjustmentService;
use App\Services\Attendance\LatePolicyService;
use App\Services\Attendance\PayrollDaysService;
use App\Services\Attendance\PenaltyNotificationService;
use App\Services\Attendance\PenaltySettlementService;
use App\Services\Attendance\PolicyResolver;
use App\Services\AttendanceSummaryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Half-day plan, Phases 4–7 (2026-12-09):
 *  P4 "fix this day" API + history `fixable` flag;
 *  P5 Penalty Review (waive / keep / undo, finalize, request approvals);
 *  P6 late waiver and short leave requests (API, approval, regrading, caps);
 *  P7 absent days from leave, once-only reminders.
 * Dev DB, throwaway employee, policies / locks restored.
 */
class PenaltyReliefTest extends TestCase
{
    private User $admin;

    private User $employee;

    private int $tenantId;

    private string $month;

    /** @var list<string> weekdays of last month without a holiday */
    private array $days;

    private int $paidType;

    private array $policies;

    private array $locks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $this->admin->tenant_id;
        $this->month = Carbon::today()->subMonthNoOverflow()->format('Y-m');
        $this->policies = DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->get()->map(fn ($r) => (array) $r)->all();
        $this->locks = DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)->get()->map(fn ($r) => (array) $r)->all();
        DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)
            ->whereIn('year_month', [$this->month, now()->format('Y-m')])->delete();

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
            'name' => 'PHPUnit Relief '.uniqid(), 'email' => 'relief.'.uniqid().'@phpunit.test',
            'employee_id' => 'PR'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
    }

    protected function tearDown(): void
    {
        $uid = $this->employee->id;
        foreach (['attendance_day_adjustments', 'attendance_day_requests', 'leave_transactions', 'leave_balances', 'attendances', 'attendance_summaries'] as $t) {
            DB::table($t)->where('user_id', $uid)->delete();
        }
        DB::table('notifications')->where('notifiable_id', $uid)->where('notifiable_type', User::class)->delete();
        DB::table('audit_logs')->where('subject_user_id', $uid)->delete();
        DB::table('attendance_period_locks')->where('tenant_id', $this->tenantId)->delete();
        foreach ($this->locks as $l) {
            DB::table('attendance_period_locks')->insert($l);
        }
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->delete();
        foreach ($this->policies as $p) {
            DB::table('attendance_policies')->insert($p);
        }
        app(PolicyResolver::class)->forget();
        User::withoutGlobalScopes()->where('id', $uid)->forceDelete();
        parent::tearDown();
    }

    /** A policy version from $from with these columns set. */
    private function policy(array $set, ?string $from = null): void
    {
        $from ??= "{$this->month}-01";
        $resolver = app(PolicyResolver::class);
        $resolver->forget();
        $base = $resolver->forTenantDate($this->tenantId, $from)->toPersistableArray();
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '>=', $from)->delete();
        DB::table('attendance_policies')->insert(array_merge($base, [
            'penalty_from_leave' => true, 'penalty_leave_order' => (string) $this->paidType,
        ], $set, ['tenant_id' => $this->tenantId, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now()]));
        $resolver->forget();
    }

    private function balance(?float $set = null): float
    {
        if ($set !== null) {
            DB::table('leave_balances')->updateOrInsert(['tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'leave_type_id' => $this->paidType], ['balance' => $set]);
        }

        return (float) DB::table('leave_balances')->where('user_id', $this->employee->id)->where('leave_type_id', $this->paidType)->value('balance');
    }

    private function worked(string $date, string $effective, float $hours = 4.5, array $extra = []): void
    {
        $out = Carbon::parse("$date 10:00:00")->addMinutes((int) round($hours * 60));
        DB::table('attendances')->insert(array_merge([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'date' => $date,
            'clock_in' => "$date 10:00:00", 'clock_out' => $out->format('Y-m-d H:i:s'), 'worked_hours' => $hours,
            'scheduled_shift_start' => '10:00:00', 'scheduled_shift_end' => '19:00:00',
            'attendance_status' => 'present', 'effective_status' => $effective, 'attendance_type' => 'app', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        app(AttendanceSummaryService::class)->updateMonthlySummary($this->employee->id, substr($date, 0, 7), $this->tenantId);
    }

    private function payable(): float
    {
        app(AttendanceSummaryService::class)->updateMonthlySummary($this->employee->id, $this->month, $this->tenantId);

        return (float) app(PayrollDaysService::class)->forMonth($this->employee->id, $this->month, $this->tenantId)['payable_days'];
    }

    /** JWT + Device-Token headers, as the app sends them. */
    private function as(User $user): array
    {
        $device = Str::random(40);
        DB::table('users')->where('id', $user->id)->update(['last_login_token' => $device]);
        $user->last_login_token = $device;

        return ['Authorization' => 'Bearer '.auth('api')->login($user), 'Device-Token' => $device, 'Accept' => 'application/json'];
    }

    public function test_fix_this_day_explains_the_day_and_offers_prefilled_flows(): void
    {
        $this->policy([]);
        $this->balance(2);
        $half = $this->days[0];
        $this->worked($half, 'half_day');

        $data = $this->getJson("/api/user/attendance/day-fix-options?date={$half}", $this->as($this->employee))
            ->assertOk()->assertJson(['success' => true])->json('data');
        $this->assertTrue($data['fixable']);
        $this->assertSame(0.5, (float) $data['lost_days']);
        $this->assertStringStartsWith('Half day', $data['reason']);
        $leave = collect($data['options'])->firstWhere('type', 'apply_leave');
        $this->assertNotNull($leave);
        $this->assertSame(0.5, (float) $leave['prefill']['leave_count']);
        $this->assertContains($this->paidType, array_column($leave['leave_types'], 'id'));

        // History rows gain fixable / fix_reason (additive keys).
        $rows = collect($this->getJson("/api/user/attendance/history?start_date={$half}&end_date={$half}", $this->as($this->employee))
            ->assertOk()->json('data'));
        $this->assertTrue($rows->firstWhere('date', $half)['fixable']);

        // Once HR decides it, it is no longer fixable.
        app(DayAdjustmentService::class)->add($this->tenantId, $this->employee->id, $half, AttendanceDayAdjustment::KEEP, 0.5);
        $this->assertFalse($this->getJson("/api/user/attendance/day-fix-options?date={$half}", $this->as($this->employee))->json('data.fixable'));
    }

    public function test_late_waiver_request_is_capped_approved_and_pays_the_day(): void
    {
        $this->policy(['late_waiver_enabled' => true, 'late_waiver_monthly_cap' => 1, 'penalty_from_leave' => false]);
        [$a, $b] = [$this->days[0], $this->days[1]];
        $this->worked($a, 'half_day');
        $this->worked($b, 'half_day');
        $before = $this->payable();
        $emp = $this->as($this->employee);

        $id = $this->postJson('/api/user/attendance/day-requests', ['kind' => 'late_waiver', 'date' => $a, 'reason' => 'Bus late'], $emp)
            ->assertOk()->json('data.id');
        $this->postJson('/api/user/attendance/day-requests', ['kind' => 'late_waiver', 'date' => $b], $emp)
            ->assertStatus(422)->assertJsonPath('message', 'At most 1 late waiver(s) a month');

        $this->postJson("/api/manager/attendance/day-requests/{$id}/decision", ['action' => 'approved'], $this->as($this->admin))
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $adj = AttendanceDayAdjustment::withoutGlobalScopes()->where('user_id', $this->employee->id)->whereDate('date', $a)->first();
        $this->assertSame('waiver', $adj->type);
        $this->assertSame('request', $adj->source);
        $this->assertEqualsWithDelta(0.5, $this->payable() - $before, 0.001);

        $res = $this->getJson("/api/user/attendance/day-requests?date={$a}", $this->as($this->employee));
        $this->assertSame(1, $res->json('data.rules.late_waiver.used_this_month'));
    }

    public function test_approved_short_leave_stops_the_day_counting_late(): void
    {
        $day = Carbon::yesterday()->toDateString();
        $this->policy(['short_leave_enabled' => true, 'short_leave_minutes' => 120, 'short_leave_monthly_count' => 2,
            'late_attendance_action' => 'half_day', 'monthly_late_allowance' => 0, 'grace_mode' => 'fixed', 'fixed_grace_minutes' => 0, 'grace_minutes' => 0],
            Carbon::yesterday()->startOfMonth()->toDateString());
        $this->worked($day, 'present', 9, ['attendance_status' => 'late', 'late_minutes' => 60, 'clock_in' => "$day 11:00:00", 'clock_out' => "$day 20:00:00"]);
        $late = app(LatePolicyService::class);
        $ym = substr($day, 0, 7);
        $late->recalculateMonth($this->employee->id, $this->tenantId, $ym);
        $this->assertSame(1, $late->excessCounts($this->employee->id, $this->tenantId, $ym)['lateSeen']);
        $this->assertSame('half_day', DB::table('attendances')->where('user_id', $this->employee->id)->value('effective_status'));

        $id = $this->postJson('/api/user/attendance/day-requests', ['kind' => 'short_leave', 'date' => $day, 'side' => 'late', 'minutes' => 60],
            $this->as($this->employee))->assertOk()->json('data.id');
        $this->postJson('/api/user/attendance/day-requests', ['kind' => 'short_leave', 'date' => $day, 'side' => 'late', 'minutes' => 300],
            $this->as($this->employee))->assertStatus(422);
        $this->actingAs($this->admin)->post(route('penalty-review.decide', $id), ['action' => 'approved'])->assertSessionHas('success');

        $this->assertSame(0, $late->excessCounts($this->employee->id, $this->tenantId, $ym)['lateSeen']);
        $this->assertNotSame('half_day', DB::table('attendances')->where('user_id', $this->employee->id)->value('effective_status'));
        $this->assertSame(60, (int) DB::table('attendances')->where('user_id', $this->employee->id)->value('late_minutes')); // stored punch unchanged
    }

    public function test_penalty_review_waive_keep_undo_and_finalize(): void
    {
        $this->policy([]);
        $this->balance(2);
        [$a, $b, $c] = [$this->days[0], $this->days[1], $this->days[2]];
        $this->worked($a, 'half_day');
        $this->worked($b, 'half_day');
        $this->worked($c, 'half_day');
        $uid = $this->employee->id;

        $this->actingAs($this->admin)->get(route('penalty-review.index', ['month' => $this->month, 'user_id' => $uid]))
            ->assertOk()->assertSee('Penalty Review')->assertSee($this->employee->name);

        $this->actingAs($this->admin)->post(route('penalty-review.act'), ['action' => 'waive', 'days' => ["{$uid}|{$a}"]])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('penalty-review.act'), ['action' => 'keep', 'days' => ["{$uid}|{$b}"]])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('penalty-review.act'), ['action' => 'leave', 'days' => ["{$uid}|{$c}"]])->assertSessionHasErrors('leave_type_id');

        // Finalize: only day C is still open → 0.5 from leave; the kept day B is never taken.
        $this->actingAs($this->admin)->post(route('penalty-review.finalize', ['month' => $this->month, 'user_id' => $uid]), ['month' => $this->month])->assertSessionHas('success');
        $this->assertSame(1.5, $this->balance());
        $types = DB::table('attendance_day_adjustments')->where('user_id', $uid)->orderBy('date')->pluck('type')->all();
        $this->assertSame(['waiver', 'keep', 'leave_debit'], $types);

        // Kept days are not paid back by payroll.
        $this->assertArrayNotHasKey($b, app(DayAdjustmentService::class)->forMonth($uid, $this->tenantId, $this->month));

        // Undo the from-leave day: the leave comes back and the day is open again.
        $id = DB::table('attendance_day_adjustments')->where('user_id', $uid)->where('type', 'leave_debit')->value('id');
        $this->actingAs($this->admin)->post(route('penalty-review.undo', $id))->assertSessionHas('success');
        $this->assertSame(2.0, $this->balance());
        $this->assertArrayHasKey($c, app(PenaltySettlementService::class)->lostDays($this->tenantId, $uid, $this->month));
    }

    public function test_absent_days_are_taken_from_leave_only_when_switched_on(): void
    {
        $this->policy(['auto_adjust_absent_from_leave' => false]);
        $this->balance(1);
        $settle = fn () => app(PenaltySettlementService::class)->settle($this->tenantId, $this->month, [$this->employee->id]);

        $this->assertSame(0.0, $settle()['from_leave']);   // plain absences untouched

        $this->policy(['auto_adjust_absent_from_leave' => true]);
        $this->assertEqualsWithDelta(1.0, $settle()['from_leave'], 0.001);
        $this->assertSame(0.0, $this->balance());
    }

    public function test_reminders_go_once_and_only_when_switched_on(): void
    {
        $this->policy(['penalty_notifications' => false, 'fix_reminder_days' => 0]);
        $this->worked($this->days[0], 'half_day');
        $morning = Carbon::parse($this->days[0])->addDay();
        $service = app(PenaltyNotificationService::class);
        $count = fn () => DB::table('notifications')->where('notifiable_id', $this->employee->id)->count();

        $service->run($this->tenantId, $morning);
        $this->assertSame(0, $count());

        $this->policy(['penalty_notifications' => true, 'fix_reminder_days' => 0]);
        DB::table('attendance_policies')->where('tenant_id', $this->tenantId)->where('effective_from', '<', "{$this->month}-01")->update(['penalty_notifications' => true]);
        app(PolicyResolver::class)->forget();
        $service->run($this->tenantId, $morning);
        $this->assertSame(1, $count());
        $this->assertStringContainsStringIgnoringCase('tap to fix', (string) DB::table('notifications')->where('notifiable_id', $this->employee->id)->value('data'));

        $service->run($this->tenantId, $morning);           // same morning again: nothing new
        $this->assertSame(1, $count());
    }

    public function test_company_policies_cards_save_the_new_settings(): void
    {
        $this->actingAs($this->admin)->get(route('workforce-settings.index'))->assertOk()->assertSee('Late waiver &amp; short leave', false);

        $this->actingAs($this->admin)->put(route('day-request-settings.update'), [
            'late_waiver_enabled' => '1', 'late_waiver_monthly_cap' => 3, 'short_leave_minutes' => 90, 'short_leave_monthly_count' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->admin)->put(route('penalty-from-leave-settings.update'), [
            'penalty_from_leave' => '1', 'penalty_leave_order' => [(string) $this->paidType], 'auto_adjust_absent_from_leave' => '1',
            'penalty_notifications' => '1', 'fix_reminder_days' => 4,
        ])->assertSessionHasNoErrors();

        app(PolicyResolver::class)->forget();
        $p = app(PolicyResolver::class)->forTenantDate($this->tenantId, now()->toDateString());
        $this->assertTrue($p->lateWaiverEnabled);
        $this->assertSame(3, $p->lateWaiverMonthlyCap);
        $this->assertFalse($p->shortLeaveEnabled);
        $this->assertSame(90, $p->shortLeaveMinutes);
        $this->assertTrue($p->autoAdjustAbsentFromLeave);
        $this->assertTrue($p->penaltyNotifications);
        $this->assertSame(4, $p->fixReminderDays);
    }
}
