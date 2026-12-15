<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Attendance\DailySummaryEmail;
use App\Services\Attendance\DailySummaryMailer;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Attendance summary email (current month to date) to every active company.
 *
 * Scheduled every minute (test sends from the superadmin panel go first): each company is mailed once its send time
 * (tenants.settings daily_summary_email.send_time, default 09:00, company
 * timezone) has passed, for the 1st of the month up to today — once per day
 * (daily_summary_mail_logs), failed sends retried up to max_attempts.
 *
 *   php artisan attendance:daily-summary-mail                  normal scheduled run
 *   php artisan attendance:daily-summary-mail --dry-run        show what would be sent, send nothing
 *   php artisan attendance:daily-summary-mail --tenant=7 --date=2026-10-10 --force
 *                                                              send now for that day, even if already sent
 */
class SendDailySummaryMail extends Command
{
    protected $signature = 'attendance:daily-summary-mail
        {--tenant= : Only this company id}
        {--date= : Newest day in the table (Y-m-d); default today in each company\'s timezone}
        {--dry-run : Print the summary and recipients, send and log nothing}
        {--force : Send even if already sent today and before the send time}';

    protected $description = 'Email each active company its month-to-date attendance summary';

    public function handle(DailySummaryMailer $mailer): int
    {
        $date = $this->option('date');
        if ($date && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $this->error('--date must be Y-m-d');

            return self::INVALID;
        }
        $force = (bool) $this->option('force');
        $dry = (bool) $this->option('dry-run');
        $trigger = $force ? 'manual' : 'schedule';

        // Test sends asked for from the superadmin panel (rows with status "requested").
        if (! $dry) {
            foreach ($mailer->processRequests() as $r) {
                $this->line("request #{$r['tenant_id']}: {$r['status']}");
            }
        }

        $tenants = $mailer->activeTenants($this->option('tenant') ? (int) $this->option('tenant') : null);
        if ($tenants->isEmpty()) {
            $this->line('No active company to mail.');

            return self::SUCCESS;
        }

        $counts = ['sent' => 0, 'partial' => 0, 'failed' => 0, 'skipped' => 0, 'waiting' => 0];
        foreach ($tenants as $tenant) {
            /** @var Tenant $tenant */
            try {
                $lastDay = $date ? Carbon::parse($date) : DailySummaryEmail::defaultLastDay($tenant);
                $day = $lastDay->toDateString();
                $label = "#{$tenant->id} {$tenant->company_name}";

                if (! $force && ! $dry && (! $mailer->isDue($tenant) || ! $mailer->needsScheduledSend($tenant, $day))) {
                    $counts['waiting']++;

                    continue;
                }

                if ($reason = $mailer->disabledReason($tenant)) {
                    // Still off for the same reason as last run: nothing new to log or print.
                    $log = $force ? null : $mailer->logFor($tenant->id, $day, $trigger);
                    if (! $dry && $log && $log->status === 'skipped' && $log->error === $reason) {
                        $counts['waiting']++;

                        continue;
                    }
                    if (! $dry) {
                        $mailer->logSkipped($tenant, $day, $reason, $trigger);
                    }
                    $this->line("{$label}: skipped — {$reason}");
                    $counts['skipped']++;

                    continue;
                }

                if ($dry) {
                    $this->dryRun($tenant, $lastDay, $mailer);

                    continue;
                }

                $result = $mailer->send($tenant, $lastDay, $trigger);
                $counts[$result['status']]++;
                $this->line("{$label}: {$result['status']} ({$day}) → ".implode(', ', $result['recipients'])
                    .($result['error'] ? ' — '.str_replace("\n", '; ', $result['error']) : ''));
            } catch (\Throwable $e) {
                // One company failing never stops the others.
                report($e);
                $counts['failed']++;
                $this->error("#{$tenant->id}: ".$e->getMessage());
            } finally {
                app()->forgetInstance('current_tenant');
            }
        }

        // Runs every minute: only write a summary line when something was sent / skipped / failed.
        if (! $dry && array_sum(array_diff_key($counts, ['waiting' => 0]))) {
            $this->info(now()->format('Y-m-d H:i').' '.collect($counts)->filter()->map(fn ($n, $k) => "{$k} {$n}")->implode(', '));
        }

        return self::SUCCESS;
    }

    private function dryRun(Tenant $tenant, Carbon $lastDay, DailySummaryMailer $mailer): void
    {
        app()->instance('current_tenant', $tenant);
        $data = app(DailySummaryEmail::class)->build($tenant, $lastDay);

        $this->info("#{$tenant->id} {$tenant->company_name} — {$data['period']['label']}");
        $this->line('  To: '.(implode(', ', $mailer->recipients($tenant)) ?: '(no valid email — would be skipped)')
            .' | due now: '.($mailer->isDue($tenant) ? 'yes' : 'no'));
        $this->table(
            ['Date', 'Total', 'Present', 'Half day', 'On leave', 'Week off', 'Holiday', 'Absent'],
            array_map(fn ($r) => [$r['label'].($r['holiday_name'] ? " ({$r['holiday_name']})" : ''), $r['total'], $r['present'],
                $r['half_day'], $r['on_leave'], $r['week_off'], $r['holiday'], $r['absent']], $data['rows']),
        );
    }
}
