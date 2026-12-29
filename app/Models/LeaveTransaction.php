<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

class LeaveTransaction extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;
    protected $guarded=[];
    
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');  // ✅ Correct: belongsTo
    }
    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class, 'leave_type');
    }

    /** The leave request this transaction came from (deductions on approval). */
    public function leave(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Leave::class, 'leave_id');
    }
}
