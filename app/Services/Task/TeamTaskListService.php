<?php

namespace App\Services\Task;

use App\Models\Task;
use App\Models\TaskAssign;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The mobile manager task list (GET /api/manager/task/view-assign-by-me).
 *
 * Since 2026-12-14 (team tasks, Phase 3) it lists every task of everyone who
 * reports to the manager through ANY reporting head, plus the tasks the
 * manager assigned to anyone else (TaskVisibilityService::teamTaskQuery).
 * Row keys are unchanged; `assigned_by` is now the real assigner's name (it
 * was always the caller's name) — the employee's own name for a self task —
 * and two keys are added: can_approve, is_self_assigned.
 */
class TeamTaskListService
{
    public function __construct(private TaskVisibilityService $visibility)
    {
    }

    /** @return array{0: \Illuminate\Support\Collection<int, array<string, mixed>>, 1: LengthAwarePaginator<int, \Illuminate\Database\Eloquent\Model>} */
    public function list(User $me, array $input): array
    {
        $query = $this->visibility->teamTaskQuery($me)
            ->with(['project', 'assignments.assignedTo', 'assignments.assignedBy']);

        $this->applyFilters($query, $input);
        $this->applySort($query, $input['sort_by'] ?? 'priority_desc');

        $tasks = $query->paginate($input['per_page'] ?? 15);
        /** @var \Illuminate\Support\Collection<int, array<string, mixed>> $rows */
        $rows = collect($tasks->items())->map(fn ($task) => $this->row($me, $task))->values();

        return [$rows, $tasks];
    }

    /** @return array<string, mixed> */
    private function row(User $me, \Illuminate\Database\Eloquent\Model $task): array
    {
        assert($task instanceof Task);
        /** @var \Illuminate\Support\Collection<int, TaskAssign> $assigns */
        $assigns = $task->getRelation('assignments');
        $mine = $assigns->first(fn (TaskAssign $a) => (int) $a->assigned_by === (int) $me->id);
        $assigner = ($mine ?? $assigns->first())?->getRelation('assignedBy');

        return [
            'id' => $task->id,
            'task_code' => $task->task_code,
            'title' => $task->title,
            'priority' => $task->priority,
            'status' => $task->status,
            'task_date' => $task->task_date,
            'deadline_date' => $task->deadline_date,
            'project_name' => $task->project->name ?? null,
            'project_code' => $task->project->project_code ?? null,
            'assigned_to' => $assigns->first()?->getRelation('assignedTo')?->name,
            'assigned_by' => $assigner->name ?? 'NA',
            'task_mode' => $task->task_mode,
            'can_approve' => $this->visibility->canApprove($me, $task),
            'is_self_assigned' => $this->visibility->isSelfAssigned($task),
        ];
    }

    private function applyFilters($query, array $input): void
    {
        $filled = fn (string $key) => isset($input[$key]) && $input[$key] !== '' && $input[$key] !== 'all';

        if ($filled('assigned_to')) {
            $query->whereIn('tasks.id', fn ($q) => $q->select('task_id')->from('task_assigns')
                ->where('assigned_to', $input['assigned_to']));
        }
        if ($filled('project_id')) {
            $query->where('project_id', $input['project_id']);
        }
        if (! empty($input['date_from'])) {
            $query->whereDate('deadline_date', '>=', $input['date_from']);
        }
        if (! empty($input['date_to'])) {
            $query->whereDate('deadline_date', '<=', $input['date_to']);
        }
        if (array_key_exists('status', $input) && $input['status'] !== 'all') {
            $query->where('status', $input['status']);
        }
        if (array_key_exists('priority', $input) && $input['priority'] !== 'all') {
            $query->where('priority', $input['priority']);
        }
    }

    private function applySort($query, string $sortBy): void
    {
        match ($sortBy) {
            'priority_asc' => $query->orderByRaw("FIELD(priority, 'low', 'medium', 'high', 'critical')"),
            'deadline_asc' => $query->orderBy('deadline_date', 'asc'),
            'deadline_desc' => $query->orderBy('deadline_date', 'desc'),
            'created_desc' => $query->orderBy('task_date', 'desc'),
            'created_asc' => $query->orderBy('task_date', 'asc'),
            default => $query->orderByRaw("FIELD(priority, 'critical', 'high', 'medium', 'low')"),
        };
    }

    /**
     * Web "Assigned by me" page: attach each row's members (one query) plus the
     * flags the Blade uses — is_self_assigned, can_approve (assigner of a manager
     * task / any reporting head of a self task), assigned_by_me (edit / delete),
     * and the single-assignee convenience fields the page already expects.
     *
     * @param  \Illuminate\Contracts\Pagination\Paginator|iterable<int, \Illuminate\Database\Eloquent\Model>  $tasks  a page of Task models
     */
    public function attachWebMembers($tasks, User $me): void
    {
        $tasks = $tasks instanceof \Illuminate\Contracts\Pagination\Paginator ? $tasks->items() : collect($tasks)->all();
        $ids = array_map(fn ($t) => $t->getKey(), $tasks);
        $members = \Illuminate\Support\Facades\DB::table('task_assigns')
            ->leftJoin('users', 'task_assigns.assigned_to', '=', 'users.id')
            ->leftJoin('user_basic_details', 'users.id', '=', 'user_basic_details.user_id')
            ->whereIn('task_assigns.task_id', $ids)
            ->select('task_assigns.task_id', 'task_assigns.assigned_by', 'task_assigns.assigned_to', 'task_assigns.member_role',
                'task_assigns.individual_status', 'users.id as user_id', 'users.name', 'users.email', 'users.employee_id',
                'user_basic_details.profile_image')
            ->get()->groupBy('task_id');

        foreach ($tasks as $t) {
            $rows = $members->get($t->getKey(), collect());
            $first = $rows->first();
            $t->setAttribute('members', $rows);
            $t->setAttribute('member_count', $rows->count());
            $t->setAttribute('is_self_assigned', $this->visibility->isSelfAssignedRows($rows));
            $t->setAttribute('can_approve', $t->getAttribute('status') === 'completed' && $this->visibility->mayDecideRows($me, $rows));
            $t->setAttribute('assigned_by_me', $rows->contains(fn ($m) => (int) $m->assigned_by === (int) $me->id));
            $t->setAttribute('assigned_to_name', $first->name ?? null);
            $t->setAttribute('assigned_to_email', $first->email ?? null);
            $t->setAttribute('assigned_to_employee_id', $first->employee_id ?? null);
            $t->setAttribute('assigned_to_id', $first->user_id ?? null);
            $t->setAttribute('assigned_to_image', $first->profile_image ?? null);
        }
    }
}
