<?php

namespace App\Notifications;

use App\Models\ExpenseGroup;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app (database) notification for a whole multi-line claim (GRP-…) — ONE entry per claim
 * instead of one per line. The push is sent by ExpenseNotificationService with the same text.
 * `type` keeps the single-expense values (expense_submitted / expense_approved / expense_rejected)
 * and `expense_id` points at the claim's first line, so existing screens and the mobile app can
 * still open it; `group_number` / `items` identify the claim.
 */
class ExpenseGroupNotification extends Notification
{
    use Queueable;

    /** @param  array<string, mixed>  $data */
    public function __construct(private ExpenseGroup $group, private string $title, private string $message, private array $data)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'group_id' => $this->group->id,
            'group_number' => $this->group->group_number,
            'read_at' => null,
        ] + $this->data;
    }
}
