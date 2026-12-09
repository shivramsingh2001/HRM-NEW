<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDayRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Leave\CompOffService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Half-day plan, Phase 4 — "Fix this day" for employees.
 *
 * For a day that lost pay (half day, absent; PenaltySettlementService::lostDays)
 * this says why, and what the employee can still do about it — each option
 * opens an EXISTING flow prefilled (apply leave with the session set,
 * regularization, comp-off balance) or a Phase 6 request (late waiver / short
 * leave). Nothing here writes. Also adds `fixable` / `fix_reason` to the
 * mobile attendance history (additive keys only).
 */
class DayFixService
{
    public function __construct(
        private PenaltySettlementService $penalties,
        private PeriodLockService $locks,
        private DayRequestService $requests,
    ) {}

    /** @return array<string, mixed> */
    public function options(User $user, string $date): array
    {
        $tenantId = (int) $user->tenant_id;
        $userId = (int) $user->id;
        $date = Carbon::parse($date)->toDateString();
        $ym = substr($date, 0, 7);
        $locked = $this->locks->isLocked($tenantId, $ym);
        $day = $date <= Carbon::today()->toDateString() ? ($this->penalties->lostDays($tenantId, $userId, $ym)[$date] ?? null) : null;
        $row = DB::table('attendances')->where('tenant_id', $tenantId)->where('user_id', $userId)->where('date', $date)
            ->first(['late_minutes', 'early_departure_minutes', 'policy_note']);
        $features = app(FeatureService::class);

        $out = [
            'date' => $date,
            'fixable' => $day !== null && ! $locked,
            'status' => $day['status'] ?? null,
            'lost_days' => $day['lost'] ?? 0.0,
            'reason' => $day ? self::reason($day, $row->policy_note ?? null) : null,
            'locked' => $locked,
            'options' => [],
        ];
        if ($locked) {
            $out['message'] = 'This month is locked for payroll. Ask HR.';

            return $out;
        }

        $lateMinutes = (int) ($row->late_minutes ?? 0);
        $earlyMinutes = (int) ($row->early_departure_minutes ?? 0);
        if ($day && $features->enabled($tenantId, 'leave_management')) {
            $out['options'][] = [
                'type' => 'apply_leave',
                'label' => $day['lost'] >= 1 ? 'Apply a full-day leave' : 'Apply a half-day leave',
                'prefill' => [
                    'start_date' => $date, 'end_date' => $date,
                    'leave_count' => $day['lost'] >= 1 ? 1 : 0.5,
                    // Came late → cover the first half; left early → the second.
                    'session' => $day['lost'] >= 1 ? 'full_day' : ($earlyMinutes > $lateMinutes ? 'second_half' : 'first_half'),
                ],
                'leave_types' => $this->leaveTypesWithBalance($tenantId, $userId, (float) $day['lost']),
            ];
            $compOff = app(CompOffService::class)->balance($tenantId, $userId);
            if ($compOff >= min(1.0, (float) $day['lost'])) {
                $out['options'][] = ['type' => 'comp_off', 'label' => 'Use comp-off', 'balance' => $compOff,
                    'prefill' => ['start_date' => $date, 'end_date' => $date, 'leave_type_code' => CompOffService::CODE]];
            }
        }
        if ($day && $features->enabled($tenantId, 'regularization')) {
            $out['options'][] = ['type' => 'regularization', 'label' => 'Correct my punch times', 'prefill' => ['date' => $date]];
        }

        $waiver = $this->requests->check($tenantId, $userId, AttendanceDayRequest::LATE_WAIVER, $date);
        if ($waiver['eligible']) {
            $out['options'][] = ['type' => 'late_waiver', 'label' => 'Ask to excuse this late / early day', 'prefill' => ['date' => $date]];
        }
        $side = $earlyMinutes > $lateMinutes ? 'early' : 'late';
        $minutes = (int) (ceil(max($lateMinutes, $earlyMinutes, 15) / 15) * 15);
        $short = $this->requests->check($tenantId, $userId, AttendanceDayRequest::SHORT_LEAVE, $date, $side, $minutes);
        if ($short['eligible'] && ($lateMinutes > 0 || $earlyMinutes > 0)) {
            $out['options'][] = ['type' => 'short_leave', 'label' => 'Ask for short leave', 'prefill' => ['date' => $date, 'side' => $side, 'minutes' => $minutes]];
        }
        $out['fixable'] = $out['fixable'] && $out['options'] !== [];

        return $out;
    }

    /**
     * Adds `fixable` (bool) and `fix_reason` (string|null) to each history row.
     *
     * @param  array<int, object>  $rows  rows with `date` (Y-m-d)
     * @return array<int, object>
     */
    public function annotate(array $rows, int $userId, int $tenantId): array
    {
        $today = Carbon::today()->toDateString();
        $months = [];
        foreach ($rows as $row) {
            $date = substr((string) ($row->date ?? ''), 0, 10);
            $row->fixable = false;
            $row->fix_reason = null;
            if (! $tenantId || $date === '' || $date > $today) {
                continue;
            }
            $ym = substr($date, 0, 7);
            $months[$ym] ??= $this->locks->isLocked($tenantId, $ym) ? [] : $this->penalties->lostDays($tenantId, $userId, $ym);
            if (isset($months[$ym][$date])) {
                $row->fixable = true;
                $row->fix_reason = self::reason($months[$ym][$date], null);
            }
        }

        return $rows;
    }

    /**
     * Why the day lost pay, in words.
     *
     * @param  array{status: string, lost: float, worked_hours: float, absent_without_work: bool}  $day
     */
    public static function reason(array $day, ?string $policyNote): string
    {
        $note = (string) $policyNote;
        if (preg_match('/late #(\d+) exceeds monthly allowance of (\d+)/', $note, $m)) {
            return "Late #{$m[1]}, over the monthly limit of {$m[2]}";
        }
        if (preg_match('/early-leaving #(\d+) exceeds monthly allowance of (\d+)/', $note, $m)) {
            return "Left early #{$m[1]}, over the monthly limit of {$m[2]}";
        }
        $hours = rtrim(rtrim(number_format($day['worked_hours'], 2), '0'), '.');

        return match (true) {
            $day['absent_without_work'] => 'Absent: no attendance',
            $day['status'] === 'absent' => "Marked absent: worked {$hours} h",
            default => "Half day: worked {$hours} h",
        };
    }

    /** @return list<array{id: int, name: string, balance: float}> paid leave types with at least $needed (or half a day) */
    private function leaveTypesWithBalance(int $tenantId, int $userId, float $needed): array
    {
        $balances = LeaveBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->pluck('balance', 'leave_type_id');

        return LeaveType::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('status', 1)
            ->where(fn ($q) => $q->where('is_unpaid', false)->orWhereNull('is_unpaid'))
            ->orderBy('name')->get(['id', 'name'])
            ->filter(fn ($t) => (float) ($balances[$t->id] ?? 0) >= min($needed, 0.5))
            ->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name, 'balance' => (float) $balances[$t->id]])
            ->values()->all();
    }
}
