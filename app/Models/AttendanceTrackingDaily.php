<?php

namespace App\Models;

use App\Traits\LimitedToHrCompanies;
use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * GPS summary of one employee's day (km, first / last place, short route). For reading only:
 * rows are written by App\Services\FieldTracking\TrackingDaySummary.
 */
class AttendanceTrackingDaily extends Model
{
    use LimitedToHrCompanies;
    use TenantTrait;

    protected $table = 'attendance_tracking_daily';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        'date' => 'date',
        'km' => 'float',
        'first_at' => 'datetime',
        'last_at' => 'datetime',
        'computed_at' => 'datetime',
        'route' => 'array',
    ];
}
