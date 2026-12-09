<?php

namespace App\Services\Attendance;

use Carbon\CarbonInterface;

/**
 * An immutable, resolved attendance policy for one (tenant, date).
 *
 * Every classifier consults a snapshot instead of config()/constants, so the
 * rules can vary per tenant and per effective_from without the day-status logic
 * being duplicated. Built by App\Services\Attendance\PolicyResolver.
 */
final class AttendancePolicySnapshot
{
    public function __construct(
        public readonly ?int $tenantId,
        public readonly string $effectiveFrom,
        public readonly float $presentRatio = 0.90,
        public readonly float $halfDayRatio = 0.50,
        public readonly float $fallbackPresentHours = 8.0,
        public readonly float $fallbackHalfHours = 4.0,
        public readonly ?float $fullDayMinHours = null,
        public readonly float $overtimeAfterHours = 9.0,
        public readonly float $overtimeMultiplier = 1.0,
        public readonly int $graceMinutes = 0,
        public readonly int $roundingMinutes = 0,
        public readonly bool $lateHalfdayEnabled = false,
        public readonly int $monthlyLateAllowance = 30,
        public readonly ?float $minRestHours = null,
        public readonly ?float $maxDailyHours = null,
        public readonly bool $sandwichLeave = false,
        public readonly string $graceMode = 'fixed',
        public readonly int $fixedGraceMinutes = 0,
        public readonly string $lateAttendanceAction = 'none',
        public readonly bool $lateDeductionEnabled = false,
        public readonly float $lateDeductionMultiplier = 1.00,
        public readonly string $lateDeductionMode = 'custom_multiplier',
        public readonly ?float $lateDeductionAmount = null,
        public readonly int $monthlyEarlyAllowance = 30,
        public readonly string $earlyAttendanceAction = 'none',
        public readonly bool $earlyDeductionEnabled = false,
        public readonly float $earlyDeductionMultiplier = 1.00,
        public readonly string $earlyDeductionMode = 'custom_multiplier',
        public readonly ?float $earlyDeductionAmount = null,
        public readonly bool $dayClassificationEnabled = true,
        // Floating week-offs (plan C1): N days off a month on any day, filled from missed days.
        public readonly bool $floatingWeekoffsEnabled = false,
        public readonly int $floatingWeekoffsPerMonth = 4,
        public readonly int $floatingWeekoffsMaxPerWeek = 0,
        // Comp-off (plan B): working a week-off / holiday earns a day off later.
        public readonly bool $compOffEnabled = false,
        public readonly string $compOffMode = 'request',
        public readonly float $compOffFullDayHours = 8.0,
        public readonly float $compOffHalfDayHours = 4.0,
        public readonly int $compOffExpiryDays = 60,
        public readonly int $compOffMonthlyCap = 0,
        // Penalty from leave (half-day plan Phase 3): late / early / short-hours days paid from leave first.
        public readonly bool $penaltyFromLeave = false,
        public readonly ?string $penaltyLeaveOrder = null,
        // Half-day plan Phases 6-7: late waiver / short leave requests, absent days from leave, reminders.
        public readonly bool $lateWaiverEnabled = false,
        public readonly int $lateWaiverMonthlyCap = 2,
        public readonly bool $shortLeaveEnabled = false,
        public readonly int $shortLeaveMinutes = 120,
        public readonly int $shortLeaveMonthlyCount = 2,
        public readonly bool $autoAdjustAbsentFromLeave = false,
        public readonly bool $penaltyNotifications = false,
        public readonly int $fixReminderDays = 3,
    ) {
    }

    /**
     * The config-only default, identical to the pre-policy-engine behaviour.
     */
    public static function default(): self
    {
        return new self(
            tenantId: null,
            effectiveFrom: '2000-01-01',
            presentRatio: (float) config('attendance.ratio.present', 0.90),
            halfDayRatio: (float) config('attendance.ratio.half', 0.50),
            fallbackPresentHours: (float) config('attendance.fallback_hours.present', 8),
            fallbackHalfHours: (float) config('attendance.fallback_hours.half', 4),
            overtimeAfterHours: (float) config('attendance.overtime_after_hours', 9),
        );
    }

    /**
     * @param  array<string,mixed>|object  $row  a row from `attendance_policies`
     */
    public static function fromRow($row): self
    {
        $r = (array) $row;
        $get = fn (string $k, $default) => array_key_exists($k, $r) && $r[$k] !== null ? $r[$k] : $default;

        return new self(
            tenantId: $r['tenant_id'] ?? null,
            effectiveFrom: (string) $get('effective_from', '2000-01-01'),
            presentRatio: (float) $get('present_ratio', 0.90),
            halfDayRatio: (float) $get('half_day_ratio', 0.50),
            fallbackPresentHours: (float) $get('fallback_present_hours', 8),
            fallbackHalfHours: (float) $get('fallback_half_hours', 4),
            fullDayMinHours: ($r['full_day_min_hours'] ?? null) !== null ? (float) $r['full_day_min_hours'] : null,
            overtimeAfterHours: (float) $get('overtime_after_hours', 9),
            overtimeMultiplier: (float) $get('overtime_multiplier', 1.0),
            graceMinutes: (int) $get('grace_minutes', 0),
            roundingMinutes: (int) $get('rounding_minutes', 0),
            lateHalfdayEnabled: (bool) $get('late_halfday_enabled', false),
            monthlyLateAllowance: (int) $get('monthly_late_allowance', 30),
            minRestHours: ($r['min_rest_hours'] ?? null) !== null ? (float) $r['min_rest_hours'] : null,
            maxDailyHours: ($r['max_daily_hours'] ?? null) !== null ? (float) $r['max_daily_hours'] : null,
            sandwichLeave: (bool) $get('sandwich_leave', false),
            graceMode: (string) $get('grace_mode', 'fixed'),
            fixedGraceMinutes: (int) $get('fixed_grace_minutes', 0),
            lateAttendanceAction: (string) $get('late_attendance_action', 'none'),
            lateDeductionEnabled: (bool) $get('late_deduction_enabled', false),
            lateDeductionMultiplier: (float) $get('late_deduction_multiplier', 1.00),
            lateDeductionMode: (string) $get('late_deduction_mode', 'custom_multiplier'),
            lateDeductionAmount: ($r['late_deduction_amount'] ?? null) !== null ? (float) $r['late_deduction_amount'] : null,
            monthlyEarlyAllowance: (int) $get('monthly_early_allowance', 30),
            earlyAttendanceAction: (string) $get('early_attendance_action', 'none'),
            earlyDeductionEnabled: (bool) $get('early_deduction_enabled', false),
            earlyDeductionMultiplier: (float) $get('early_deduction_multiplier', 1.00),
            earlyDeductionMode: (string) $get('early_deduction_mode', 'custom_multiplier'),
            earlyDeductionAmount: ($r['early_deduction_amount'] ?? null) !== null ? (float) $r['early_deduction_amount'] : null,
            dayClassificationEnabled: (bool) $get('day_classification_enabled', true),
            floatingWeekoffsEnabled: (bool) $get('floating_weekoffs_enabled', false),
            floatingWeekoffsPerMonth: (int) $get('floating_weekoffs_per_month', 4),
            floatingWeekoffsMaxPerWeek: (int) $get('floating_weekoffs_max_per_week', 0),
            compOffEnabled: (bool) $get('comp_off_enabled', false),
            compOffMode: (string) $get('comp_off_mode', 'request'),
            compOffFullDayHours: (float) $get('comp_off_full_day_hours', 8),
            compOffHalfDayHours: (float) $get('comp_off_half_day_hours', 4),
            compOffExpiryDays: (int) $get('comp_off_expiry_days', 60),
            compOffMonthlyCap: (int) $get('comp_off_monthly_cap', 0),
            penaltyFromLeave: (bool) $get('penalty_from_leave', false),
            penaltyLeaveOrder: ($r['penalty_leave_order'] ?? null) !== null ? (string) $r['penalty_leave_order'] : null,
            lateWaiverEnabled: (bool) $get('late_waiver_enabled', false),
            lateWaiverMonthlyCap: (int) $get('late_waiver_monthly_cap', 2),
            shortLeaveEnabled: (bool) $get('short_leave_enabled', false),
            shortLeaveMinutes: (int) $get('short_leave_minutes', 120),
            shortLeaveMonthlyCount: (int) $get('short_leave_monthly_count', 2),
            autoAdjustAbsentFromLeave: (bool) $get('auto_adjust_absent_from_leave', false),
            penaltyNotifications: (bool) $get('penalty_notifications', false),
            fixReminderDays: (int) $get('fix_reminder_days', 3),
        );
    }

    /**
     * A copy with some columns replaced — $columns is keyed like the
     * attendance_policies table (one employee's custom values).
     */
    public function withOverrides(array $columns): self
    {
        return self::fromRow(
            ['tenant_id' => $this->tenantId, 'effective_from' => $this->effectiveFrom]
            + array_intersect_key($columns, $this->toPersistableArray())
            + $this->toPersistableArray()
        );
    }

    /**
     * All columns as an array, keyed like the attendance_policies table
     * (excluding tenant_id/effective_from/created_by, which callers set
     * explicitly). Lets every settings-card controller do
     * array_merge($current->toPersistableArray(), ['my_field' => ...])
     * instead of hand-listing 20+ columns — hand-listing is exactly how a
     * new column silently goes unsaved when an unrelated card creates a new
     * versioned attendance_policies row.
     */
    public function toPersistableArray(): array
    {
        return [
            'present_ratio' => $this->presentRatio,
            'half_day_ratio' => $this->halfDayRatio,
            'fallback_present_hours' => $this->fallbackPresentHours,
            'fallback_half_hours' => $this->fallbackHalfHours,
            'day_classification_enabled' => $this->dayClassificationEnabled,
            'full_day_min_hours' => $this->fullDayMinHours,
            'overtime_after_hours' => $this->overtimeAfterHours,
            'overtime_multiplier' => $this->overtimeMultiplier,
            'grace_minutes' => $this->graceMinutes,
            'rounding_minutes' => $this->roundingMinutes,
            'late_halfday_enabled' => $this->lateHalfdayEnabled,
            'monthly_late_allowance' => $this->monthlyLateAllowance,
            'min_rest_hours' => $this->minRestHours,
            'max_daily_hours' => $this->maxDailyHours,
            'sandwich_leave' => $this->sandwichLeave,
            'grace_mode' => $this->graceMode,
            'fixed_grace_minutes' => $this->fixedGraceMinutes,
            'late_attendance_action' => $this->lateAttendanceAction,
            'late_deduction_enabled' => $this->lateDeductionEnabled,
            'late_deduction_multiplier' => $this->lateDeductionMultiplier,
            'late_deduction_mode' => $this->lateDeductionMode,
            'late_deduction_amount' => $this->lateDeductionAmount,
            'monthly_early_allowance' => $this->monthlyEarlyAllowance,
            'early_attendance_action' => $this->earlyAttendanceAction,
            'early_deduction_enabled' => $this->earlyDeductionEnabled,
            'early_deduction_multiplier' => $this->earlyDeductionMultiplier,
            'early_deduction_mode' => $this->earlyDeductionMode,
            'early_deduction_amount' => $this->earlyDeductionAmount,
            'floating_weekoffs_enabled' => $this->floatingWeekoffsEnabled,
            'floating_weekoffs_per_month' => $this->floatingWeekoffsPerMonth,
            'floating_weekoffs_max_per_week' => $this->floatingWeekoffsMaxPerWeek,
            'comp_off_enabled' => $this->compOffEnabled,
            'comp_off_mode' => $this->compOffMode,
            'comp_off_full_day_hours' => $this->compOffFullDayHours,
            'comp_off_half_day_hours' => $this->compOffHalfDayHours,
            'comp_off_expiry_days' => $this->compOffExpiryDays,
            'comp_off_monthly_cap' => $this->compOffMonthlyCap,
            'penalty_from_leave' => $this->penaltyFromLeave,
            'penalty_leave_order' => $this->penaltyLeaveOrder,
            'late_waiver_enabled' => $this->lateWaiverEnabled,
            'late_waiver_monthly_cap' => $this->lateWaiverMonthlyCap,
            'short_leave_enabled' => $this->shortLeaveEnabled,
            'short_leave_minutes' => $this->shortLeaveMinutes,
            'short_leave_monthly_count' => $this->shortLeaveMonthlyCount,
            'auto_adjust_absent_from_leave' => $this->autoAdjustAbsentFromLeave,
            'penalty_notifications' => $this->penaltyNotifications,
            'fix_reminder_days' => $this->fixReminderDays,
        ];
    }

    /**
     * Leave types a penalty day is paid from, in order (Penalty from leave).
     *
     * @return list<int>
     */
    public function penaltyLeaveTypeIds(): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $this->penaltyLeaveOrder)))));
    }

    /**
     * Which grace value wins for the monthly late/early allowance gate
     * (distinct from graceMinutes/isLate(), which stay tied to the
     * unrelated capture-time "late" badge — see AttendanceEntryService).
     */
    public function graceMinutesFor(?int $shiftGraceMinutes): int
    {
        return $this->graceMode === 'fixed'
            ? $this->fixedGraceMinutes
            : (int) ($shiftGraceMinutes ?? $this->graceMinutes);
    }

    /**
     * worked-hours -> present | half_day | absent, against a scheduled
     * expectation; falls back to the absolute-hours ladder with no shift.
     *
     * Byte-for-byte the logic previously copy-pasted into
     * AttendanceDayResolver / LatePolicyService / AutoClockOutCommand.
     * With Day Classification switched off, any work at all is a present day.
     */
    public function classify(float $workedHours, int $expectedSeconds): string
    {
        if (! $this->dayClassificationEnabled) {
            return $workedHours > 0 ? 'present' : 'absent';
        }

        if ($expectedSeconds > 0) {
            $ratio = ($workedHours * 3600) / $expectedSeconds;
            if ($ratio >= $this->presentRatio) {
                return 'present';
            }
            return $ratio >= $this->halfDayRatio ? 'half_day' : 'absent';
        }

        if ($workedHours >= $this->fallbackPresentHours) {
            return 'present';
        }
        return $workedHours >= $this->fallbackHalfHours ? 'half_day' : 'absent';
    }

    /**
     * Was the arrival late once the grace window is allowed for?
     */
    public function isLate(int $lateMinutes): bool
    {
        return $lateMinutes > $this->graceMinutes;
    }

    /**
     * Hours worked beyond the overtime threshold (raw, before any multiplier).
     */
    public function overtimeHours(float $workedHours): float
    {
        return $workedHours > $this->overtimeAfterHours
            ? round($workedHours - $this->overtimeAfterHours, 2)
            : 0.0;
    }

    /**
     * Snap a punch to the nearest `rounding_minutes`. A 0 setting is a no-op.
     */
    public function roundClock(CarbonInterface $time): CarbonInterface
    {
        if ($this->roundingMinutes <= 0) {
            return $time;
        }

        $step = $this->roundingMinutes * 60;
        $ts = $time->getTimestamp();
        $rounded = (int) (round($ts / $step) * $step);

        return $time->copy()->setTimestamp($rounded);
    }
}
