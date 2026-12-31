<?php

namespace App\Console\Commands;

use App\Services\FieldTracking\TrackingDaySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fills attendance_tracking_daily (TrackingDaySummary). Nightly: the last 3 finished days, so a night shift or
 * points sent late are counted. By hand once for all older days: --from=2026-01-01. Never deletes anything.
 */
class FieldTrackingSummarize extends Command
{
    protected $signature = 'field-tracking:summarize
                            {--tenant= : restrict to one tenant}
                            {--from= : first day, Y-m-d (default: --days back)}
                            {--to= : last day, Y-m-d (default and latest possible: yesterday)}
                            {--days=3 : finished days to compute when --from is not given}
                            {--pause=0 : milliseconds to wait after each company-day, to spare a busy server}
                            {--verify : write nothing, compare the stored km with the reports\' km}';

    protected $description = 'Save each employee\'s GPS day (km, first / last place, short route) into attendance_tracking_daily.';

    public function handle(TrackingDaySummary $summary): int
    {
        $yesterday = today()->subDay()->toDateString();
        $from = $this->day('from') ?? today()->subDays(max(1, (int) $this->option('days')))->toDateString();
        $to = min($this->day('to') ?? $yesterday, $yesterday);
        if ($from === '' || $to === '') {
            $this->error('Dates must look like 2026-12-30.');

            return self::INVALID;
        }

        $days = DB::table('attendance_tracking_sessions')->whereBetween('date', [$from, $to])
            ->when($this->option('tenant'), fn ($q, $id) => $q->where('tenant_id', (int) $id))
            ->select('tenant_id', 'date')->distinct()->orderBy('date')->orderBy('tenant_id')->get();
        $verify = (bool) $this->option('verify');
        [$saved, $kept, $different, $failed] = [0, 0, 0, 0];

        foreach ($days as $day) {
            [$tenantId, $date] = [(int) $day->tenant_id, substr((string) $day->date, 0, 10)];
            try {
                if ($verify) {
                    foreach ($summary->differences($tenantId, $date) as $row) {
                        $different++;
                        $this->line("tenant {$tenantId} {$date} employee {$row['user_id']}: saved ".($row['stored'] ?? 'nothing').", report {$row['report']} km");
                    }
                } else {
                    $result = $summary->summarize($tenantId, $date);
                    $saved += $result['saved'];
                    $kept += $result['kept'];
                }
            } catch (\Throwable $e) { // one bad day must not stop the others
                $failed++;
                report($e);
                $this->error("tenant {$tenantId} {$date}: {$e->getMessage()}");
            }
            usleep(max(0, (int) $this->option('pause')) * 1000);
        }

        $this->info("{$from} to {$to}: {$days->count()} company-day(s), ".($verify
            ? "{$different} difference(s)."
            : "{$saved} employee-day(s) saved, {$kept} left as they are (raw points already archived).").($failed ? " {$failed} FAILED." : ''));

        return $failed || $different ? self::FAILURE : self::SUCCESS;
    }

    /** null = option not given, '' = not a date */
    private function day(string $option): ?string
    {
        $value = $this->option($option);
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::hasFormat((string) $value, 'Y-m-d') ? (string) $value : '';
    }
}
