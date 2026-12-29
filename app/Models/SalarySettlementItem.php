<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's salary on a voucher. `active_payroll_id` (unique) holds the
 * payslip while the payment stands and is cleared when it is reversed.
 *
 * @property int $id
 * @property int $salary_settlement_id
 * @property int $finance_review_id
 * @property int $monthly_payroll_id
 * @property int|null $active_payroll_id
 * @property int $user_id
 * @property string $payroll_month
 * @property string $amount
 * @property string|null $transaction_reference
 * @property \Illuminate\Support\Carbon|null $reversed_at
 * @property string|null $reversal_reason
 */
class SalarySettlementItem extends Model
{
    use TenantTrait;

    protected $fillable = [
        'tenant_id', 'salary_settlement_id', 'finance_review_id', 'monthly_payroll_id', 'active_payroll_id', 'user_id',
        'payroll_month', 'amount', 'transaction_reference', 'reversed_by', 'reversed_at', 'reversal_reason',
    ];

    protected $casts = ['amount' => 'decimal:2', 'reversed_at' => 'datetime'];

    /** @return BelongsTo<SalarySettlement, $this> */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(SalarySettlement::class, 'salary_settlement_id');
    }

    /** @return BelongsTo<User, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
