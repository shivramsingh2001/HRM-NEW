<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Shift\CompanyWeekOffService;
use App\Support\WeekOffPredicate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shift Settings company week-offs (CompanyWeekOffService), e.g. every Sunday
 * + Saturday in the 2nd & 4th week:
 *  - first setup → rows with no start date (every week from the beginning)
 *  - a change → old row ended "today", new rule from "tomorrow" (past stays)
 *  - saving the same thing again changes nothing; saving twice a day is safe
 *  - rows a shift assignment owns are never touched
 * "Today" is pinned to Wed 2027-01-13 (Saturdays: 2, 9, 16, 23, 30).
 */
class CompanyWeekOffServiceTest extends TestCase
{
    private User $employee;
    private int $tenantId;
    private CompanyWeekOffService $service;
    private Carbon $today;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit CWO ' . uniqid(), 'email' => 'cwo.' . uniqid() . '@phpunit.test', 'employee_id' => 'CW' . random_int(100000, 999999),
            'password' => bcrypt('secret'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
        // The new-employee observer may already have given company rows: start clean.
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        $this->service = app(CompanyWeekOffService::class);
        $this->today = Carbon::parse('2027-01-13');
    }

    protected function tearDown(): void
    {
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        parent::tearDown();
    }

    private function apply(array $config, ?Carbon $today = null): array
    {
        return $this->service->applyToEmployees($this->tenantId, [(int) $this->employee->id], $config, (int) $this->employee->id, $today ?? $this->today);
    }

    private function isOff(string $date): bool
    {
        $rows = DB::table('user_weekoffs')->where('user_id', $this->employee->id)->get();

        return WeekOffPredicate::isWeekOff($rows, Carbon::parse($date));
    }

    public function test_config_normalises_and_stores_only_partial_weeks(): void
    {
        $config = CompanyWeekOffService::config(['Sunday', 'Saturday'], ['Saturday' => ['4', '2'], 'Sunday' => []]);

        $this->assertSame(['Sunday' => [], 'Saturday' => [2, 4]], $config);
        $this->assertSame(['Saturday' => [2, 4]], CompanyWeekOffService::weeksForStorage($config));
        $this->assertNull(CompanyWeekOffService::weeksForStorage(['Sunday' => []]));
    }

    public function test_first_setup_applies_from_the_beginning(): void
    {
        $stats = $this->apply(['Sunday' => [], 'Saturday' => [2, 4]]);

        $this->assertSame(2, $stats['created']);
        $this->assertSame(0, DB::table('user_weekoffs')->where('user_id', $this->employee->id)->whereNotNull('start_date')->count());
        $this->assertTrue($this->isOff('2027-01-03'));  // Sunday
        $this->assertTrue($this->isOff('2027-01-09'));  // 2nd Saturday (past)
        $this->assertFalse($this->isOff('2027-01-02')); // 1st Saturday
        $this->assertTrue($this->isOff('2027-01-23'));  // 4th Saturday
        $this->assertFalse($this->isOff('2027-01-30')); // 5th Saturday
    }

    public function test_change_applies_from_tomorrow_and_keeps_the_past(): void
    {
        $this->apply(['Sunday' => [], 'Saturday' => []]); // every Saturday
        $stats = $this->apply(['Sunday' => [], 'Saturday' => [2, 4]]);

        $this->assertSame(['kept' => 1, 'ended' => 1, 'created' => 1], $stats);
        $this->assertTrue($this->isOff('2027-01-02'));  // 1st Saturday, before the change: still off
        $this->assertTrue($this->isOff('2027-01-09'));
        $this->assertFalse($this->isOff('2027-02-06')); // 1st Saturday after the change: working
        $this->assertTrue($this->isOff('2027-02-13'));  // 2nd Saturday after the change
        $this->assertTrue($this->isOff('2027-02-07'));  // Sunday kept
    }

    public function test_saving_the_same_again_changes_nothing(): void
    {
        $this->apply(['Sunday' => [], 'Saturday' => [2, 4]]);
        $before = DB::table('user_weekoffs')->where('user_id', $this->employee->id)->count();

        $stats = $this->apply(['Sunday' => [], 'Saturday' => [2, 4]]);

        $this->assertSame(['kept' => 2, 'ended' => 0, 'created' => 0], $stats);
        $this->assertSame($before, DB::table('user_weekoffs')->where('user_id', $this->employee->id)->count());
    }

    public function test_two_changes_on_the_same_day_do_not_duplicate(): void
    {
        $this->apply(['Saturday' => []]);
        $this->apply(['Saturday' => [2, 4]]);
        $this->apply(['Saturday' => [1, 3]]);

        $future = DB::table('user_weekoffs')->where('user_id', $this->employee->id)->where('start_date', '>', $this->today->toDateString())->get();
        $this->assertCount(1, $future);
        $this->assertSame([1, 3], json_decode($future->first()->weeks_of_month, true));
        $this->assertTrue($this->isOff('2027-02-06'));  // 1st Saturday after
        $this->assertFalse($this->isOff('2027-02-13')); // 2nd Saturday after
    }

    public function test_removing_a_day_ends_it_today(): void
    {
        $this->apply(['Sunday' => [], 'Saturday' => []]);
        $this->apply(['Sunday' => []]);

        $this->assertTrue($this->isOff('2027-01-09'));  // past Saturday stays off
        $this->assertFalse($this->isOff('2027-01-16')); // future Saturday working
    }

    public function test_shift_assignment_rows_are_not_touched(): void
    {
        DB::table('user_weekoffs')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'shift_assignment_id' => 999999999,
            'off_type' => 'day_based', 'day_name' => 'Friday', 'start_date' => null, 'end_date' => null,
            'created_by' => $this->employee->id, 'status' => 1, 'created_at' => now(),
        ]);

        $this->apply(['Sunday' => []]);

        $row = DB::table('user_weekoffs')->where('user_id', $this->employee->id)->where('day_name', 'Friday')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->end_date);
    }

    public function test_new_employee_gets_company_week_offs_once(): void
    {
        $config = ['Sunday' => [], 'Saturday' => [2, 4]];

        $this->assertTrue($this->service->applyToNewEmployee($this->tenantId, (int) $this->employee->id, $config, 1));
        $this->assertFalse($this->service->applyToNewEmployee($this->tenantId, (int) $this->employee->id, $config, 1));
        $this->assertSame(2, DB::table('user_weekoffs')->where('user_id', $this->employee->id)->count());
    }

    public function test_current_config_and_describe_for_employee_360(): void
    {
        $this->apply(['Sunday' => [], 'Saturday' => [2, 4]], Carbon::today());

        $current = $this->service->currentConfig($this->tenantId, (int) $this->employee->id);
        ksort($current);
        $this->assertSame(['Saturday' => [2, 4], 'Sunday' => []], $current);
        $this->assertSame('Sunday, Saturday (2nd & 4th)', CompanyWeekOffService::describe(['Sunday' => [], 'Saturday' => [2, 4]]));
    }

    public function test_assign_shift_writer_saves_and_updates_weeks(): void
    {
        $writer = app(\App\Services\Shift\WeeklyOffWriter::class);
        $uid = (int) $this->employee->id;

        $this->assertSame('created', $writer->save($uid, $this->tenantId, 'Saturday', '2027-01-01', null, $uid, '2,4'));
        $this->assertSame('unchanged', $writer->save($uid, $this->tenantId, 'Saturday', '2027-01-01', null, $uid, '2,4'));
        $this->assertSame('updated', $writer->save($uid, $this->tenantId, 'Saturday', '2027-01-01', null, $uid, ''));

        $row = DB::table('user_weekoffs')->where('user_id', $uid)->where('day_name', 'Saturday')->first();
        $this->assertNull($row->weeks_of_month); // back to every week
    }
}
