<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Read notifications
    |--------------------------------------------------------------------------
    |
    | Days to keep notifications the person has already read; `notifications:prune`
    | (daily) deletes older ones. Unread ones are never deleted. 0 = keep forever
    | (default). At least 30: reminders look at recent notifications to not repeat.
    |
    */
    'retention_days' => (int) env('NOTIFICATION_RETENTION_DAYS', 0),

];
