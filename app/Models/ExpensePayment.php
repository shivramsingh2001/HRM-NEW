<?php
// app/Models/ExpensePayment.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\TenantTrait;

/**
 * @property-read Expense|null $expense
 * @property-read User|null $payer
 * @property-read ExpensePaymentBatch|null $batch
 */
class ExpensePayment extends Model
{
     use TenantTrait;
    public const STATUS_POSTED = 'posted';
    public const STATUS_VOIDED = 'voided';

    protected $table = 'expense_payments';

    protected $fillable = [
        'tenant_id',
        'expense_id',
        'batch_id',
        'status',
        'created_by',
        'voided_by',
        'voided_at',
        'void_reason',
        'payment_date',
        'amount',
        'payment_mode',
        'reference_number',
        'bank_name',
        'paid_to',
        'paid_by',
        'remarks',
        'idempotency_key',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    /** Payments that count toward an expense's paid total (voided ones do not). */
    public function scopePosted($query)
    {
        return $query->where($this->getTable() . '.status', self::STATUS_POSTED);
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    /** @return BelongsTo<ExpensePaymentBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ExpensePaymentBatch::class, 'batch_id');
    }

    /**
     * Get the expense associated with this payment
     *
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * Get the user who made the payment
     *
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * Get payment mode badge color
     */
    public function getModeBadgeAttribute()
    {
        $colors = [
            'cash' => 'success',
            'bank_transfer' => 'info',
            'cheque' => 'warning',
            'upi' => 'primary'
        ];
        
        return $colors[$this->payment_mode] ?? 'secondary';
    }

    /**
     * Format amount with currency
     */
    public function getFormattedAmountAttribute()
    {
        return '₹' . number_format($this->amount, 2);
    }

    /**
     * Get payment status
     */
    public function getPaymentStatusAttribute()
    {
        if (!$this->expense) {
            return 'unknown';
        }
        
        $totalPaid = $this->expense->payments()->sum('amount');
        
        if ($totalPaid >= $this->expense->amount) {
            return 'complete';
        } elseif ($this->expense->payments()->count() > 1) {
            return 'partial';
        } else {
            return 'pending';
        }
    }
}