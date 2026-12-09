<?php

namespace App\Console\Commands;

use App\Services\Attendance\PenaltySettlementService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Half-day plan, Phase 3 — pay a month's penalty days (late / early /
 * short-hours half days, days the rules made absent) from leave balance, for
 * companies with Company Policies → "Penalty from leave" on. Payroll
 * generation runs the same step for the employees it processes; this command
 * is for checking it first (--dry-run) or settling outside a payroll run.
 */
class SettlePenalties extends Command
{
    protected $signature = 'attendance:settle-penalties
        {month? : Y-m, default last month}
        {--tenant= : company id (required)}
        {--user=* : only these employee ids}
        {--dry-run : show what would be taken, change nothing}';

    protected $description = 'Pay penalty half days from leave balance first (Penalty from leave policy)';

    public function handle(PenaltySettlementService $service): int
    {
        $tenantId = (int) $this->option('tenant');
        if ($tenantId <= 0) {
            $this->error('--tenant=<company id> is required.');

            return self::INVALID;
        }
        $month = (string) ($this->argument('month') ?: Carbon::today()->subMonthNoOverflow()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $this->error('Month must look like 2026-11.');

            return self::INVALID;
        }
        $users = array_map('intval', (array) $this->option('user')) ?: null;
        $dry = (bool) $this->option('dry-run');

        $r = $service->settle($tenantId, $month, $users, $dry);

        foreach ($r['lines'] as $userId => $lines) {
            $this->line("Employee #{$userId}: ".implode('; ', $lines));
        }
        $this->info(($dry ? '[dry run] ' : '')."{$month}: {$r['employees']} employee(s), {$r['from_leave']} day(s) from leave, {$r['left_unpaid']} day(s) left unpaid.");

        return self::SUCCESS;
    }
}
