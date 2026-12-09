<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDayAdjustment;
use App\Models\LeaveBalance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Half-day plan, Phase 5 — Attendance → Penalty Review (HR / approvers).
 *
 * Lists, for a month, every day that lost pay and is not decided yet
 * (PenaltySettlementService::lostDays: late / early / short-hours half days,
 * worked days marked absent, plain absences) with the reason and the
 * employee's leave balance, plus the days already decided. HR can:
 *   waive  — `waiver` adjustment, paid in full;
 *   leave  — `leave_debit` from the chosen leave type;
 *   keep   — `keep`: stays a salary cut and settlement never takes leave for it;
 *   undo   — remove a decision (a leave_debit gives the leave back).
 * "Finalize month" runs the Penalty-from-leave settlement for the listed
 * employees. Locked months are refused by DayAdjustmentService; every action
 * is audited there. The controller limits employees to the viewer's scope.
 */
class PenaltyReviewService
{
    public function __construct(
        private PenaltySettlementService $penalties,
        private DayAdjustmentService $adjustments,
        private PeriodLockService $locks,
    ) {}

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $employees
     * @return array{pending: list<array<string, mixed>>, decided: list<array<string, mixed>>}
     */
    public function rows(int $tenantId, string $yearMonth, $employees): array
    {
        $pending = [];
        $balances = LeaveBalance::withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->whereIn('user_id', $employees->pluck('id'))->where('balance', '>', 0)
            ->get(['user_id', 'leave_type_id', 'balance'])->groupBy('user_id');
        $notes = DB::table('attendances')->where('tenant_id', $tenantId)->whereIn('user_id', $employees->pluck('id'))
            ->whereBetween('date', $this->range($yearMonth))->whereNotNull('policy_note')
            ->get(['user_id', 'date', 'policy_note'])->mapWithKeys(fn ($r) => [$r->user_id.'|'.substr((string) $r->date, 0, 10) => $r->policy_note]);

        foreach ($employees as $employee) {
            foreach ($this->penalties->lostDays($tenantId, (int) $employee->id, $yearMonth) as $date => $day) {
                $pending[] = [
                    'user_id' => (int) $employee->id,
                    'name' => $employee->name,
                    'employee_id' => $employee->employee_id,
                    'date' => $date,
                    'status' => $day['status'],
                    'lost' => $day['lost'],
                    'reason' => DayFixService::reason($day, $notes[$employee->id.'|'.$date] ?? null),
                    'balances' => ($balances[$employee->id] ?? collect())->mapWithKeys(fn ($b) => [(int) $b->leave_type_id => (float) $b->balance])->all(),
                ];
            }
        }

        $decided = AttendanceDayAdjustment::withoutGlobalScopes()->with(['user:id,name,employee_id', 'leaveType:id,name'])
            ->where('tenant_id', $tenantId)->whereIn('user_id', $employees->pluck('id'))
            ->whereBetween('date', $this->range($yearMonth))->orderBy('date')->get()
            ->map(fn (AttendanceDayAdjustment $a) => [
                'id' => (int) $a->id,
                'name' => $a->user?->name,
                'employee_id' => $a->user?->employee_id,
                'date' => substr((string) $a->date, 0, 10),
                'type' => $a->type,
                'fraction' => (float) $a->fraction,
                'leave_type' => $a->leaveType?->name,
                'source' => $a->source,
                'reason' => $a->reason,
            ])->all();

        return ['pending' => $pending, 'decided' => $decided];
    }

    /**
     * Decide one day. $action: waive | leave | keep.
     *
     * @throws \DomainException
     */
    public function act(int $tenantId, int $userId, string $date, string $action, ?int $leaveTypeId, ?string $reason, int $actorId): AttendanceDayAdjustment
    {
        $day = $this->penalties->lostDays($tenantId, $userId, substr($date, 0, 7))[$date] ?? null;
        if (! $day) {
            throw new \DomainException(Carbon::parse($date)->format('d M').' has no unpaid part left to decide.');
        }
        $type = match ($action) {
            'waive' => AttendanceDayAdjustment::WAIVER,
            'leave' => AttendanceDayAdjustment::LEAVE_DEBIT,
            'keep' => AttendanceDayAdjustment::KEEP,
            default => throw new \DomainException('Unknown action.'),
        };
        if ($type === AttendanceDayAdjustment::LEAVE_DEBIT && ! $leaveTypeId) {
            throw new \DomainException('Choose the leave type to take the day from.');
        }
        $label = ['waive' => 'Waived', 'leave' => 'Paid from leave', 'keep' => 'Deduction kept'][$action];

        return $this->adjustments->add($tenantId, $userId, $date, $type, (float) $day['lost'],
            $type === AttendanceDayAdjustment::LEAVE_DEBIT ? $leaveTypeId : null,
            trim($label.' on Penalty Review'.($reason ? ": {$reason}" : '')), 'hr', $actorId);
    }

    /**
     * The same action for many days; failures are reported, not thrown.
     *
     * @param  list<array{user_id: int, date: string}>  $days
     * @return array{done: int, failed: list<string>}
     */
    public function bulk(int $tenantId, array $days, string $action, ?int $leaveTypeId, ?string $reason, int $actorId): array
    {
        $out = ['done' => 0, 'failed' => []];
        foreach ($days as $d) {
            try {
                $this->act($tenantId, (int) $d['user_id'], $d['date'], $action, $leaveTypeId, $reason, $actorId);
                $out['done']++;
            } catch (\DomainException $e) {
                $out['failed'][] = Carbon::parse($d['date'])->format('d M').': '.$e->getMessage();
            }
        }

        return $out;
    }

    public function isLocked(int $tenantId, string $yearMonth): bool
    {
        return $this->locks->isLocked($tenantId, $yearMonth);
    }

    /** @return array{0: string, 1: string} */
    private function range(string $yearMonth): array
    {
        $m = Carbon::createFromFormat('Y-m', $yearMonth);

        return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString()];
    }
}
