<?php

namespace App\Services\Task;

use App\Models\Task;
use App\Models\TaskAssign;
use App\Models\User;
use App\Support\SelfApproval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who sees and who decides a task, for employees with one or more reporting
 * heads (user_reporting_heads — every head counts, not only the primary one).
 *
 *  - A manager's team tasks: every task assigned to someone who reports to them
 *    (through any head), plus every task they assigned to someone else.
 *  - A self-assigned task (the employee assigned it to themselves:
 *    assigned_by = assigned_to) may be approved / rejected by ANY of the
 *    employee's reporting heads; the first decision wins.
 *  - A task a manager assigned is approved / rejected only by that assigner;
 *    the employee's other heads can see it but not decide it.
 *  - Admin and HR may approve / reject ANY completed task (2026-12-14).
 *  - Nobody decides their own task (App\Support\SelfApproval, admin excepted).
 *
 * Older self-tasks were stored with assigned_by = the primary head (tasks have
 * no "created by"), so they still count as assigned by that head.
 */
class TaskVisibilityService
{
    /** Tasks on a manager's team list (eager loading / filters are up to the caller). */
    public function teamTaskQuery(User $manager): Builder
    {
        return Task::query()->whereIn('tasks.id', fn ($q) => $this->constrainTeamAssigns($q->select('task_id')->from('task_assigns'), (int) $manager->id));
    }

    /**
     * Limit a task_assigns query to a manager's team rows: assigned to someone
     * reporting to them (any head), or assigned by them to someone else.
     * Shared by the mobile list (teamTaskQuery) and the web "Assigned by me" page.
     *
     * @template TQuery of \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     *
     * @param  TQuery  $assigns
     * @return TQuery
     */
    public function constrainTeamAssigns($assigns, int $managerId, string $table = 'task_assigns')
    {
        return $assigns->where(fn ($w) => $w
            ->where(fn ($own) => $own->where("$table.assigned_by", $managerId)->where("$table.assigned_to", '!=', $managerId))
            ->orWhereIn("$table.assigned_to", fn ($sub) => $sub->select('user_id')->from('user_reporting_heads')
                ->where('reporting_head_id', $managerId)->where('user_id', '!=', $managerId)));
    }

    /** An individual task the employee assigned to themselves. */
    public function isSelfAssigned(Task $task): bool
    {
        return $this->isSelfAssignedRows($this->assigns($task));
    }

    /**
     * Same, from plain assignment rows (TaskAssign models or DB rows with
     * assigned_by / assigned_to) — for lists that already loaded them.
     *
     * @param  \Illuminate\Support\Collection<array-key, mixed>  $rows
     */
    public function isSelfAssignedRows($rows): bool
    {
        return $rows->isNotEmpty()
            && $rows->every(fn ($a) => (int) $a->assigned_by === (int) $a->assigned_to);
    }

    /** May $user approve / reject this task at all (ignoring its current status)? */
    public function mayDecide(User $user, Task $task): bool
    {
        return $this->mayDecideRows($user, $this->assigns($task));
    }

    /** @param  \Illuminate\Support\Collection<array-key, mixed>  $rows  the task's assignment rows */
    public function mayDecideRows(User $user, $rows): bool
    {
        // Admin / HR may decide any task (2026-12-14) — but not their own (SelfApproval; admin exempt).
        if (in_array($user->role, ['admin', 'hr'], true)) {
            return $rows->contains(fn ($a) => ! SelfApproval::blocks($user, (int) $a->assigned_to));
        }

        if ($this->isSelfAssignedRows($rows)) {
            $ownerId = (int) $rows->first()->assigned_to;

            return ! SelfApproval::blocks($user, $ownerId) && $this->isReportingHeadOf($user, $ownerId);
        }

        $mine = $rows->filter(fn ($a) => (int) $a->assigned_by === (int) $user->id);

        // Never your own assignment (a manager who assigned a group task that includes themselves).
        return $mine->contains(fn ($a) => ! SelfApproval::blocks($user, (int) $a->assigned_to));
    }

    /**
     * Why $user may not approve / reject the task right now, or null when they may.
     * Call it on a row locked with lockForUpdate(): when two heads decide a
     * self task at once, the second sees the first one's decision.
     */
    public function decisionError(User $user, Task $task, string $notCompletedMessage = 'Only completed tasks can be approved or rejected.'): ?string
    {
        if (! $this->mayDecide($user, $task)) {
            $isOwner = $this->assigns($task)->contains(fn (TaskAssign $a) => (int) $a->assigned_to === (int) $user->id);

            return $isOwner && $this->isSelfAssigned($task)
                ? SelfApproval::MESSAGE
                : 'Only the person who assigned this task can approve/reject it.';
        }

        if ($task->status === 'completed') {
            return null;
        }

        if (in_array($task->status, ['approved', 'rejected'], true)) {
            $approverId = \App\Models\TaskApproval::where('task_id', $task->id)->latest('id')->value('approved_by');
            $by = $approverId ? User::whereKey($approverId)->value('name') : null;

            return 'This task was already ' . $task->status . ($by ? ' by ' . $by : '') . '.';
        }

        return $notCompletedMessage;
    }

    /** May $user approve / reject it now: allowed, and the task is waiting for approval (completed). */
    public function canApprove(User $user, Task $task): bool
    {
        return $task->status === 'completed' && $this->mayDecide($user, $task);
    }

    /**
     * May $user see this task: an assignee, an assigner, or a reporting head
     * (any) of an assignee. Admin / HR visibility stays in TaskPermissionService.
     */
    public function canView(User $user, int $taskId): bool
    {
        $userId = (int) $user->id;

        return TaskAssign::where('task_id', $taskId)
            ->where(function ($q) use ($userId) {
                $q->where('assigned_to', $userId)
                    ->orWhere('assigned_by', $userId)
                    ->orWhereIn('assigned_to', fn ($sub) => $sub->select('user_id')->from('user_reporting_heads')
                        ->where('reporting_head_id', $userId));
            })->exists();
    }

    public function isReportingHeadOf(User $head, int $employeeId): bool
    {
        return in_array((int) $head->id, $this->reportingHeadIds($employeeId), true);
    }

    /** @var array<int, int[]> employee id => head ids, cached for this instance (one list request) */
    private array $headsCache = [];

    /** @return int[] every reporting head of the employee (primary or not), never the employee. */
    public function reportingHeadIds(int $employeeId): array
    {
        return $this->headsCache[$employeeId] ??= DB::table('user_reporting_heads')
            ->where('user_id', $employeeId)
            ->where('reporting_head_id', '!=', $employeeId)
            ->pluck('reporting_head_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, TaskAssign> */
    private function assigns(Task $task)
    {
        return $task->relationLoaded('assignments')
            ? $task->getRelation('assignments')
            : TaskAssign::where('task_id', $task->id)->get();
    }
}
