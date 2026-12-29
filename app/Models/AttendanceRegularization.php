<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property int $user_id
 * @property string $date
 * @property int|null $user_shift_id
 * @property string|null $status pending|approved|rejected|cancelled
 * @property string|null $request_type in_time|out_time|both|full_day|wfh_not_marked|technical_issue
 * @property string|null $in_time
 * @property string|null $out_time
 */
class AttendanceRegularization extends Model
{
     use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;
     protected $guarded = [];
     
     Public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the approver (manager/admin who approved/rejected)
     */
    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Alias for approver relationship (if you need both names)
     */
    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

   
}
