<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day paid back by HR / policy: `waiver` (paid in full) or `leave_debit`
 * (the unpaid part taken from a leave balance). Write only through
 * App\Services\Attendance\DayAdjustmentService.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $date
 * @property string $type
 * @property float $fraction
 * @property int|null $leave_type_id
 * @property int|null $leave_transaction_id
 * @property string|null $reason
 * @property string $source
 * @property int|null $request_id
 * @property int|null $created_by
 */
class AttendanceDayAdjustment extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;

    public const WAIVER = 'waiver';

    public const LEAVE_DEBIT = 'leave_debit';

    /** HR "Keep the deduction" (Penalty Review): stays a salary cut, never settled from leave; payroll ignores it. */
    public const KEEP = 'keep';

    protected $fillable = [
        'tenant_id', 'user_id', 'date', 'type', 'fraction', 'leave_type_id', 'leave_transaction_id',
        'reason', 'source', 'request_id', 'created_by',
    ];

    protected $casts = [
        'fraction' => 'float',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
