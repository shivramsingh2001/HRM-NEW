<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Services\Task\TaskVisibilityService;
use App\Services\TaskPermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Team tasks for employees with two reporting heads (Phase 1, 2026-12-14):
 * both heads see the employee's tasks; a manager-assigned task is decided only
 * by its assigner; a self-assigned task by any head; never by oneself.
 * Shared dev DB — throwaway rows, removed in tearDown.
 */
class TaskVisibilityServiceTest extends TestCase
{
    private const TENANT = 7;

    private array $users = [];

    private array $tasks = [];

    private User $headA;

    private User $headB;

    private User $emp;

    private User $outsider;

    private User $hr;

    private TaskVisibilityService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(TaskVisibilityService::class);
        $this->headA = $this->user('manager');
        $this->headB = $this->user('manager');
        $this->emp = $this->user('employee');
        $this->outsider = $this->user('manager');
        $this->hr = $this->user('hr');
        foreach ([[$this->headA, 1], [$this->headB, 0]] as [$head, $primary]) {
            DB::table('user_reporting_heads')->insert(['tenant_id' => self::TENANT, 'user_id' => $this->emp->id,
                'reporting_head_id' => $head->id, 'is_primary' => $primary]);
        }
    }

    protected function tearDown(): void
    {
        $this->tasks = array_merge($this->tasks, Task::withoutGlobalScopes()->whereIn('parent_task_id', $this->tasks)
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
        DB::table('task_approvals')->whereIn('task_id', $this->tasks)->delete();
        DB::table('task_assigns')->whereIn('task_id', $this->tasks)->delete();
        Task::withoutGlobalScopes()->whereIn('id', $this->tasks)->forceDelete();
        DB::table('notifications')->whereIn('notifiable_id', $this->users)->delete();
        DB::table('user_reporting_heads')->whereIn('user_id', $this->users)->delete();
        User::withoutGlobalScopes()->whereIn('id', $this->users)->forceDelete();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::withoutGlobalScopes()->forceCreate([
            'name' => 'TaskVis ' . $role, 'email' => 'tv.' . uniqid() . '@phpunit.test', 'password' => bcrypt('x'),
            'employee_id' => 'TV' . random_int(100000, 999999), 'role' => $role, 'status' => 1,
            'tenant_id' => self::TENANT, 'last_login_token' => Str::random(40),
        ]);
        $this->users[] = $u->id;

        return $u;
    }

    private function task(User $by, User $to, string $status = 'completed'): Task
    {
        $task = Task::withoutGlobalScopes()->forceCreate([
            'tenant_id' => self::TENANT, 'title' => 'phpunit task', 'deadline_date' => '2026-12-31', 'status' => $status,
        ]);
        $this->tasks[] = $task->id;
        DB::table('task_assigns')->insert(['tenant_id' => self::TENANT, 'task_id' => $task->id,
            'assigned_by' => $by->id, 'assigned_to' => $to->id, 'created_at' => now(), 'updated_at' => now()]);

        return $task->fresh();
    }

    /** @return int[] */
    private function teamIds(User $manager): array
    {
        return $this->svc->teamTaskQuery($manager)->whereIn('id', $this->tasks)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_both_heads_see_the_employees_tasks_whoever_assigned_them(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);
        $byAtoOutsider = $this->task($this->headA, $this->outsider);

        $this->assertEqualsCanonicalizing([$byA->id, $self->id, $byAtoOutsider->id], $this->teamIds($this->headA),
            'head A: reportee tasks + what A assigned to someone outside the team');
        $this->assertEqualsCanonicalizing([$byA->id, $self->id], $this->teamIds($this->headB),
            'head B: the shared employee tasks, not A\'s outsider task');
        $this->assertSame([], $this->teamIds($this->outsider), 'the outsider assigned nothing and has no reportees here');
    }

    public function test_a_managers_own_self_task_is_not_on_their_team_list(): void
    {
        $own = $this->task($this->headA, $this->headA);

        $this->assertNotContains($own->id, $this->teamIds($this->headA));
    }

    public function test_manager_assigned_task_is_decided_only_by_its_assigner(): void
    {
        $task = $this->task($this->headA, $this->emp);

        $this->assertFalse($this->svc->isSelfAssigned($task));
        $this->assertTrue($this->svc->canApprove($this->headA, $task));
        $this->assertFalse($this->svc->canApprove($this->headB, $task), 'the other head sees it but cannot decide');
        $this->assertFalse($this->svc->canApprove($this->emp, $task));
    }

    public function test_self_assigned_task_is_decided_by_any_head_but_not_the_employee(): void
    {
        $task = $this->task($this->emp, $this->emp);

        $this->assertTrue($this->svc->isSelfAssigned($task));
        $this->assertTrue($this->svc->canApprove($this->headA, $task));
        $this->assertTrue($this->svc->canApprove($this->headB, $task));
        $this->assertFalse($this->svc->canApprove($this->emp, $task), 'nobody approves their own task');
        $this->assertFalse($this->svc->canApprove($this->outsider, $task));
        $this->assertTrue($this->svc->canApprove($this->hr, $task), 'HR may decide any task');
    }

    public function test_only_completed_tasks_can_be_approved_now(): void
    {
        $task = $this->task($this->headA, $this->emp, 'in_progress');

        $this->assertTrue($this->svc->mayDecide($this->headA, $task));
        $this->assertFalse($this->svc->canApprove($this->headA, $task));
    }

    public function test_task_access_includes_every_reporting_head(): void
    {
        $task = $this->task($this->headA, $this->emp);
        $perm = app(TaskPermissionService::class);

        $this->assertTrue($perm->canAccessTask($this->headA, $task->id), 'assigner');
        $this->assertTrue($perm->canAccessTask($this->emp, $task->id), 'assignee');
        $this->assertTrue($perm->canAccessTask($this->headB, $task->id), 'the other reporting head (new)');
        $this->assertTrue($perm->canAccessTask($this->hr, $task->id), 'HR, as before');
        $this->assertFalse($perm->canAccessTask($this->outsider, $task->id));
    }

    public function test_self_task_from_the_app_is_the_employees_own_and_every_head_is_told(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer ' . auth('api')->login($this->emp), 'Device-Token' => $this->emp->last_login_token])
            ->postJson('/api/manager/task-assign', ['title' => 'phpunit self task', 'description' => 'x', 'task_date' => now()->toDateString(),
                'deadline_date' => now()->addDays(5)->toDateString(), 'priority' => 'medium', 'self_assigned' => 1])
            ->assertOk()->assertJson(['success' => true]);

        $assign = DB::table('task_assigns')->where('assigned_to', $this->emp->id)->first();
        $this->assertNotNull($assign);
        $this->tasks[] = (int) $assign->task_id;
        $this->assertSame((int) $this->emp->id, (int) $assign->assigned_by, 'saved as the employee\'s own task, not the primary head\'s');
        $this->assertTrue($this->svc->isSelfAssigned(Task::withoutGlobalScopes()->find($assign->task_id)));

        $notified = DB::table('notifications')->where('type', \App\Notifications\TaskSelfCreatedNotification::class)
            ->whereIn('notifiable_id', [$this->headA->id, $this->headB->id, $this->outsider->id])->pluck('notifiable_id')
            ->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$this->headA->id, $this->headB->id], $notified, 'both heads, nobody else');
    }

    public function test_status_updates_on_a_self_task_reach_every_head(): void
    {
        $task = $this->task($this->emp, $this->emp, 'in_progress');

        app(\App\Services\TaskNotificationService::class)->notifyTaskStatusUpdate($task, $this->emp, 'pending', 'in_progress');

        $notified = DB::table('notifications')->where('type', \App\Notifications\TaskStatusUpdateNotification::class)
            ->whereIn('notifiable_id', $this->users)->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$this->headA->id, $this->headB->id], $notified);
    }

    /** @return array<int, array<string, mixed>> list rows keyed by task id (only this test's tasks) */
    private function apiList(User $viewer, array $query = []): array
    {
        $res = $this->withHeaders(['Authorization' => 'Bearer ' . auth('api')->login($viewer), 'Device-Token' => $viewer->last_login_token])
            ->getJson('/api/manager/task/view-assign-by-me?' . http_build_query($query + ['per_page' => 100]))
            ->assertOk()->assertJson(['success' => true])->assertJsonStructure(['data', 'pagination' => ['current_page', 'total']]);

        return collect($res->json('data'))->whereIn('id', $this->tasks)->keyBy('id')->all();
    }

    public function test_manager_list_shows_the_whole_team_with_real_assigner_and_approve_flag(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);
        $toOutsider = $this->task($this->headA, $this->outsider, 'pending');

        $forB = $this->apiList($this->headB);
        $this->assertEqualsCanonicalizing([$byA->id, $self->id], array_keys($forB));
        $this->assertSame($this->headA->name, $forB[$byA->id]['assigned_by'], 'real assigner, not the caller');
        $this->assertFalse($forB[$byA->id]['can_approve'], 'B sees A\'s task but cannot decide it');
        $this->assertFalse($forB[$byA->id]['is_self_assigned']);
        $this->assertSame($this->emp->name, $forB[$self->id]['assigned_by'], 'self task shows the employee');
        $this->assertTrue($forB[$self->id]['is_self_assigned']);
        $this->assertTrue($forB[$self->id]['can_approve'], 'any head approves a completed self task');
        foreach (['id', 'task_code', 'title', 'priority', 'status', 'task_date', 'deadline_date', 'project_name', 'project_code', 'assigned_to', 'assigned_by', 'task_mode'] as $key) {
            $this->assertArrayHasKey($key, $forB[$byA->id], "old key $key kept");
        }

        $forA = $this->apiList($this->headA);
        $this->assertEqualsCanonicalizing([$byA->id, $self->id, $toOutsider->id], array_keys($forA));
        $this->assertTrue($forA[$byA->id]['can_approve']);
        $this->assertFalse($forA[$toOutsider->id]['can_approve'], 'not completed yet');

        $this->assertEqualsCanonicalizing([$byA->id, $self->id], array_keys($this->apiList($this->headA, ['assigned_to' => $this->emp->id])), 'assigned_to filter');
        $this->assertSame([$toOutsider->id], array_keys($this->apiList($this->headA, ['status' => 'pending'])), 'status filter');
        $this->assertSame([], $this->apiList($this->outsider));
    }

    private function approveApi(User $by, Task $task, string $status = 'approved'): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . auth('api')->login($by), 'Device-Token' => $by->last_login_token])
            ->postJson('/api/manager/update-approval', ['id' => $task->id, 'status' => $status, 'remarks' => 'phpunit'])->assertOk();
    }

    private function trackChildren(Task $task): void
    {
        foreach (Task::withoutGlobalScopes()->where('parent_task_id', $task->id)->pluck('id') as $id) {
            $this->tasks[] = (int) $id;
        }
    }

    public function test_any_head_approves_a_self_task_and_the_second_head_is_told_it_is_done(): void
    {
        $self = $this->task($this->emp, $this->emp);

        $this->approveApi($this->headB, $self)->assertJson(['success' => true]);
        $this->assertSame('approved', Task::withoutGlobalScopes()->find($self->id)->status);
        $this->assertSame((int) $this->headB->id, (int) DB::table('task_approvals')->where('task_id', $self->id)->value('approved_by'));

        $this->approveApi($this->headA, $self)->assertJson(['success' => false,
            'message' => 'This task was already approved by ' . $this->headB->name . '.']);
        $this->assertSame(1, DB::table('task_approvals')->where('task_id', $self->id)->count(), 'first decision wins');

        $types = fn (User $u) => DB::table('notifications')->where('notifiable_id', $u->id)
            ->where('type', \App\Notifications\TaskStatusUpdateNotification::class)->count();
        $this->assertSame(1, $types($this->emp), 'employee: approved');
        $this->assertSame(1, $types($this->headA), 'other head: info notice');
        $this->assertSame(0, $types($this->headB), 'not about your own action');
    }

    public function test_other_head_cannot_decide_a_managers_task_and_nobody_decides_their_own(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $this->approveApi($this->headB, $byA)->assertJson(['success' => false,
            'message' => 'Only the person who assigned this task can approve/reject it.']);
        $this->assertSame('completed', Task::withoutGlobalScopes()->find($byA->id)->status);

        $self = $this->task($this->emp, $this->emp);
        $this->approveApi($this->emp, $self)->assertJson(['success' => false, 'message' => \App\Support\SelfApproval::MESSAGE]);
    }

    public function test_rejected_self_task_comes_back_as_a_self_task(): void
    {
        $self = $this->task($this->emp, $this->emp);

        $this->approveApi($this->headA, $self, 'rejected')->assertJson(['success' => true]);
        $this->trackChildren($self);
        $child = Task::withoutGlobalScopes()->where('parent_task_id', $self->id)->first();
        $this->assertNotNull($child);
        $this->assertTrue($this->svc->isSelfAssigned($child));
    }

    public function test_web_approval_follows_the_same_rules(): void
    {
        $self = $this->task($this->emp, $this->emp);
        $byA = $this->task($this->headA, $this->emp);

        $this->actingAs($this->headB)->postJson('/tasks/approval-status', ['task_id' => $byA->id, 'status' => 'approved', 'remarks' => 'x'])
            ->assertStatus(400)->assertJson(['message' => 'Only the person who assigned this task can approve/reject it.']);
        $this->actingAs($this->headB)->postJson('/tasks/approval-status', ['task_id' => $self->id, 'status' => 'approved', 'remarks' => 'x'])
            ->assertOk()->assertJson(['success' => true]);
        $this->actingAs($this->headA)->postJson('/tasks/approval-status', ['task_id' => $self->id, 'status' => 'approved', 'remarks' => 'x'])
            ->assertStatus(400)->assertJson(['message' => 'This task was already approved by ' . $this->headB->name . '.']);
    }

    private function apiGet(User $viewer, string $url): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . auth('api')->login($viewer), 'Device-Token' => $viewer->last_login_token])
            ->getJson($url)->assertOk();
    }

    public function test_task_detail_opens_for_every_head_with_approve_and_self_flags(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);

        $this->apiGet($this->headB, '/api/task/view-detail/' . $byA->id)->assertJson(['success' => true,
            'data' => ['id' => $byA->id, 'can_approve' => false, 'is_self_assigned' => false, 'self_assigned' => 0]]);
        $this->apiGet($this->headA, '/api/task/view-detail/' . $byA->id)->assertJson(['data' => ['can_approve' => true]]);
        $this->apiGet($this->headB, '/api/task/view-detail/' . $self->id)->assertJson(['success' => true,
            'data' => ['can_approve' => true, 'is_self_assigned' => true, 'self_assigned' => 1]]);
        $this->apiGet($this->emp, '/api/task/view-detail/' . $self->id)->assertJson(['data' => ['can_approve' => false]]);
        $this->apiGet($this->outsider, '/api/task/view-detail/' . $self->id)
            ->assertJson(['success' => false, 'message' => 'You do not have access to this task.']);
    }

    public function test_employee_own_list_flags_self_tasks(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);

        $rows = collect($this->apiGet($this->emp, '/api/task/view-assign-to-me?per_page=100')->json('data'))->keyBy('id');
        $this->assertFalse($rows[$byA->id]['is_self_assigned']);
        $this->assertSame($this->headA->name, $rows[$byA->id]['assigned_by']);
        $this->assertTrue($rows[$self->id]['is_self_assigned']);
        $this->assertSame($this->emp->name, $rows[$self->id]['assigned_by']);
    }

    public function test_web_assigned_by_me_page_shows_the_team_with_approve_only_where_allowed(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);

        $res = $this->actingAs($this->headB)->get('/tasks/assigned-by-me?per_page=100')->assertOk();
        $rows = collect($res->viewData('tasks')->items())->keyBy('id');
        $this->assertTrue($rows->has($byA->id), 'second head sees the shared employee\'s task');
        $this->assertTrue($rows->has($self->id), 'and the self task');
        $this->assertFalse($rows[$byA->id]->can_approve);
        $this->assertFalse($rows[$byA->id]->assigned_by_me, 'no edit / delete for the other head');
        $this->assertTrue($rows[$self->id]->can_approve);
        $this->assertTrue($rows[$self->id]->is_self_assigned);
        $res->assertSee('Self assigned');

        $forA = collect($this->actingAs($this->headA)->get('/tasks/assigned-by-me')->viewData('tasks')->items())->keyBy('id');
        $this->assertTrue($forA[$byA->id]->can_approve);
        $this->assertTrue($forA[$byA->id]->assigned_by_me);
    }

    public function test_web_task_page_shows_approve_to_the_right_people(): void
    {
        $byA = $this->task($this->headA, $this->emp);
        $self = $this->task($this->emp, $this->emp);

        $this->assertTrue($this->actingAs($this->headB)->get('/tasks/view-details/' . $self->id)->assertOk()->viewData('canApprove'));
        $this->assertFalse($this->actingAs($this->headB)->get('/tasks/view-details/' . $byA->id)->assertOk()->viewData('canApprove'));
        $this->assertTrue($this->actingAs($this->headA)->get('/tasks/view-details/' . $byA->id)->assertOk()->viewData('canApprove'));
        $this->assertFalse($this->actingAs($this->emp)->get('/tasks/view-details/' . $self->id)->assertOk()->viewData('canApprove'));
    }

    public function test_admin_and_hr_decide_any_task_and_the_assigner_is_told(): void
    {
        $admin = $this->user('admin');
        $byA = $this->task($this->headA, $this->emp);
        $byA2 = $this->task($this->headA, $this->emp);

        $this->assertTrue($this->svc->canApprove($admin, $byA));
        $this->assertTrue($this->svc->canApprove($this->hr, $byA));

        $this->approveApi($admin, $byA)->assertJson(['success' => true]);
        $this->assertSame((int) $admin->id, (int) DB::table('task_approvals')->where('task_id', $byA->id)->value('approved_by'));
        $this->approveApi($this->hr, $byA)->assertJson(['success' => false,
            'message' => 'This task was already approved by ' . $admin->name . '.']);

        $this->actingAs($this->hr)->postJson('/tasks/approval-status', ['task_id' => $byA2->id, 'status' => 'rejected', 'remarks' => 'x'])
            ->assertOk()->assertJson(['success' => true]);
        $this->trackChildren($byA2);

        $notices = DB::table('notifications')->where('notifiable_id', $this->headA->id)
            ->where('type', \App\Notifications\TaskStatusUpdateNotification::class)->count();
        $this->assertSame(2, $notices, 'the assigning manager hears about both decisions');
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->headB->id)->count(), 'not the other head of a manager task');
    }

    public function test_hr_cannot_decide_their_own_task_but_admin_can(): void
    {
        $admin = $this->user('admin');
        $hrOwn = $this->task($this->headA, $this->hr);
        $adminOwn = $this->task($this->headA, $admin);

        $this->assertFalse($this->svc->canApprove($this->hr, $hrOwn));
        $this->assertTrue($this->svc->canApprove($admin, $adminOwn), 'SelfApproval exempts admin');
    }
}
