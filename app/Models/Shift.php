<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

/**
 * @property string $name
 * @property string|null $start_time
 * @property string|null $end_time
 */
class Shift extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'shift';

     use TenantTrait;
    protected $guarded = [];

    protected $casts = [
        'is_overnight' => 'boolean',
    ];
    // protected $casts = [
    //     'start_time' => 'string',
    //     'end_time' => 'string',
    //     'status' => 'boolean'
    // ];

    /**
     * Get the user shifts for this shift
     */
    public function userShifts()
    {
        return $this->hasMany(UserShift::class, 'shift_id');
    }

    /**
     * Get the user who created this shift
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
