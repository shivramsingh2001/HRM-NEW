<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an employee that Admin / HR changed their employee ID (manual employee ID plan, phase 3).
 * In-app (database) always; email too when the employee has an email address.
 */
class EmployeeIdChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $oldId,
        public string $newId,
        public string $changedBy,
    ) {
    }

    /** @return array<int, string> */
    public function via($notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    private function message(): string
    {
        return "Your employee ID has been changed from {$this->oldId} to {$this->newId}. "
            . "Use {$this->newId} to log in to the mobile app from now on. Your password has not changed.";
    }

    /** @return array<string, mixed> */
    public function toArray($notifiable): array
    {
        return [
            'title' => 'Your employee ID has changed',
            'message' => $this->message(),
            'type' => 'employee_id_changed',
            'old_employee_id' => $this->oldId,
            'new_employee_id' => $this->newId,
            'changed_by' => $this->changedBy,
            'created_at' => now()->toDateTimeString(),
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your employee ID has changed')
            ->greeting('Hello ' . ($notifiable->name ?? '') . ',')
            ->line("Your employee ID has been changed from {$this->oldId} to {$this->newId} by {$this->changedBy}.")
            ->line("Use {$this->newId} to log in to the mobile app from now on. Your password has not changed.")
            ->line('If you did not expect this, please contact your HR team.');
    }
}
