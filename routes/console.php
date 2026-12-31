<?php

use Illuminate\Support\Facades\Schedule;

// Guarantee every tenant's payroll component catalog has the platform's
// default components (Basic Salary, HRA, PF, ESI, ...) — idempotent, skips
// any tenant/code pair that already exists. Tenants are provisioned by the
// separate hrm-superadmin app directly against the shared DB, so this app
// has no create event to hook; running this daily is how a brand-new tenant
// picks up Basic Salary without a manual `--tenant=` run.
Schedule::command('payroll:backfill-component-catalog')
    ->dailyAt('00:10')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/payroll-backfill-component-catalog.log'));

// Keep every active Permanent shift assignment's user_shifts cache extended
// to the rolling horizon — the mechanism that removes any need to manually
// re-assign a standing shift.
Schedule::command('shift:roll-permanent-horizon')
    ->dailyAt('00:20')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/shift-roll-permanent-horizon.log'));

// Shift swap / change requests: expire the ones whose colleague didn't answer
// in time or whose first shift started without a decision.
Schedule::command('shift-requests:expire')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/shift-requests-expire.log'));

// Alert HR/manager when an employee misses check-in past the grace period.
// Dedupe is persisted on user_shifts.missed_checkin_notified; FirebaseService
// degrades gracefully when credentials are absent.
Schedule::command('attendance:check-missed-checkins')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/missed-checkin.log'));

Schedule::command('leaves:credit-weekly')
    ->weekly()
    ->mondays()
    ->at('00:30')
    ->withoutOverlapping()
    ->runInBackground();

// Monthly credits - 1st of every month at 00:30 AM
Schedule::command('leaves:credit-monthly')
    ->monthlyOn(1, '00:30')
    ->withoutOverlapping()
    ->runInBackground();

// Carry forward — daily, before the credits: at the
// start of each credit period (1st of month, Monday, or leave-year start), leave
// above a type's carry-forward limit lapses; carried leave of yearly types not
// used by its expiry date lapses (Company Policies → Leave carry forward).
Schedule::command('leaves:carry-forward')
    ->dailyAt('00:10')
    ->withoutOverlapping()
    ->runInBackground();

// Yearly credits — daily check; each company is credited once per leave year,
// on/after its own leave-year start (Company Policies, default 1 April).
Schedule::command('leaves:credit-yearly')
    ->dailyAt('00:30')
    ->withoutOverlapping()
    ->runInBackground();
    
Schedule::command('attendance:auto-clockout --hours=15')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/auto-clockout.log'));

// Automatic overtime (Company Policies → Overtime, mode "automatic"): yesterday
// + today recalculated from attendance — catches writes that skip the live
// hook (legacy auto clock-out). After auto clock-out has closed the night.
Schedule::command('overtime:auto-calculate')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->runInBackground();

// Fire meeting reminders once a meeting enters its reminder_minutes_before
// window. Runs every five minutes (like the missed-checkin sweep above)
// since the window is minute-granular; reminder_sent dedupes.
Schedule::command('meetings:send-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/meeting-reminders.log'));

// Remind task assignees the day before a deadline, then daily while overdue.
Schedule::command('tasks:deadline-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/task-deadline-reminders.log'));

// Remind project managers/teams when a deadline is within 7 days, then daily while overdue.
Schedule::command('projects:check-deadlines')
    ->dailyAt('08:15')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/project-deadline-reminders.log'));

// Floating week-offs: turn yesterday's (and the month's) missed days into
// week-offs up to each employee's monthly count — before the summaries below.
Schedule::command('weekoffs:allocate-floating')
    ->dailyAt('00:40')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/weekoffs-allocate-floating.log'));

// Comp-off: lapse expired credits, then credit auto-mode employees' worked off-days.
Schedule::command('comp-off:expire')
    ->dailyAt('00:45')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/comp-off.log'));
Schedule::command('comp-off:auto-credit')
    ->dailyAt('00:50')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/comp-off.log'));

// Rebuild the current month's attendance summaries nightly, and on the 1st also
// finalise the month that just ended.
Schedule::command('attendance:update-summaries')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/attendance-summaries.log'));

Schedule::call(function () {
    // Evaluated at fire time so it always targets the month that just ended.
    \Illuminate\Support\Facades\Artisan::call('attendance:update-summaries', [
        '--month' => now()->subMonthNoOverflow()->format('Y-m'),
        '--force' => true,
    ]);
})->monthlyOn(1, '02:00')->name('attendance-summaries-prev-month')->withoutOverlapping();
    
// Daily performance scoring — 90 min after attendance:update-summaries'
// 01:00 run, so yesterday's attendance data has settled. Monthly rollup runs
// after a full month of daily rows exists (replaces the old, from-scratch
// performance:calculate command).
Schedule::command('performance:calculate-daily')
->dailyAt('02:30')
->withoutOverlapping()
->runInBackground()
->appendOutputTo(storage_path('logs/performance-daily.log'));

// Month-to-date rollup (2026-12-14): the performance pages open on the month of
// the latest scored day (App\Support\PerformanceMonth), so refresh that month's
// monthly rows every night after the daily scores — no "score ready" notice.
Schedule::command('performance:rollup-monthly --force --month=' . \App\Support\PerformanceMonth::default())
->dailyAt('03:15')
->withoutOverlapping()
->runInBackground()
->appendOutputTo(storage_path('logs/performance-monthly.log'));

Schedule::command('performance:rollup-monthly --notify')
->monthlyOn(1, '03:00')
->withoutOverlapping()
->runInBackground()
->appendOutputTo(storage_path('logs/performance-monthly.log'));

// Field GPS tracking — meter seat usage for billing.
Schedule::command('field-tracking:meter')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/field-tracking-meter.log'));

// Coming months' partitions of the GPS points table (nothing to do until field-tracking:move-points was used).
Schedule::command('field-tracking:partitions')
    ->dailyAt('00:40')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/field-tracking-partitions.log'));

// GPS day summary (km, first / last place, short route). Must stay BEFORE the 03:45 sweep below, which
// deletes points past a company's retention.
Schedule::command('field-tracking:summarize')
    ->dailyAt('01:20')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/field-tracking-summarize.log'));

// Two-table GPS tracking (sessions + points) — stale-session close + prune.
Schedule::command('field-tracking:sweep-sessions')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/field-tracking-sweep-sessions.log'));

// Old months of GPS points to compressed files; does nothing until LOCATION_RAW_MONTHS is set. After the sweep above.
Schedule::command('field-tracking:archive-months')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/field-tracking-archive-months.log'));

// Biometric-terminal integration — retry stuck punches; prune settled ones.
Schedule::command('biometric:reprocess --remap')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/biometric-reprocess.log'));

Schedule::command('biometric:prune')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/biometric-prune.log'));

// Reconcile terminal user lists against HRM (safety net for the User observer).
Schedule::command('biometric:sync-roster')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/biometric-sync-roster.log'));
// Expense — nudge employees who still hold an UNSPENT advance older than 30 days. Idempotent (an employee
// reminded in the last 7 days is skipped), so a daily run yields at most one reminder a week per person.
Schedule::command('expense:advance-reminders')
    ->dailyAt('09:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/expense-advance-reminders.log'));

// Expense — permanently remove claims that were soft-deleted more than 90 days ago (and their receipts).
Schedule::command('expense:purge-deleted')
    ->weeklyOn(0, '03:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/expense-purge-deleted.log'));

// Broadcast — fire every scheduled broadcast whose scheduled_at has arrived. everyMinute() (not the more
// common 5-minute cadence) because a broadcast scheduled for "9:00am" should land at ~9:00-9:01, not up
// to five minutes late.
Schedule::command('broadcast:send-scheduled')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/broadcast-send-scheduled.log'));

// Scheduled Reports (Reports → Scheduled Reports, 2026-11-10) — every minute so a report set for
// 09:00 lands at ~09:00, and "Send now" goes out within a minute. Each schedule runs in its own
// process (reports:run-schedule); claiming makes overlap safe, the lock just avoids piling up.
Schedule::command('reports:send-scheduled')
    ->everyMinute()
    ->withoutOverlapping(30)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/reports-send-scheduled.log'));

// Daily attendance summary email (2026-12-15) — each active company gets its 7-day summary once its
// send time (default 09:00, company timezone) has passed; daily_summary_mail_logs stops double sends
// and retries a failed send up to 3 times. Every minute so test sends asked for from the superadmin
// panel go out within a minute (a run with nothing due is a handful of light queries).
Schedule::command('attendance:daily-summary-mail')
    ->everyMinute()
    ->withoutOverlapping(30)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/daily-summary-mail.log'));

// Broadcast — flip sent broadcasts past their expires_at to expired, and refresh the list-page stat
// snapshots (delivered/read/click counts) from the live broadcast_recipients rows.
Schedule::command('broadcast:expire')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/broadcast-expire.log'));

// Read notifications past NOTIFICATION_RETENTION_DAYS; off until that is set.
Schedule::command('notifications:prune')
    ->dailyAt('02:20')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/notifications-prune.log'));

// Audit log Phase 4 (2026-12-09): activity log (views & exports) keeps 90 days by default
// (ACTIVITY_LOG_RETENTION_DAYS); audit_logs retention is off unless AUDIT_LOG_RETENTION_DAYS is set.
Schedule::command('activity:prune')
    ->dailyAt('02:40')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/activity-prune.log'));
Schedule::command('audit:prune')
    ->dailyAt('02:50')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/audit-prune.log'));

// Half-day plan Phase 7 (2026-12-09): "tap to fix" / "1 late left" / month-end reminders
// (Company Policies → Penalty from leave → Remind employees; off by default).
Schedule::command('attendance:penalty-notify')
    ->dailyAt('09:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/penalty-notify.log'));
