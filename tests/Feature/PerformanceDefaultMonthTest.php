<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PerformanceMonth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Performance pages open on the month of the latest scored day (2026-12-14):
 * team report, reviews, and an employee's own dashboard; a running month's
 * monthly row is refreshed once a day. Shared dev DB — throwaway rows.
 */
class PerformanceDefaultMonthTest extends TestCase
{
    private const TENANT = 7;

    private array $users = [];

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::table('employee_kpi_scores')->whereIn('user_id', $this->users)->delete();
        User::withoutGlobalScopes()->whereIn('id', $this->users)->forceDelete();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::withoutGlobalScopes()->forceCreate([
            'name' => 'PerfMonth ' . $role, 'email' => 'pm.' . uniqid() . '@phpunit.test', 'password' => bcrypt('x'),
            'employee_id' => 'PM' . random_int(100000, 999999), 'role' => $role, 'status' => 1,
            'tenant_id' => self::TENANT, 'last_login_token' => Str::random(40),
        ]);
        $this->users[] = $u->id;

        return $u;
    }

    public function test_default_is_the_month_of_the_latest_scored_day(): void
    {
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->assertSame('2026-12', PerformanceMonth::default());
        $this->assertSame('2026-12-13', PerformanceMonth::scoredUpTo('2026-12'));
        $this->assertNull(PerformanceMonth::scoredUpTo('2026-11'), 'finished month');

        Carbon::setTestNow('2027-01-01 10:00:00');
        $this->assertSame('2026-12', PerformanceMonth::default(), 'on the 1st the new month has no scores yet');
        $this->assertNull(PerformanceMonth::scoredUpTo('2026-12'), 'December is fully scored on 1 Jan');
        $this->assertNull(PerformanceMonth::scoredUpTo('2027-01'), 'nothing scored in January yet');

        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->assertSame('2027-01', PerformanceMonth::default());
        $this->assertSame('2027-01-01', PerformanceMonth::scoredUpTo('2027-01'));
    }

    public function test_team_and_review_pages_open_on_the_current_month(): void
    {
        $admin = $this->user('admin');

        $team = $this->actingAs($admin)->get('/performance/team')->assertOk();
        $this->assertSame(PerformanceMonth::default(), $team->viewData('month'));

        $reviews = $this->actingAs($admin)->get('/performance/reviews')->assertOk();
        $this->assertSame(PerformanceMonth::default(), $reviews->viewData('month'));
    }

    public function test_employee_dashboard_opens_on_the_current_month_and_refreshes_a_stale_row(): void
    {
        $emp = $this->user('employee');
        $month = PerformanceMonth::default();
        DB::table('employee_kpi_scores')->insert([
            'tenant_id' => self::TENANT, 'user_id' => $emp->id, 'reporting_month' => $month . '-01',
            'overall_score' => 1, 'grade' => 'D', 'calculated_at' => now()->subDays(3),
            'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3),
        ]);

        $res = $this->actingAs($emp)->get('/performance/my-dashboard')->assertOk();
        $this->assertSame($month, $res->viewData('month'));

        $calculatedAt = DB::table('employee_kpi_scores')->where('user_id', $emp->id)
            ->where('reporting_month', $month . '-01')->value('calculated_at');
        if (PerformanceMonth::scoredUpTo($month)) {
            $this->assertTrue(Carbon::parse($calculatedAt)->isToday(), 'a running month is re-rolled once a day');
        } else {
            $this->assertFalse(Carbon::parse($calculatedAt)->isToday(), 'a finished month is left alone');
        }
    }
}
