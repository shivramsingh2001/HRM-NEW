<?php

namespace App\Services\Attendance;

use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Half-day plan, Phase 7 — push reminders so employees fix a day before
 * payroll (Company Policies → Penalty from leave → "Remind employees"; off by
 * default, per employee via the policy). Run daily by attendance:penalty-notify:
 *   - "13 Nov marked half day: tap to fix" for yesterday's day that lost pay;
 *   - "1 late left this month" when the late count reaches the allowance − 1;
 *   - N days before month end: "You have 2 day(s) you can still fix".
 * Each message carries data.type = day_fix (+ date) so the app opens Phase 4's
 * day-fix-options. Every message is sent at most once (cache key per
 * employee / day / kind), so running twice a day changes nothing.
 */
class PenaltyNotificationService
{
    public function __construct(
        private PolicyResolver $policies,
        private PenaltySettlementService $penalties,
        private LatePolicyService $late,
    ) {}

    /** @return array{employees: int, sent: int} */
    public function run(?int $tenantId = null, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $yesterday = $today->copy()->subDay()->toDateString();
        $out = ['employees' => 0, 'sent' => 0];

        // Only companies where some policy version has the reminders on.
        $tenants = DB::table('attendance_policies')->where('penalty_notifications', true)
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))->distinct()->pluck('tenant_id');

        foreach ($tenants as $tid) {
            User::withoutGlobalScopes()->where('tenant_id', $tid)->where('status', 1)
                ->chunkById(200, function ($users) use ($tid, $today, $yesterday, &$out) {
                    foreach ($users as $user) {
                        $policy = $this->policies->forUserDate((int) $tid, (int) $user->id, $today->toDateString());
                        if (! $policy->penaltyNotifications) {
                            continue;
                        }
                        $out['employees']++;
                        $out['sent'] += $this->forEmployee($user, $policy, $today, $yesterday);
                    }
                });
        }

        return $out;
    }

    private function forEmployee(User $user, AttendancePolicySnapshot $policy, Carbon $today, string $yesterday): int
    {
        $tenantId = (int) $user->tenant_id;
        $sent = 0;

        // 1. Yesterday lost pay.
        $day = $this->penalties->lostDays($tenantId, (int) $user->id, substr($yesterday, 0, 7))[$yesterday] ?? null;
        if ($day) {
            $label = Carbon::parse($yesterday)->format('d M');
            $what = $day['status'] === 'half_day' ? 'marked half day' : 'marked absent';
            $sent += $this->send($user, "fix:{$yesterday}", "{$label} {$what}", "{$label} was {$what} (".DayFixService::reason($day, null).'). Tap to fix it before payroll.', $yesterday);
        }

        // 2. One late left this month (only when a late rule acts on the count).
        if ($policy->lateAttendanceAction !== 'none' || $policy->lateDeductionEnabled) {
            $ym = $today->format('Y-m');
            $seen = $this->late->excessCounts((int) $user->id, $tenantId, $ym)['lateSeen'];
            if ($seen >= 1 && $seen === $policy->monthlyLateAllowance - 1) {
                $sent += $this->send($user, "late-left:{$ym}", '1 late left this month',
                    "You have come late {$seen} time(s) in ".$today->format('F').'. One more is allowed; after that late days are cut.', null);
            }
        }

        // 3. N days before month end: days still to fix.
        if ($policy->fixReminderDays > 0 && $today->toDateString() === $today->copy()->endOfMonth()->subDays($policy->fixReminderDays)->toDateString()) {
            $open = count($this->penalties->lostDays($tenantId, (int) $user->id, $today->format('Y-m')));
            if ($open > 0) {
                $sent += $this->send($user, 'cutoff:'.$today->format('Y-m'), 'Fix your attendance before payroll',
                    "You have {$open} day(s) in ".$today->format('F').' with a pay cut that you can still fix — apply leave, regularize or ask for a waiver.', null);
            }
        }

        return $sent;
    }

    /** Send once per key (35 days). */
    private function send(User $user, string $key, string $title, string $body, ?string $date): int
    {
        if (! Cache::add("penalty-notify:{$user->id}:{$key}", 1, now()->addDays(35))) {
            return 0;
        }
        app(NotificationService::class)->sendToUser($user, $title, $body, array_filter(['type' => 'day_fix', 'date' => $date]));

        return 1;
    }
}
