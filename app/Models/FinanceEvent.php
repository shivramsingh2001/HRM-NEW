<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a finance review's history. Append-only: a saved event cannot be changed or deleted. */
class FinanceEvent extends Model
{
    use TenantTrait;

    public const UPDATED_AT = null;

    public const LABELS = [
        'received' => 'Received', 'received_again' => 'Received again', 'assigned' => 'Assigned', 'verified' => 'Verified',
        'held' => 'Put on hold', 'released' => 'Hold removed', 'returned' => 'Taken back', 'paid' => 'Paid', 'part_paid' => 'Partly paid',
        'paid_direct' => 'Direct payment', 'reversed' => 'Payment reversed',
    ];

    protected $fillable = ['tenant_id', 'finance_review_id', 'action', 'from_status', 'to_status', 'note', 'actor_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Finance history cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Finance history cannot be deleted.'));
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? ucfirst($this->action);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
