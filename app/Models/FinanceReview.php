<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where one payslip or expense stands in Finance. Written only by the
 * App\Services\Finance services; every step also adds a FinanceEvent.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $user_id
 * @property string $period
 * @property string $amount
 * @property string $status
 * @property int|null $assigned_to
 * @property int|null $verified_by
 * @property \Illuminate\Support\Carbon|null $verified_at
 * @property string|null $hold_reason
 */
class FinanceReview extends Model
{
    use TenantTrait;

    public const SALARY = 'salary';

    public const EXPENSE = 'expense';

    public const IN_REVIEW = 'in_review';

    public const ON_HOLD = 'on_hold';

    public const READY = 'ready';

    public const SETTLED = 'settled';

    /** Back with HR (payslip reopened / cancelled). Not shown in Finance until it is processed again. */
    public const RETURNED = 'returned';

    public const LABELS = [
        self::IN_REVIEW => 'Finance Review',
        self::ON_HOLD => 'On Hold',
        self::READY => 'Ready to Pay',
        self::SETTLED => 'Paid',
        self::RETURNED => 'With HR',
    ];

    public const OPEN = [self::IN_REVIEW, self::ON_HOLD, self::READY];

    /** Columns to reset when a check has to start again. */
    public const UNVERIFIED = ['verified_by' => null, 'verified_at' => null, 'hold_reason' => null];

    protected $fillable = [
        'tenant_id', 'subject_type', 'subject_id', 'user_id', 'period', 'amount', 'status',
        'assigned_to', 'verified_by', 'verified_at', 'hold_reason',
    ];

    protected $casts = ['amount' => 'decimal:2', 'verified_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** The expense of an expense review (don't use it for salary reviews). @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'subject_id');
    }

    /** @return HasMany<FinanceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(FinanceEvent::class);
    }

    /** For pages outside Finance: the status, with the hold reason unless it is the reader's own record. */
    public function statusText(): string
    {
        return $this->label().($this->hold_reason && (int) $this->user_id !== (int) auth()->id() ? ' — '.$this->hold_reason : '');
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? $this->status;
    }
}
