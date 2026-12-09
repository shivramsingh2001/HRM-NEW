<?php

namespace App\Console\Commands;

use App\Services\Audit\ActivityLogger;
use Illuminate\Console\Command;

/** Audit log Phase 4 — delete activity_logs (views & exports) older than ACTIVITY_LOG_RETENTION_DAYS (default 90). Daily. */
class ActivityPrune extends Command
{
    protected $signature = 'activity:prune {--days= : Override the retention in days}';

    protected $description = 'Delete activity log rows (views / exports) older than the retention period (default 90 days)';

    public function handle(ActivityLogger $activity): int
    {
        $days = (int) ($this->option('days') ?: config('audit.activity_retention_days', 90));
        $deleted = $activity->prune($days);
        $this->info("Deleted {$deleted} activity log row(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
