<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A salary payment voucher (SV-000001). The voucher itself never changes after
 * it is posted; corrections are reversals on its items.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $voucher_number
 * @property \Illuminate\Support\Carbon $payment_date
 * @property string $payment_mode
 * @property string|null $transaction_reference
 * @property string|null $proof_path
 * @property string|null $proof_name
 * @property string $total_amount
 * @property int $line_count
 */
class SalarySettlement extends Model
{
    use TenantTrait;

    protected $fillable = [
        'tenant_id', 'voucher_number', 'payment_date', 'payment_mode', 'transaction_reference', 'remarks',
        'proof_path', 'proof_name', 'total_amount', 'line_count', 'idempotency_key', 'settled_by',
    ];

    protected $casts = ['payment_date' => 'date', 'total_amount' => 'decimal:2'];

    /** @return HasMany<SalarySettlementItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SalarySettlementItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }
}
