<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes notifications that were read AND created more than NOTIFICATION_RETENTION_DAYS ago. Off by default (0). */
class NotificationsPrune extends Command
{
    protected $signature = 'notifications:prune {--days= : override NOTIFICATION_RETENTION_DAYS} {--dry-run : only count}';

    protected $description = 'Delete old notifications that were already read (off when 0).';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('notifications.retention_days', 0));
        if ($days <= 0) {
            $this->info('NOTIFICATION_RETENTION_DAYS is not set: nothing deleted.');

            return self::SUCCESS;
        }
        $days = max(30, $days);
        $cutoff = now()->subDays($days);
        $due = fn () => DB::table('notifications')->where('read_at', '<', $cutoff)->where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info("{$due()->count()} read notification(s) older than {$days} days would be deleted.");

            return self::SUCCESS;
        }
        $total = 0;
        while ($ids = $due()->limit(2000)->pluck('id')->all()) { // small steps: people keep getting notifications meanwhile
            $total += DB::table('notifications')->whereIn('id', $ids)->delete();
        }
        $this->info("Deleted {$total} read notification(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
