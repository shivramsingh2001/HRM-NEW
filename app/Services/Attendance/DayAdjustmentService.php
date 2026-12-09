<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDayAdjustment;
use App\Models\LeaveBalance;
use App\Models\LeaveTransaction;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Half-day plan, Phase 2 — the only writer of attendance_day_adjustments.
 *
 * A day that lost pay (late / early / short-hours half day, absent, LWP) can
 * be paid back:
 *   waiver      — excused, paid in full;
 *   leave_debit — the unpaid part is taken from a leave balance (a 'sub' row
 *                 in leave_transactions, leave_id NULL) instead of salary.
 * Refused for a locked payroll month. One adjustment per employee-day; undo
 * removes it (and gives the leave back), the audit log keeps both steps.
 * Payroll: PayrollDaysService / LegacyPayrollCalculator pay the fraction back
 * (never more than the day actually lost) and LateEarlyDeductionCalculator
 * skips the day.
 */
class DayAdjustmentService
{
    public function __construct(
        private PeriodLockService $locks,
        private AuditLogger $audit,
    ) {}

    /**
     * @throws \DomainException when the month is locked, the day is already adjusted, or the leave balance is short
     */
    public function add(
        int $tenantId,
        int $userId,
        string $date,
        string $type,
        float $fraction,
        ?int $leaveTypeId = null,
        ?string $reason = null,
        string $source = 'hr',
        ?int $actorId = null,
        ?int $requestId = null,
    ): AttendanceDayAdjustment {
        $day = Carbon::parse($date)->toDateString();
        if (! in_array($type, [AttendanceDayAdjustment::WAIVER, AttendanceDayAdjustment::LEAVE_DEBIT, AttendanceDayAdjustment::KEEP], true)) {
            throw new \DomainException('Unknown adjustment type.');
        }
        if (! in_array($fraction, [0.5, 1.0], true)) {
            throw new \DomainException('An adjustment is half a day (0.5) or a full day (1).');
        }
        if ($day > Carbon::today()->toDateString()) {
            throw new \DomainException('A future day cannot be adjusted.');
        }
        if (! User::withoutGlobalScopes()->where('id', $userId)->where('tenant_id', $tenantId)->exists()) {
            throw new \DomainException('Employee not found in this company.');
        }
        $this->assertOpen($tenantId, $day);

        return DB::transaction(function () use ($tenantId, $userId, $day, $type, $fraction, $leaveTypeId, $reason, $source, $actorId, $requestId) {
            $exists = AttendanceDayAdjustment::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)->where('user_id', $userId)->whereDate('date', $day)
                ->lockForUpdate()->exists();
            if ($exists) {
                throw new \DomainException("{$day} is already adjusted for this employee — undo it first.");
            }

            $transactionId = null;
            if ($type === AttendanceDayAdjustment::LEAVE_DEBIT) {
                $transactionId = $this->debitLeave($tenantId, $userId, (int) $leaveTypeId, $fraction, $day, $reason);
            }

            $adjustment = AttendanceDayAdjustment::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'date' => $day,
                'type' => $type,
                'fraction' => $fraction,
                'leave_type_id' => $type === AttendanceDayAdjustment::LEAVE_DEBIT ? $leaveTypeId : null,
                'leave_transaction_id' => $transactionId,
                'reason' => $reason,
                'source' => $source,
                'request_id' => $requestId,
                'created_by' => $actorId,
            ]);

            $this->audit->record($actorId ? 'tenant_user' : 'system', $actorId, $tenantId, 'attendance.day_adjusted',
                'AttendanceDayAdjustment', (int) $adjustment->id, [], $adjustment->only(['user_id', 'date', 'type', 'fraction', 'leave_type_id', 'reason', 'source']));

            return $adjustment;
        });
    }

    /**
     * Remove an adjustment; a leave_debit gives its leave back.
     *
     * @throws \DomainException when its month is locked
     */
    public function undo(AttendanceDayAdjustment $adjustment, ?int $actorId = null, ?string $reason = null): void
    {
        $this->assertOpen((int) $adjustment->tenant_id, (string) $adjustment->date);

        DB::transaction(function () use ($adjustment, $actorId, $reason) {
            if ($adjustment->type === AttendanceDayAdjustment::LEAVE_DEBIT && $adjustment->leave_type_id) {
                $this->creditLeave((int) $adjustment->tenant_id, (int) $adjustment->user_id, (int) $adjustment->leave_type_id,
                    (float) $adjustment->fraction, substr((string) $adjustment->date, 0, 10), $reason);
            }

            $old = $adjustment->only(['user_id', 'date', 'type', 'fraction', 'leave_type_id', 'reason', 'source']);
            $adjustment->delete();

            $this->audit->record($actorId ? 'tenant_user' : 'system', $actorId, (int) $adjustment->tenant_id, 'attendance.day_adjustment_undone',
                'AttendanceDayAdjustment', (int) $adjustment->id, $old, ['reason' => $reason]);
        });
    }

    /**
     * The month's adjustments that pay a day back, read by payroll — HR's
     * "keep" decisions are left out (the day stays a cut / is still fined).
     *
     * @return array<string, array{type: string, fraction: float}> Y-m-d => adjustment
     */
    public function forMonth(int $userId, int $tenantId, string $yearMonth): array
    {
        return $this->decidedMonth($userId, $tenantId, $yearMonth, false);
    }

    /**
     * Every day already decided — paid back or kept on purpose. Settlement and
     * Penalty Review skip these.
     *
     * @return array<string, array{type: string, fraction: float}> Y-m-d => adjustment
     */
    public function decidedMonth(int $userId, int $tenantId, string $yearMonth, bool $withKept = true): array
    {
        $start = Carbon::createFromFormat('Y-m', $yearMonth)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $yearMonth)->endOfMonth()->toDateString();

        return AttendanceDayAdjustment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->whereBetween('date', [$start, $end])
            ->when(! $withKept, fn ($q) => $q->where('type', '!=', AttendanceDayAdjustment::KEEP))
            ->get(['date', 'type', 'fraction'])
            ->mapWithKeys(fn ($a) => [substr((string) $a->date, 0, 10) => ['type' => (string) $a->type, 'fraction' => (float) $a->fraction]])
            ->all();
    }

    /**
     * The month's adjustments in words for the payslip remarks:
     * "0.5 CL for 13 Nov", "waived 16 Nov".
     *
     * @return list<string>
     */
    public function describeMonth(int $userId, int $tenantId, string $yearMonth): array
    {
        $start = Carbon::createFromFormat('Y-m', $yearMonth)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $yearMonth)->endOfMonth()->toDateString();

        return AttendanceDayAdjustment::withoutGlobalScopes()->with('leaveType:id,name')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->whereBetween('date', [$start, $end])
            ->where('type', '!=', AttendanceDayAdjustment::KEEP)
            ->orderBy('date')->get()
            ->map(function (AttendanceDayAdjustment $a) {
                $day = Carbon::parse($a->date)->format('d M');
                $amount = rtrim(rtrim(number_format((float) $a->fraction, 2), '0'), '.');

                return $a->type === AttendanceDayAdjustment::LEAVE_DEBIT
                    ? "{$amount} " . ($a->leaveType->name ?? 'leave') . " for {$day}"
                    : "{$day} waived";
            })->values()->all();
    }

    /**
     * How much of a day the employee is NOT paid for, from the attendance
     * summary's day entry: a half day 0.5, absent / LWP 1, a half-day leave
     * 0.5 for each half that is neither worked nor paid leave. Anything else 0.
     */
    public static function unpaidPart(array $day): float
    {
        return match ($day['status'] ?? null) {
            'half_day' => 0.5,
            'absent', 'unpaid_leave' => 1.0,
            'first_half_leave', 'second_half_leave' => (($day['half_worked'] ?? true) ? 0.0 : 0.5) + (($day['leave_paid'] ?? true) ? 0.0 : 0.5),
            default => 0.0,
        };
    }

    private function assertOpen(int $tenantId, string $date): void
    {
        $ym = substr($date, 0, 7);
        if ($this->locks->isLocked($tenantId, $ym)) {
            throw new \DomainException("{$ym} is locked for payroll — reopen it before changing its days.");
        }
    }

    private function debitLeave(int $tenantId, int $userId, int $leaveTypeId, float $days, string $date, ?string $reason): int
    {
        $type = LeaveType::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($leaveTypeId);
        if (! $type) {
            throw new \DomainException('Choose a leave type of this company.');
        }
        if ($type->is_unpaid) {
            throw new \DomainException('An unpaid leave type (LWP) cannot pay a day back.');
        }

        $balance = LeaveBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->where('leave_type_id', $leaveTypeId)
            ->lockForUpdate()->first();
        $before = $balance ? (float) $balance->balance : 0.0;
        if ($before < $days) {
            throw new \DomainException("Not enough {$type->name} balance: {$before} day(s) available, {$days} needed.");
        }
        $balance->update(['balance' => $before - $days]);

        return (int) LeaveTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'leave_id' => null,
            'user_id' => $userId,
            'leave_type' => $leaveTypeId,
            'transaction_type' => 'sub',
            'total_leaves' => $days,
            'leaves_count' => $days,
            'leave_detail' => 'paid',
            'before_leaves' => $before,
            'after_leaves' => $before - $days,
            'transaction_date' => now(),
            'status' => 1,
            'remarks' => "{$days} day {$type->name} used for {$date} (attendance adjustment)".($reason ? ": {$reason}" : ''),
        ])->id;
    }

    private function creditLeave(int $tenantId, int $userId, int $leaveTypeId, float $days, string $date, ?string $reason): void
    {
        $balance = LeaveBalance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->where('leave_type_id', $leaveTypeId)
            ->lockForUpdate()->first();
        $before = $balance ? (float) $balance->balance : 0.0;
        if ($balance) {
            $balance->update(['balance' => $before + $days]);
        } else {
            LeaveBalance::withoutGlobalScopes()->create(['tenant_id' => $tenantId, 'user_id' => $userId, 'leave_type_id' => $leaveTypeId, 'balance' => $days]);
        }

        LeaveTransaction::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'leave_id' => null,
            'user_id' => $userId,
            'leave_type' => $leaveTypeId,
            'transaction_type' => 'add',
            'total_leaves' => $days,
            'leaves_count' => $days,
            'leave_detail' => 'paid',
            'before_leaves' => $before,
            'after_leaves' => $before + $days,
            'transaction_date' => now(),
            'status' => 1,
            'remarks' => "{$days} day given back for {$date} (attendance adjustment undone)".($reason ? ": {$reason}" : ''),
        ]);
    }
}
