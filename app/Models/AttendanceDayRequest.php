<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee's late-waiver or short-leave request (half-day plan Phase 6).
 * Written only through App\Services\Attendance\DayRequestService.
 *
 *  late_waiver — "excuse my late / early day": approval creates a `waiver`
 *                attendance_day_adjustment (adjustment_id), paid in full.
 *  short_leave — "I'll arrive N minutes late / leave N minutes early": once
 *                approved the minutes are taken off that day's late / early
 *                minutes (and count as worked time) before LatePolicyService
 *                grades the day.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property \Illuminate\Support\Carbon $date
 * @property string $kind
 * @property string|null $side
 * @property int|null $minutes
 * @property string|null $reason
 * @property string $status
 * @property int|null $decided_by
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property string|null $decision_remarks
 * @property int|null $adjustment_id
 * @property int|null $created_by
 */
class AttendanceDayRequest extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;

    public const LATE_WAIVER = 'late_waiver';

    public const SHORT_LEAVE = 'short_leave';

    public const KINDS = [self::LATE_WAIVER => 'Late waiver', self::SHORT_LEAVE => 'Short leave'];

    protected $fillable = [
        'tenant_id', 'user_id', 'date', 'kind', 'side', 'minutes', 'reason', 'status',
        'decided_by', 'decided_at', 'decision_remarks', 'adjustment_id', 'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'decided_at' => 'datetime',
        'minutes' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The API / page shape. */
    public function toApi(bool $withEmployee = false): array
    {
        $out = [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'kind' => $this->kind,
            'kind_label' => self::KINDS[$this->kind] ?? $this->kind,
            'side' => $this->side,
            'minutes' => $this->minutes,
            'reason' => $this->reason,
            'status' => $this->status,
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at?->format('Y-m-d H:i:s'),
            'decision_remarks' => $this->decision_remarks,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
        if ($withEmployee) {
            $out['employee'] = ['id' => $this->user_id, 'name' => $this->user?->name, 'employee_id' => $this->user?->employee_id];
        }

        return $out;
    }
}
