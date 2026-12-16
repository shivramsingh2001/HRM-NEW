<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * HR in the mobile app uses the manager screens over every employee
 * (2026-12-11): regularization list + overtime list / approve / reject.
 * A manager still sees only their reportees; nobody but an admin decides
 * on their own request. Shared dev DB — throwaway rows, removed in tearDown.
 */
class HrManagerScreensApiTest extends TestCase
{
    private const TENANT = 7;

    private array $users = [];

    private User $hr;

    private User $manager;

    private User $reportee;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hr = $this->user('hr');
        $this->manager = $this->user('manager');
        $this->reportee = $this->user('employee');
        $this->other = $this->user('employee');
        DB::table('user_reporting_heads')->insert([
            'tenant_id' => self::TENANT, 'user_id' => $this->reportee->id, 'reporting_head_id' => $this->manager->id,
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('attendance_regularizations')->whereIn('user_id', $this->users)->delete();
        DB::table('overtime_requests')->whereIn('user_id', $this->users)->delete();
        DB::table('leaves')->whereIn('user_id', $this->users)->delete();
        DB::table('expenses')->whereIn('user_id', $this->users)->delete();
        DB::table('requests')->whereIn('user_id', $this->users)->delete();
        DB::table('user_job_details')->whereIn('user_id', $this->users)->delete();
        DB::table('user_reporting_heads')->whereIn('user_id', $this->users)->delete();
        User::withoutGlobalScopes()->whereIn('id', $this->users)->forceDelete();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::withoutGlobalScopes()->forceCreate([
            'name' => 'HrScreens ' . $role, 'email' => 'hrs.' . uniqid() . '@phpunit.test', 'password' => bcrypt('x'),
            'employee_id' => 'HRS' . random_int(100000, 999999), 'role' => $role, 'status' => 1,
            'tenant_id' => self::TENANT, 'last_login_token' => Str::random(40),
        ]);
        $this->users[] = $u->id;
        DB::table('user_job_details')->insert(['tenant_id' => self::TENANT, 'user_id' => $u->id]); // expense list inner-joins it

        return $u;
    }

    /** @return array{0:int,1:int,2:int} [leave id, expense id, WFH/travel request id] owned by $owner */
    private function requests(User $owner): array
    {
        $base = ['tenant_id' => self::TENANT, 'user_id' => $owner->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()];

        return [
            DB::table('leaves')->insertGetId($base + ['leave_id' => 'LVT' . random_int(100000, 999999), 'leave_type' => 1,
                'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'total_days' => 1, 'reason' => 'phpunit']),
            DB::table('expenses')->insertGetId($base + ['expense_type' => 1, 'amount' => 10, 'date' => '2026-12-01', 'description' => 'phpunit']),
            DB::table('requests')->insertGetId($base + ['request_type_id' => 1, 'start_date' => '2026-12-01', 'end_date' => '2026-12-01',
                'applied_date' => '2026-12-01', 'reason' => 'phpunit']),
        ];
    }

    /** @return array{0:int[],1:int[],2:int[]} ids in the team leave / expense / request lists */
    private function teamLists(User $viewer): array
    {
        $leave = $this->as($viewer)->getJson('/api/view-team-leave')->assertOk()->assertJson(['success' => true])->json('data');
        $expense = $this->as($viewer)->getJson('/api/view-team-expense')->assertOk()->assertJson(['success' => true])->json('data');
        $request = $this->as($viewer)->getJson('/api/manager/request/view')->assertOk()->assertJson(['success' => true])->json('data');
        $ids = fn ($rows) => array_map('intval', array_column($rows ?? [], 'id'));

        return [$ids($leave), $ids($expense['expenses'] ?? $expense), $ids($request['requests'] ?? [])];
    }

    private function as(User $u): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . auth('api')->login($u), 'Device-Token' => $u->last_login_token]);
    }

    private function regularization(User $owner): int
    {
        return DB::table('attendance_regularizations')->insertGetId([
            'tenant_id' => self::TENANT, 'user_id' => $owner->id, 'date' => '2026-12-01',
            'request_type' => 'missed_punch', 'status' => 'pending', 'reason' => 'phpunit',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function overtime(User $owner, string $date = '2026-12-01'): int
    {
        return DB::table('overtime_requests')->insertGetId([
            'tenant_id' => self::TENANT, 'user_id' => $owner->id, 'date' => $date,
            'overtime_hours' => 2, 'reason' => 'phpunit', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return int[] user ids in a list response */
    private function owners(array $rows, string $key): array
    {
        return array_map('intval', array_column(array_map(fn ($r) => (array) $r, $rows), $key));
    }

    public function test_regularization_list_hr_sees_everyone_manager_sees_reportees(): void
    {
        $this->regularization($this->reportee);
        $this->regularization($this->other);
        $this->regularization($this->hr);

        $hr = $this->as($this->hr)->getJson('/api/manager/attendance/view-regularization?per_page=200&search=phpunit')
            ->assertOk()->assertJson(['success' => true]);
        $seen = $this->owners($hr->json('data'), 'user_id');
        $this->assertContains($this->reportee->id, $seen);
        $this->assertContains($this->other->id, $seen);
        $this->assertNotContains($this->hr->id, $seen, 'HR never lists their own request');
        $this->assertContains($this->other->id, array_column($hr->json('reportees'), 'id'));

        $mgr = $this->as($this->manager)->getJson('/api/manager/attendance/view-regularization?per_page=200&search=phpunit')
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame([$this->reportee->id], array_values(array_unique($this->owners($mgr->json('data'), 'user_id'))));
        $this->assertSame([$this->reportee->id], array_column($mgr->json('reportees'), 'id'));
    }

    public function test_overtime_list_hr_sees_everyone_manager_sees_reportees(): void
    {
        $this->overtime($this->reportee);
        $this->overtime($this->other);
        $this->overtime($this->hr);

        $hr = $this->as($this->hr)->getJson('/api/overtime/pending-approvals?per_page=500')->assertOk()->assertJson(['success' => true]);
        $seen = array_column(array_column($hr->json('data.requests.data'), 'user'), 'id');
        $this->assertContains($this->reportee->id, $seen);
        $this->assertContains($this->other->id, $seen);
        $this->assertNotContains($this->hr->id, $seen);

        $mgr = $this->as($this->manager)->getJson('/api/overtime/pending-approvals?per_page=500')->assertOk();
        $this->assertSame([$this->reportee->id], array_values(array_unique(array_column(array_column($mgr->json('data.requests.data'), 'user'), 'id'))));

        $this->as($this->reportee)->getJson('/api/overtime/pending-approvals')->assertStatus(403);
    }

    public function test_hr_approves_and_rejects_any_employee_overtime_but_not_their_own(): void
    {
        $approve = $this->overtime($this->other);
        $reject = $this->overtime($this->other, '2026-12-02');
        $own = $this->overtime($this->hr);

        $this->as($this->hr)->postJson("/api/overtime/approve/{$approve}")->assertOk()->assertJson(['success' => true]);
        $this->assertSame('approved', DB::table('overtime_requests')->where('id', $approve)->value('status'));

        $this->as($this->hr)->postJson("/api/overtime/reject/{$reject}")->assertOk()->assertJson(['success' => true]);
        $this->assertSame('rejected', DB::table('overtime_requests')->where('id', $reject)->value('status'));

        $this->as($this->hr)->postJson("/api/overtime/approve/{$own}")->assertStatus(403);
        $this->as($this->hr)->postJson("/api/overtime/reject/{$own}")->assertStatus(403);
        $this->assertSame('pending', DB::table('overtime_requests')->where('id', $own)->value('status'));
    }

    /** Phase 3: team leave / expense / WFH-travel lists never hold the caller's own requests. */
    public function test_team_lists_hr_sees_everyone_but_themselves_manager_sees_reportees(): void
    {
        $reportee = $this->requests($this->reportee);
        $other = $this->requests($this->other);
        $own = $this->requests($this->hr);
        $mgrOwn = $this->requests($this->manager);

        [$leave, $expense, $request] = $this->teamLists($this->hr);
        foreach (['leave' => $leave, 'expense' => $expense, 'request' => $request] as $i => $list) {
            $k = array_search($i, ['leave', 'expense', 'request'], true);
            $this->assertContains($reportee[$k], $list, "HR $i: reportee");
            $this->assertContains($other[$k], $list, "HR $i: other employee");
            $this->assertNotContains($own[$k], $list, "HR $i: own request listed");
        }

        [$leave, $expense, $request] = $this->teamLists($this->manager);
        foreach (['leave' => $leave, 'expense' => $expense, 'request' => $request] as $i => $list) {
            $k = array_search($i, ['leave', 'expense', 'request'], true);
            $this->assertContains($reportee[$k], $list, "manager $i: reportee");
            $this->assertNotContains($other[$k], $list, "manager $i: outside the team");
            $this->assertNotContains($mgrOwn[$k], $list, "manager $i: own request listed");
        }
    }

    public function test_hr_cannot_decide_their_own_leave_or_expense(): void
    {
        [$leave, $expense] = $this->requests($this->hr);

        $this->as($this->hr)->getJson("/api/update-team-leave-status/{$leave}?status=approved")->assertStatus(403);
        $this->as($this->hr)->postJson('/api/team/expense-update', ['id' => $expense, 'status' => 'approved'])
            ->assertJson(['success' => false, 'message' => \App\Support\SelfApproval::MESSAGE]);
        $this->assertSame('pending', DB::table('leaves')->where('id', $leave)->value('status'));
        $this->assertSame('pending', DB::table('expenses')->where('id', $expense)->value('status'));
    }

    /** @return array<int, array<string, mixed>> team-view rows of our throwaway users, keyed by user id */
    private function teamView(User $viewer, string $query = ''): array
    {
        $res = $this->as($viewer)->getJson('/api/user/team-view' . $query)->assertOk()->assertJson(['status' => true]);
        $this->lastTeamView = $res->json('data');

        return collect($res->json('data.teams'))->whereIn('id', $this->users)->keyBy('id')->all();
    }

    private array $lastTeamView = [];

    /** Phase 4: team-view — HR every active non-admin employee, a manager their reportees; same keys as before. */
    public function test_team_view_scope_and_unchanged_shape(): void
    {
        $admin = $this->user('admin');

        $hr = $this->teamView($this->hr);
        foreach ([$this->reportee, $this->other, $this->manager] as $u) {
            $this->assertArrayHasKey($u->id, $hr, "HR sees {$u->role} {$u->id}");
        }
        $this->assertArrayNotHasKey($admin->id, $hr, 'admins are not on the team list');
        $this->assertSame(['teams', 'count', 'date', 'day'], array_keys($this->lastTeamView), 'no pagination key unless asked');
        $this->assertSame(['id', 'employee_id', 'name', 'email', 'role', 'designation', 'department', 'profile_image',
            'punch_in', 'punch_out', 'clock_in_lat', 'clock_in_long', 'clock_in_address', 'clock_out_lat', 'clock_out_long',
            'clock_out_address', 'status', 'is_week_off'], array_keys($hr[$this->other->id]));
        $this->assertSame(count($this->lastTeamView['teams']), $this->lastTeamView['count']['total']);

        $this->assertSame([$this->reportee->id], array_keys($this->teamView($this->manager)));
        $this->as($this->reportee)->getJson('/api/user/team-view')->assertJson(['success' => false]);
    }

    public function test_team_view_search_status_filter_and_paging(): void
    {
        // An approved leave today puts `other` on leave (unless today is a company holiday).
        $today = now()->toDateString();
        $holiday = \App\Models\Holiday::withoutGlobalScopes()->where('tenant_id', self::TENANT)->where('status', 1)->whereDate('start_date', $today)->exists();
        DB::table('leaves')->insert(['tenant_id' => self::TENANT, 'user_id' => $this->other->id, 'status' => 'approved',
            'leave_id' => 'LVT' . random_int(100000, 999999), 'leave_type' => 1, 'start_date' => $today, 'end_date' => $today,
            'total_days' => 1, 'reason' => 'phpunit', 'created_at' => now(), 'updated_at' => now()]);

        $found = $this->teamView($this->hr, '?search=' . urlencode($this->other->employee_id));
        $this->assertSame([$this->other->id], array_keys($found));
        $this->assertSame(1, $this->lastTeamView['count']['total']);

        if (! $holiday) {
            $this->assertSame('On Leave', $found[$this->other->id]['status']);
            $this->assertArrayHasKey($this->other->id, $this->teamView($this->hr, '?status=on_leave&per_page=100'));
            $this->assertArrayNotHasKey($this->other->id, $this->teamView($this->hr, '?status=absent&per_page=100'));
        }

        $this->teamView($this->hr, '?per_page=1&page=2');
        $this->assertCount(1, $this->lastTeamView['teams']);
        $this->assertSame(2, $this->lastTeamView['pagination']['page']);
        $this->assertSame(1, $this->lastTeamView['pagination']['per_page']);
        $this->assertSame($this->lastTeamView['count']['total'], $this->lastTeamView['pagination']['total']);
    }

    public function test_manager_cannot_reject_overtime_outside_their_team(): void
    {
        $id = $this->overtime($this->other);

        $this->as($this->manager)->postJson("/api/overtime/reject/{$id}")->assertStatus(403);
        $this->assertSame('pending', DB::table('overtime_requests')->where('id', $id)->value('status'));
    }

    public function test_hr_gets_the_manager_all_projects_list(): void
    {
        $hr = $this->as($this->hr)->getJson('/api/user/get-project')->assertOk()->json();
        $mgr = $this->as($this->manager)->getJson('/api/user/get-project')->assertOk()->json();

        $this->assertSame($mgr, $hr);
        // Only this company's projects (the raw query had no tenant filter before 2026-12-11).
        $mine = DB::table('projects')->where('tenant_id', self::TENANT)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $listed = collect($hr['data'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame($mine, $listed);
    }
}
