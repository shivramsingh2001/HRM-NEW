<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDayAdjustment;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Services\AttendanceSummaryService;
use Carbon\Carbon;

/**
 * Half-day plan, Phase 3 — Company Policies → "Penalty from leave".
 *
 * For each employee-month: every day that lost pay to a penalty — a half day
 * (late / early rule or short hours) or a worked day the rules made absent —
 * is paid from the employee's leave balance first, in the policy's order
 * (e.g. CL, then PL), through DayAdjustmentService (leave_debit, source
 * 'auto'). With no balance left the day stays a salary cut (LWP). A full
 * absent day with only half a day of balance takes that half.
 *
 * Idempotent: an already adjusted day (by HR or an earlier run) is skipped, so
 * running it again — before every payroll run, or by
 * attendance:settle-penalties — changes nothing. Days the rules already pay
 * back ("Deduct from payroll" off) are never charged. Locked months are left
 * alone. Plain absences without work are only covered when the policy's
 * "Also cover absent days" switch (auto_adjust_absent_from_leave) is on.
 */
class PenaltySettlementService
{
    public function __construct(
        private PolicyResolver $policies,
        private DayAdjustmentService $adjustments,
        private PeriodLockService $locks,
    ) {}

    /**
     * @param  list<int>|null  $userIds  null = every active employee of the company
     * @return array{employees: int, from_leave: float, left_unpaid: float, lines: array<int, list<string>>}
     */
    public function settle(int $tenantId, string $yearMonth, ?array $userIds = null, bool $dryRun = false, ?int $actorId = null): array
    {
        $result = ['employees' => 0, 'from_leave' => 0.0, 'left_unpaid' => 0.0, 'lines' => []];
        if ($this->locks->isLocked($tenantId, $yearMonth)) {
            return $result;
        }

        $users = \App\Models\User::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('status', 1)
            ->when($userIds !== null, fn ($q) => $q->whereIn('id', $userIds))
            ->pluck('id');

        foreach ($users as $userId) {
            $lines = $this->settleEmployee($tenantId, (int) $userId, $yearMonth, $dryRun, $actorId, $result);
            if ($lines) {
                $result['employees']++;
                $result['lines'][(int) $userId] = $lines;
            }
        }

        return $result;
    }

    /**
     * Leave types the policy card offers: the company's paid (non-LWP) types.
     *
     * @return \Illuminate\Support\Collection<int, string> id => name
     */
    public static function leaveTypeOptions(int $tenantId)
    {
        return LeaveType::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->where(fn ($q) => $q->where('is_unpaid', false)->orWhereNull('is_unpaid'))
            ->orderBy('name')->pluck('name', 'id');
    }

    /**
     * Days of the month that lost pay and are not decided yet — the list
     * Penalty Review, the mobile "fix this day" flag and the reminders use.
     * A half day (late / early rule or short hours) loses 0.5, a worked day
     * the rules made absent 1, a plain absence (no work) 1 with
     * `absent_without_work` set. Days the rules already pay back ("Deduct from
     * payroll" off) and days with an adjustment (incl. HR "keep") are left out.
     *
     * @return array<string, array{status: string, lost: float, worked_hours: float, absent_without_work: bool}> Y-m-d => day
     */
    public function lostDays(int $tenantId, int $userId, string $yearMonth): array
    {
        // The day-by-day breakdown, recomputed when stale.
        app(AttendanceSummaryService::class)->getMonthly($userId, $yearMonth, $tenantId);
        $meta = \Illuminate\Support\Facades\DB::table('attendance_summaries')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->where('year_month', $yearMonth)->value('metadata');
        $breakdown = json_decode((string) $meta, true)['daily_breakdown'] ?? [];
        if (! $breakdown) {
            return [];
        }

        $alreadyPaid = app(LatePolicyService::class)->unpaidDowngrades($userId, $tenantId, $yearMonth);
        $decided = $this->adjustments->decidedMonth($userId, $tenantId, $yearMonth);
        $today = Carbon::today()->toDateString();
        $out = [];
        foreach ($breakdown as $date => $day) {
            $status = (string) ($day['status'] ?? '');
            $hours = (float) ($day['worked_hours'] ?? 0);
            $lost = match ($status) {
                'half_day' => 0.5,
                'absent' => 1.0,
                default => 0.0,
            };
            $lost -= min($lost, (float) ($alreadyPaid[$date] ?? 0));
            if ($lost <= 0 || isset($decided[$date]) || $date > $today) {
                continue;
            }
            $out[$date] = ['status' => $status, 'lost' => $lost, 'worked_hours' => $hours, 'absent_without_work' => $status === 'absent' && $hours <= 0];
        }

        return $out;
    }

    /** @return list<string> one line per day handled ("0.5 CL for 13 Nov", "13 Nov: no leave left") */
    private function settleEmployee(int $tenantId, int $userId, string $yearMonth, bool $dryRun, ?int $actorId, array &$result): array
    {
        $balances = null; // leave type id => balance, loaded on first need
        $names = null;
        $lines = [];

        foreach ($this->lostDays($tenantId, $userId, $yearMonth) as $date => $day) {
            $status = $day['status'];
            $lost = $day['lost'];

            $policy = $this->policies->forUserDate($tenantId, $userId, $date);
            $order = $policy->penaltyLeaveTypeIds();
            // A plain absence (no work at all) is only covered when the policy says so (plan Phase 7).
            if (! $policy->penaltyFromLeave || ! $order || ($day['absent_without_work'] && ! $policy->autoAdjustAbsentFromLeave)) {
                continue;
            }

            $balances ??= LeaveBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $userId)
                ->pluck('balance', 'leave_type_id')->map(fn ($b) => (float) $b)->all();
            $names ??= self::leaveTypeOptions($tenantId)->all();

            [$typeId, $take] = $this->pick($order, $balances, $names, $lost);
            $label = Carbon::parse($date)->format('d M');
            if (! $typeId) {
                $result['left_unpaid'] += $lost;
                $lines[] = "{$label}: no leave left, {$lost} day unpaid";

                continue;
            }

            if (! $dryRun) {
                try {
                    $this->adjustments->add($tenantId, $userId, $date, AttendanceDayAdjustment::LEAVE_DEBIT, $take, $typeId,
                        ($status === 'half_day' ? 'Half day' : ($day['absent_without_work'] ? 'Absent' : 'Marked absent')).' paid from leave (Penalty from leave policy)', 'auto', $actorId);
                } catch (\DomainException $e) {
                    $result['left_unpaid'] += $lost;
                    $lines[] = "{$label}: {$e->getMessage()}";

                    continue;
                }
            }
            $balances[$typeId] -= $take;
            $result['from_leave'] += $take;
            $result['left_unpaid'] += $lost - $take;
            $lines[] = "{$take} {$names[$typeId]} for {$label}".($take < $lost ? ' ('.($lost - $take).' day unpaid)' : '');
        }

        return $lines;
    }

    /**
     * The first leave type in the policy order with enough balance for the
     * whole lost part — else, for a full day, one with at least half a day.
     *
     * @param  list<int>  $order
     * @param  array<int, float>  $balances
     * @param  array<int, string>  $names  paid leave types of the company
     * @return array{0: ?int, 1: float}
     */
    private function pick(array $order, array $balances, array $names, float $lost): array
    {
        foreach ([$lost, 0.5] as $want) {
            if ($want > $lost) {
                continue;
            }
            foreach ($order as $typeId) {
                if (isset($names[$typeId]) && ($balances[$typeId] ?? 0.0) >= $want) {
                    return [$typeId, $want];
                }
            }
        }

        return [null, 0.0];
    }
}
