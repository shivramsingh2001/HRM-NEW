<?php

namespace App\Services\Attendance;

use App\Mail\DailyAttendanceSummaryMail;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Sends the daily attendance summary email (DailySummaryEmail +
 * DailyAttendanceSummaryMail) to one company and records it in
 * daily_summary_mail_logs — one row per (company, summary day, trigger), so a
 * day is never mailed twice by the scheduler and a failed send is retried a
 * few times.
 *
 * Who gets it: active companies (tenants.status = active with an active /
 * trial subscription that has not ended) whose switches are all on —
 * platform (config + superadmin global), the superadmin per-company switch
 * and the company's own switch.
 */
class DailySummaryMailer
{
    public const LOG_TABLE = 'daily_summary_mail_logs';

    public function __construct(private DailySummaryEmail $builder) {}

    /** Companies that count as active clients today. */
    public function activeTenants(?int $onlyId = null): Collection
    {
        $today = now()->toDateString();

        return Tenant::query()
            ->where('status', 'active')
            ->when($onlyId, fn ($q) => $q->where('id', $onlyId))
            ->whereExists(function ($q) use ($today) {
                $q->from('tenant_subscriptions as s')->whereColumn('s.tenant_id', 'tenants.id')
                    ->where(function ($w) use ($today) {
                        $w->where(fn ($a) => $a->where('s.status', 'active')
                            ->where(fn ($e) => $e->whereNull('s.end_date')->orWhereDate('s.end_date', '>=', $today)))
                            ->orWhere(fn ($t) => $t->where('s.status', 'trial')
                                ->where(fn ($e) => $e->whereNull('s.trial_ends_at')->orWhereDate('s.trial_ends_at', '>=', $today)));
                    });
            })
            ->orderBy('id')
            ->get();
    }

    /** Is this company an active client (the only ones that get the email)? */
    public function isActiveClient(Tenant $tenant): bool
    {
        return $this->activeTenants((int) $tenant->id)->isNotEmpty();
    }

    /** platform_settings key of the superadmin panel's global switch. */
    public const PLATFORM_KEY = 'daily_summary_email.enabled';

    /**
     * Platform-wide switch: the .env kill switch AND the superadmin panel's
     * global switch (platform_settings; a missing row means on).
     */
    public function platformEnabled(): bool
    {
        if (! config('daily_summary_email.enabled', true)) {
            return false;
        }
        if (! Schema::hasTable('platform_settings')) {
            return true;
        }
        $value = DB::table('platform_settings')->where('key', self::PLATFORM_KEY)->value('value');

        return $value === null || (bool) json_decode((string) $value);
    }

    /**
     * Sends the superadmin panel asked for (a daily_summary_mail_logs row with
     * status "requested": recipients = the address to test with, or empty for
     * the company's normal recipients). Each row is claimed first, so two runs
     * never send the same request twice.
     *
     * @return array<int,array{tenant_id:int,status:string}>
     */
    public function processRequests(): array
    {
        $done = [];
        $rows = DB::table(self::LOG_TABLE)->where('status', 'requested')->orderBy('id')->limit(50)->get();
        foreach ($rows as $row) {
            $claimed = DB::table(self::LOG_TABLE)->where('id', $row->id)->where('status', 'requested')
                ->update(['status' => 'sending', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }
            $tenant = Tenant::query()->find($row->tenant_id);
            if (! $tenant) {
                DB::table(self::LOG_TABLE)->where('id', $row->id)->update(['status' => 'failed', 'error' => 'company not found', 'updated_at' => now()]);

                continue;
            }
            // Emails go only to active companies — also for test sends.
            if (! $this->isActiveClient($tenant)) {
                DB::table(self::LOG_TABLE)->where('id', $row->id)
                    ->update(['status' => 'skipped', 'error' => 'company is not active', 'updated_at' => now()]);
                $done[] = ['tenant_id' => (int) $tenant->id, 'status' => 'skipped'];

                continue;
            }
            $to = array_values(array_filter((array) json_decode((string) $row->recipients, true)));
            $result = $this->send($tenant, Carbon::parse($row->summary_date), (string) $row->trigger, $to ?: null);
            $done[] = ['tenant_id' => (int) $tenant->id, 'status' => $result['status']];
        }

        return $done;
    }

    /** Why this company gets no email, or null when it is switched on. */
    public function disabledReason(Tenant $tenant): ?string
    {
        $s = DailySummaryEmail::settings($tenant);
        if (! $this->platformEnabled()) {
            return 'disabled for the whole platform';
        }
        if (! $s['superadmin_enabled']) {
            return 'disabled by superadmin';
        }
        if (! $s['enabled']) {
            return 'disabled by company';
        }

        return null;
    }

    /** Has the company's send time (in its timezone) been reached today? */
    public function isDue(Tenant $tenant, ?Carbon $now = null): bool
    {
        $tz = $tenant->timezone ?: config('app.timezone');
        $local = ($now ?? now())->copy()->setTimezone($tz);
        $sendTime = DailySummaryEmail::settings($tenant)['send_time'];

        return $local->format('H:i') >= (preg_match('/^\d{2}:\d{2}$/', (string) $sendTime) ? $sendTime : DailySummaryEmail::DEFAULTS['send_time']);
    }

    /**
     * Company email + extra recipients (+ the company's Admin / HR users when
     * ticked) — valid, lower-cased, no duplicates.
     *
     * @return array<int,string>
     */
    public function recipients(Tenant $tenant): array
    {
        $s = DailySummaryEmail::settings($tenant);
        $list = [$tenant->email];
        foreach (array_slice((array) $s['extra_recipients'], 0, (int) config('daily_summary_email.max_extra_recipients', 10)) as $e) {
            $list[] = $e;
        }
        if ($s['include_admin_hr']) {
            $list = array_merge($list, DB::table('users')->where('tenant_id', $tenant->id)->where('status', 1)
                ->whereIn('role', ['admin', 'hr'])->pluck('email')->all());
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($e) => strtolower(trim((string) $e)), $list),
            fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL),
        )));
    }

    /** The company's latest send-log rows (newest first) for the history table. */
    public function history(int $tenantId, int $limit = 30): Collection
    {
        return DB::table(self::LOG_TABLE)->where('tenant_id', $tenantId)
            ->orderByDesc('updated_at')->orderByDesc('id')->limit($limit)->get()
            ->map(function ($r) {
                $r->recipients = json_decode((string) $r->recipients, true) ?: [];

                return $r;
            });
    }

    /** When the next scheduled email goes out (company timezone), for the settings page. */
    public function nextSendAt(Tenant $tenant): Carbon
    {
        $tz = $tenant->timezone ?: config('app.timezone');
        [$h, $m] = array_map('intval', explode(':', DailySummaryEmail::settings($tenant)['send_time']) + [0, 0]);
        $next = Carbon::now($tz)->setTime($h, $m);
        $todayDone = ($log = $this->logFor($tenant->id, DailySummaryEmail::defaultLastDay($tenant)->toDateString()))
            && in_array($log->status, ['sent', 'partial'], true);

        return $next->isPast() && $todayDone ? $next->addDay() : ($next->isPast() ? Carbon::now($tz) : $next);
    }

    /** The log row for this company / day / trigger, if any. */
    public function logFor(int $tenantId, string $date, string $trigger = 'schedule'): ?object
    {
        return DB::table(self::LOG_TABLE)->where('tenant_id', $tenantId)
            ->where('summary_date', $date)->where('trigger', $trigger)->first();
    }

    /**
     * Should the scheduler look at this company now? Not once that day was
     * sent (or partly sent), or failed too many times. A day skipped because a
     * switch was off is looked at again, so switching the email back on later
     * that day still sends it; other skips (no recipient / no employees) are
     * final for the day.
     */
    public function needsScheduledSend(Tenant $tenant, string $date): bool
    {
        $log = $this->logFor($tenant->id, $date);
        if (! $log) {
            return true;
        }
        if ($log->status === 'skipped') {
            return str_starts_with((string) $log->error, 'disabled');
        }

        return $log->status === 'failed' && $log->attempts < (int) config('daily_summary_email.max_attempts', 3);
    }

    /** Record a company the scheduler passed over (switched off / no recipients) — once per day. */
    public function logSkipped(Tenant $tenant, string $date, string $reason, string $trigger = 'schedule'): void
    {
        $this->writeLog($tenant->id, $date, $trigger, ['status' => 'skipped', 'error' => $reason, 'recipients' => null, 'recipient_count' => 0]);
    }

    /**
     * Build and send the email for one company (one mail per recipient, so
     * recipients don't see each other) and log the result.
     *
     * @param  array<int,string>|null  $to  override recipients (test send)
     * @return array{status:string, recipients:array<int,string>, error:?string, date:string}
     */
    public function send(Tenant $tenant, ?Carbon $lastDay = null, string $trigger = 'schedule', ?array $to = null): array
    {
        $previous = app()->bound('current_tenant') ? app('current_tenant') : null;
        app()->instance('current_tenant', $tenant);

        $lastDay ??= DailySummaryEmail::defaultLastDay($tenant);
        $date = $lastDay->toDateString();
        $recipients = $to ?? $this->recipients($tenant);

        try {
            if (! $recipients) {
                $this->logSkipped($tenant, $date, 'no valid recipient email', $trigger);

                return ['status' => 'skipped', 'recipients' => [], 'error' => 'no valid recipient email', 'date' => $date];
            }

            $data = $this->builder->build($tenant, $lastDay);
            if (! array_sum(array_column($data['rows'], 'total'))) {
                $this->logSkipped($tenant, $date, 'no active employees', $trigger);

                return ['status' => 'skipped', 'recipients' => $recipients, 'error' => 'no active employees', 'date' => $date];
            }
            $sent = [];
            $errors = [];
            foreach ($recipients as $email) {
                try {
                    Mail::to($email)->send(new DailyAttendanceSummaryMail($data));
                    $sent[] = $email;
                } catch (\Throwable $e) {
                    report($e);
                    $errors[] = $email.': '.mb_substr($e->getMessage(), 0, 200);
                }
            }
            $status = ! $errors ? 'sent' : ($sent ? 'partial' : 'failed');
            $error = $errors ? implode("\n", $errors) : null;
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
            $sent = [];
            $error = mb_substr($e->getMessage(), 0, 500);
        } finally {
            $previous ? app()->instance('current_tenant', $previous) : app()->forgetInstance('current_tenant');
        }

        $this->writeLog($tenant->id, $date, $trigger, [
            'status' => $status,
            'recipients' => json_encode($recipients),
            'recipient_count' => count($sent),
            'error' => $error,
            'sent_at' => $sent ? now() : null,
        ], true);

        return ['status' => $status, 'recipients' => $recipients, 'error' => $error, 'date' => $date];
    }

    private function writeLog(int $tenantId, string $date, string $trigger, array $values, bool $attempt = false): void
    {
        $key = ['tenant_id' => $tenantId, 'summary_date' => $date, 'trigger' => $trigger];
        $existing = DB::table(self::LOG_TABLE)->where($key)->first();
        $values['updated_at'] = now();
        if ($attempt) {
            $values['attempts'] = ($existing->attempts ?? 0) + 1;
        }
        if ($existing) {
            DB::table(self::LOG_TABLE)->where('id', $existing->id)->update($values);
        } else {
            DB::table(self::LOG_TABLE)->insert($key + $values + ['created_at' => now()]);
        }
    }
}
