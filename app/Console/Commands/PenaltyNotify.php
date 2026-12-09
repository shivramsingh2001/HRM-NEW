<?php

namespace App\Console\Commands;

use App\Services\Attendance\PenaltyNotificationService;
use Illuminate\Console\Command;

/**
 * Half-day plan, Phase 7 — daily "tap to fix" / "1 late left" / month-end
 * reminders for companies with Company Policies → Penalty from leave →
 * "Remind employees" on. Each message goes once (safe to re-run).
 */
class PenaltyNotify extends Command
{
    protected $signature = 'attendance:penalty-notify {--tenant= : only this company id}';

    protected $description = 'Remind employees of days with a pay cut they can still fix';

    public function handle(PenaltyNotificationService $service): int
    {
        $r = $service->run($this->option('tenant') ? (int) $this->option('tenant') : null);
        $this->info("{$r['employees']} employee(s) checked, {$r['sent']} reminder(s) sent.");

        return self::SUCCESS;
    }
}
