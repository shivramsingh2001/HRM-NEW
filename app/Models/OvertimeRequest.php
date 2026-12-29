<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $date
 * @property string|float $overtime_hours
 * @property string|float|null $approved_hours
 * @property string|null $reason
 * @property string $status
 * @property int|null $approved_by
 * @property string|null $rejection_reason
 * @property string|null $approved_at
 * @property string|null $source
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read User $user
 * @property-read User|null $approver
 */
class OvertimeRequest extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'overtime_request';

    use TenantTrait ;
    use \App\Traits\LimitedToHrCompanies;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'created_by', // admin / HR who raised it for the employee (NULL = the employee)
        'date',
        'overtime_hours',
        'reason',
        'status',
        'approved_by',
        'approved_hours',
        'rejection_reason',
        'approved_at',
        'source', // request | auto (calculated from attendance, Company Policies → Overtime)
        'attendance_id',
        'auto_minutes',
        'manually_adjusted_at',
    ];

    public const SOURCE_REQUEST = 'request';
    public const SOURCE_AUTO = 'auto';

    protected $casts = [
        // 'date' => 'date',
        // 'approved_at' => 'datetime',
        'overtime_hours' => 'decimal:2',
        'approved_hours' => 'decimal:2',
    ];

    // Relationships
    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function approver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeForMonth($query, $year, $month)
    {
        return $query->whereYear('date', $year)->whereMonth('date', $month);
    }

    // Accessors
    public function getFinalOvertimeHoursAttribute()
    {
        return $this->approved_hours ?? $this->overtime_hours;
    }
}
