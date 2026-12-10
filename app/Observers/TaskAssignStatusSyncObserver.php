<?php

namespace App\Observers;

use App\Models\Task;
use App\Models\TaskAssign;

/**
 * For an individual (non-group) task the status is kept on tasks.status, but
 * per-employee readers (Performance scoring, reports, deadline reminders) look
 * at task_assigns.individual_status / completed_at. Every place that changes an
 * individual task's status — web detail page, bulk update, mobile app,
 * approval — saves the Task model, so syncing here covers all of them.
 * Group tasks are left alone: their members' rows are the source of truth.
 */
class TaskAssignStatusSyncObserver
{
    private const MAP = [
        'pending' => 'pending',
        'in_progress' => 'in_progress',
        'completed' => 'completed',
        'approved' => 'completed',
    ];

    public function saved(Task $task): void
    {
        if ($task->task_mode === 'group' || ! $task->wasChanged('status')) {
            return;
        }

        $individual = self::MAP[$task->status] ?? null;
        if ($individual === null) {
            return; // rejected / cancelled: leave the member row as it was
        }

        try {
            $now = now();
            $base = TaskAssign::withoutGlobalScopes()->where('task_id', $task->id);

            (clone $base)->update(['individual_status' => $individual, 'updated_at' => $now]);

            if ($individual === 'completed') {
                (clone $base)->whereNull('completed_at')->update(['completed_at' => $now]);
            } else {
                (clone $base)->update(['completed_at' => null]);
            }

            if ($individual !== 'pending') {
                (clone $base)->whereNull('started_at')->update(['started_at' => $now]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
