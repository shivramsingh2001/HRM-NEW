<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDayAdjustment;
use App\Models\AttendanceDayRequest;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use App\Services\AttendanceSummaryService;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Support\SelfApproval;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Half-day plan, Phase 6 — the employee's own requests for a penalised day
 * (Company Policies → "Late waiver & short leave"; both off by default).
 *
 *  Late waiver — for a past day that was late / early (or lost pay to it):
 *    "please excuse it". Approval adds a `waiver` day adjustment (source
 *    'request'), so the day is paid in full and not fined. Capped per month
 *    (pending + approved count).
 *  Short leave (permission) — "I'll come N minutes late / leave N minutes
 *    early" for a day up to 30 days ahead or 7 days back. Approved minutes are
 *    taken off that day's late / early minutes and count as worked time
 *    (LatePolicyService::withShortLeave), so the day is not late / early or
 *    short. Up to `short_leave_minutes` a time, `short_leave_monthly_count` a
 *    month.
 *
 * Decided by a manager / HR / admin through the company's "day_request"
 * approval workflow when one is set (DayRequestApprovalHandler), else by the
 * single approver; never by the employee themself. Locked payroll months are
 * refused. Every step is audited and the employee is notified of the result.
 */
class DayRequestService
{
    /** How far back / ahead a short leave can be asked for. */
    public const SHORT_LEAVE_DAYS_BACK = 7;

    public const SHORT_LEAVE_DAYS_AHEAD = 30;

    public function __construct(
        private PolicyResolver $policies,
        private PeriodLockService $locks,
        private DayAdjustmentService $adjustments,
    ) {}

    /**
     * Why $kind cannot be requested for $date (null = it can), plus the
     * fraction a waiver would pay back.
     *
     * @return array{eligible: bool, reason: ?string, fraction: float}
     */
    public function check(int $tenantId, int $userId, string $kind, string $date, ?string $side = null, ?int $minutes = null, ?int $ignoreId = null): array
    {
        $policy = $this->policies->forUserDate($tenantId, $userId, $date);
        $today = Carbon::today()->toDateString();
        $fraction = 0.0;

        if ($kind === AttendanceDayRequest::LATE_WAIVER) {
            $fraction = $this->waiverFraction($tenantId, $userId, $date);
            $reason = match (true) {
                ! $policy->lateWaiverEnabled => 'Late waiver requests are not on for you',
                $date > $today => 'Only a day already worked can be waived',
                $this->locks->isLocked($tenantId, substr($date, 0, 7)) => 'This month is locked for payroll',
                $this->decided($tenantId, $userId, $date) => 'This day is already settled',
                $this->openRequest($tenantId, $userId, $kind, $date, $ignoreId) => 'A waiver for this day is already requested',
                $fraction <= 0 => 'This day was not late, early or cut — nothing to waive',
                $this->usedThisMonth($tenantId, $userId, $kind, $date, $ignoreId) >= $policy->lateWaiverMonthlyCap => "At most {$policy->lateWaiverMonthlyCap} late waiver(s) a month",
                default => null,
            };
        } elseif ($kind === AttendanceDayRequest::SHORT_LEAVE) {
            $reason = match (true) {
                ! $policy->shortLeaveEnabled => 'Short leave is not on for you',
                ! in_array($side, ['late', 'early'], true) => 'Choose arrive late or leave early',
                (int) $minutes < 15 || (int) $minutes > $policy->shortLeaveMinutes => "Short leave is 15 to {$policy->shortLeaveMinutes} minutes",
                $date < Carbon::today()->subDays(self::SHORT_LEAVE_DAYS_BACK)->toDateString() => 'Short leave can be asked up to '.self::SHORT_LEAVE_DAYS_BACK.' days back',
                $date > Carbon::today()->addDays(self::SHORT_LEAVE_DAYS_AHEAD)->toDateString() => 'Short leave can be asked up to '.self::SHORT_LEAVE_DAYS_AHEAD.' days ahead',
                $this->locks->isLocked($tenantId, substr($date, 0, 7)) => 'This month is locked for payroll',
                $this->openRequest($tenantId, $userId, $kind, $date, $ignoreId) => 'A short leave for this day is already requested',
                $this->usedThisMonth($tenantId, $userId, $kind, $date, $ignoreId) >= $policy->shortLeaveMonthlyCount => "At most {$policy->shortLeaveMonthlyCount} short leave(s) a month",
                default => null,
            };
        } else {
            $reason = 'Unknown request type';
        }

        return ['eligible' => $reason === null, 'reason' => $reason, 'fraction' => $fraction];
    }

    /** The employee asks; HR raising it for them passes $createdBy. */
    public function request(User $user, string $kind, string $date, ?string $side, ?int $minutes, ?string $reason, ?int $createdBy = null): AttendanceDayRequest
    {
        $tenantId = (int) $user->tenant_id;
        $date = Carbon::parse($date)->toDateString();
        $check = $this->check($tenantId, (int) $user->id, $kind, $date, $side, $minutes);
        if (! $check['eligible']) {
            throw new RuntimeException((string) $check['reason']);
        }

        $request = AttendanceDayRequest::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId, 'user_id' => $user->id, 'date' => $date, 'kind' => $kind,
            'side' => $kind === AttendanceDayRequest::SHORT_LEAVE ? $side : null,
            'minutes' => $kind === AttendanceDayRequest::SHORT_LEAVE ? (int) $minutes : null,
            'reason' => $reason, 'status' => 'pending', 'created_by' => $createdBy,
        ]);
        app(AuditLogger::class)->record('tenant_user', $createdBy ?? (int) $user->id, $tenantId, "day_request.{$kind}_requested",
            'attendance_day_requests', (int) $request->id, [], $request->only(['user_id', 'date', 'kind', 'side', 'minutes', 'reason']),
            ['subject_user_id' => (int) $user->id]);
        $this->notifyApprovers($user, $request);

        return $request;
    }

    /** Approve / reject; the caller has checked the actor may decide for this employee. */
    public function decide(AttendanceDayRequest $request, User $actor, string $action, ?string $remarks = null): AttendanceDayRequest
    {
        if ($request->status !== 'pending') {
            throw new RuntimeException("This request is already {$request->status}.");
        }
        if (SelfApproval::blocks($actor, (int) $request->user_id)) {
            throw new RuntimeException(SelfApproval::MESSAGE);
        }
        if ($action === 'approved') {
            $check = $this->check((int) $request->tenant_id, (int) $request->user_id, $request->kind, $request->date->toDateString(),
                $request->side, $request->minutes, (int) $request->id);
            if (! $check['eligible']) {
                throw new RuntimeException((string) $check['reason']);
            }
        }

        $flow = app(ApprovalService::class)->decide('day_request', $request, $actor, $action, $remarks);
        if ($flow === null) {
            $action === 'approved' ? $this->applyApproved($request, (int) $actor->id, $remarks) : $this->applyRejected($request, (int) $actor->id, $remarks);
        }

        return $request->fresh();
    }

    /** Final approval (also from DayRequestApprovalHandler). */
    public function applyApproved(AttendanceDayRequest $request, ?int $actorId, ?string $remarks = null): void
    {
        $tenantId = (int) $request->tenant_id;
        $userId = (int) $request->user_id;
        $date = $request->date->toDateString();

        DB::transaction(function () use ($request, $actorId, $remarks, $tenantId, $userId, $date) {
            $adjustmentId = null;
            if ($request->kind === AttendanceDayRequest::LATE_WAIVER) {
                $fraction = max(0.5, $this->waiverFraction($tenantId, $userId, $date));
                try {
                    $adjustmentId = (int) $this->adjustments->add($tenantId, $userId, $date, AttendanceDayAdjustment::WAIVER, $fraction, null,
                        'Late waiver request'.($request->reason ? ": {$request->reason}" : ''), 'request', $actorId, (int) $request->id)->id;
                } catch (\DomainException $e) {
                    throw new RuntimeException($e->getMessage(), 0, $e);
                }
            }
            $request->update(['status' => 'approved', 'decided_by' => $actorId, 'decided_at' => now(), 'decision_remarks' => $remarks, 'adjustment_id' => $adjustmentId]);
        });

        if ($request->kind === AttendanceDayRequest::SHORT_LEAVE) {
            $this->regrade($tenantId, $userId, $date);
        }
        app(AuditLogger::class)->record('tenant_user', $actorId, $tenantId, "day_request.{$request->kind}_approved", 'attendance_day_requests',
            (int) $request->id, [], ['remarks' => $remarks], ['subject_user_id' => $userId]);
        $this->notifyEmployee($request, 'approved', $remarks);
    }

    public function applyRejected(AttendanceDayRequest $request, ?int $actorId, ?string $remarks = null): void
    {
        $request->update(['status' => 'rejected', 'decided_by' => $actorId, 'decided_at' => now(), 'decision_remarks' => $remarks]);
        app(AuditLogger::class)->record('tenant_user', $actorId, (int) $request->tenant_id, "day_request.{$request->kind}_rejected", 'attendance_day_requests',
            (int) $request->id, [], ['remarks' => $remarks], ['subject_user_id' => (int) $request->user_id]);
        $this->notifyEmployee($request, 'rejected', $remarks);
    }

    /** The employee withdraws their own pending request. */
    public function cancel(AttendanceDayRequest $request, User $actor): void
    {
        if ($request->status !== 'pending' || (int) $request->user_id !== (int) $actor->id) {
            throw new RuntimeException('Only your own pending request can be cancelled.');
        }
        $request->update(['status' => 'cancelled']);
        app(AuditLogger::class)->record('tenant_user', (int) $actor->id, (int) $request->tenant_id, 'day_request.cancelled', 'attendance_day_requests',
            (int) $request->id, ['status' => 'pending'], ['status' => 'cancelled'], ['subject_user_id' => (int) $request->user_id]);
    }

    /**
     * The employee's rules for this month (for the request form).
     *
     * @return array<string, mixed>
     */
    public function rules(int $tenantId, int $userId, string $date): array
    {
        $policy = $this->policies->forUserDate($tenantId, $userId, $date);

        return [
            'late_waiver' => [
                'enabled' => $policy->lateWaiverEnabled,
                'monthly_cap' => $policy->lateWaiverMonthlyCap,
                'used_this_month' => $this->usedThisMonth($tenantId, $userId, AttendanceDayRequest::LATE_WAIVER, $date),
            ],
            'short_leave' => [
                'enabled' => $policy->shortLeaveEnabled,
                'max_minutes' => $policy->shortLeaveMinutes,
                'monthly_count' => $policy->shortLeaveMonthlyCount,
                'used_this_month' => $this->usedThisMonth($tenantId, $userId, AttendanceDayRequest::SHORT_LEAVE, $date),
                'days_back' => self::SHORT_LEAVE_DAYS_BACK,
                'days_ahead' => self::SHORT_LEAVE_DAYS_AHEAD,
            ],
        ];
    }

    /**
     * What a waiver would pay back: the day's lost part (0.5 / 1), else 0.5
     * when the day was only late / early (so the late fine is skipped), else 0.
     */
    public function waiverFraction(int $tenantId, int $userId, string $date): float
    {
        $lost = app(PenaltySettlementService::class)->lostDays($tenantId, $userId, substr($date, 0, 7))[$date] ?? null;
        if ($lost && ! $lost['absent_without_work']) {
            return (float) $lost['lost'];
        }
        $row = DB::table('attendances')->where('tenant_id', $tenantId)->where('user_id', $userId)->where('date', $date)
            ->first(['late_minutes', 'early_departure_minutes', 'effective_status', 'attendance_status']);
        if (! $row) {
            return 0.0;
        }
        $flagged = (int) ($row->late_minutes ?? 0) > 0 || (int) ($row->early_departure_minutes ?? 0) > 0
            || in_array($row->effective_status ?? $row->attendance_status, ['late', 'early_leave'], true);

        return $flagged ? 0.5 : 0.0;
    }

    /** Re-grade the month after an approved short leave (late / early allowance, day status, summary). */
    private function regrade(int $tenantId, int $userId, string $date): void
    {
        $ym = substr($date, 0, 7);
        app(LatePolicyService::class)->recalculateMonth($userId, $tenantId, $ym);
        app(AttendanceSummaryService::class)->updateMonthlySummary($userId, $ym, $tenantId);
    }

    private function decided(int $tenantId, int $userId, string $date): bool
    {
        return isset($this->adjustments->decidedMonth($userId, $tenantId, substr($date, 0, 7))[$date]);
    }

    private function openRequest(int $tenantId, int $userId, string $kind, string $date, ?int $ignoreId): bool
    {
        return AttendanceDayRequest::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('kind', $kind)->whereDate('date', $date)->whereIn('status', ['pending', 'approved'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
    }

    private function usedThisMonth(int $tenantId, int $userId, string $kind, string $date, ?int $ignoreId = null): int
    {
        $month = Carbon::parse($date);

        return AttendanceDayRequest::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('kind', $kind)->whereIn('status', ['pending', 'approved'])
            ->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->count();
    }

    private function notifyApprovers(User $user, AttendanceDayRequest $request): void
    {
        $label = AttendanceDayRequest::KINDS[$request->kind];
        foreach ($user->reportingHeads ?? [] as $head) {
            app(NotificationService::class)->sendToUser($head, "{$label} request",
                "{$user->name} asked for a ".strtolower($label).' on '.$request->date->format('d M Y').'.',
                ['type' => 'day_request', 'request_id' => (string) $request->id]);
        }
    }

    private function notifyEmployee(AttendanceDayRequest $request, string $status, ?string $remarks): void
    {
        $user = User::withoutGlobalScopes()->find($request->user_id);
        if (! $user) {
            return;
        }
        $label = AttendanceDayRequest::KINDS[$request->kind];
        app(NotificationService::class)->sendToUser($user, "{$label} {$status}",
            'Your '.strtolower($label).' for '.$request->date->format('d M Y')." was {$status}".($remarks ? ": {$remarks}" : '.'),
            ['type' => 'day_request', 'request_id' => (string) $request->id, 'status' => $status]);
    }
}
