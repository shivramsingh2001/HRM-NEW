<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WeekOffRule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The SQL forms of the "weeks of the month" rule (used by the team-today
 * screen, performance scoring, employee dashboard, mobile history / today and
 * the AI attendance query) agree with WeekOffRule::coversWeek().
 * Jan 2027 Saturdays: 2, 9, 16, 23, 30.
 */
class WeekOffWeeksOfMonthSqlTest extends TestCase
{
    private User $employee;
    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->tenantId = (int) $admin->tenant_id;
        $this->employee = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PHPUnit WOM ' . uniqid(), 'email' => 'wom.' . uniqid() . '@phpunit.test', 'employee_id' => 'WM' . random_int(100000, 999999),
            'password' => bcrypt('secret'), 'role' => 'employee', 'status' => 1, 'tenant_id' => $this->tenantId,
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('user_weekoffs')->where('user_id', $this->employee->id)->delete();
        User::withoutGlobalScopes()->where('id', $this->employee->id)->forceDelete();
        parent::tearDown();
    }

    private function insertSaturday(?array $weeks): void
    {
        DB::table('user_weekoffs')->insert([
            'tenant_id' => $this->tenantId, 'user_id' => $this->employee->id, 'off_type' => 'day_based', 'day_name' => 'Saturday',
            'weeks_of_month' => $weeks === null ? null : json_encode($weeks),
            'start_date' => null, 'end_date' => null, 'created_by' => $this->employee->id, 'status' => 1, 'created_at' => now(),
        ]);
    }

    private function builderSays(string $date): bool
    {
        $q = DB::table('user_weekoffs')->where('user_id', $this->employee->id)->where('off_type', 'day_based');
        WeekOffRule::whereCoversDate($q, Carbon::parse($date));

        return $q->exists();
    }

    private function rawSays(string $date): bool
    {
        $sql = 'SELECT COUNT(*) AS c FROM user_weekoffs wo, (SELECT DATE(?) AS date) d WHERE wo.user_id = ? AND '
            . WeekOffRule::sqlCoversDateExpr('wo.weeks_of_month', 'd.date');

        return (int) DB::selectOne($sql, [$date, $this->employee->id])->c > 0;
    }

    public function test_second_and_fourth_saturday(): void
    {
        $this->insertSaturday([2, 4]);

        foreach (['2027-01-02' => false, '2027-01-09' => true, '2027-01-16' => false, '2027-01-23' => true, '2027-01-30' => false] as $date => $off) {
            $this->assertSame($off, $this->builderSays($date), "builder $date");
            $this->assertSame($off, $this->rawSays($date), "raw $date");
            $this->assertSame($off, WeekOffRule::coversWeek([2, 4], Carbon::parse($date)), "php $date");
        }
    }

    public function test_last_saturday(): void
    {
        $this->insertSaturday(['last']);

        $this->assertTrue($this->builderSays('2027-01-30'));
        $this->assertTrue($this->rawSays('2027-01-30'));
        $this->assertFalse($this->builderSays('2027-01-23'));
        $this->assertFalse($this->rawSays('2027-01-23'));
    }

    public function test_every_week_when_null(): void
    {
        $this->insertSaturday(null);

        foreach (['2027-01-02', '2027-01-16', '2027-01-30'] as $date) {
            $this->assertTrue($this->builderSays($date));
            $this->assertTrue($this->rawSays($date));
        }
    }
}
