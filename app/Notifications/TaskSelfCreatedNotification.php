<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** In-app notice to an employee's reporting heads: the employee created a task for themselves. */
class TaskSelfCreatedNotification extends Notification
{
    use Queueable;

    public function __construct(protected Task $task, protected User $employee)
    {
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return [
            'title' => '📋 New Self Task',
            'message' => $this->employee->name . ' added a self task: ' . $this->task->title,
            'type' => 'task_self_created',
            'task_id' => $this->task->id,
            'task_code' => $this->task->task_code,
            'task_title' => $this->task->title,
            'priority' => $this->task->priority,
            'deadline_date' => $this->task->deadline_date,
            'assigned_by_name' => $this->employee->name,
            'assigned_by_id' => $this->employee->id,
            'created_at' => now()->toDateTimeString(),
        ];
    }
}
