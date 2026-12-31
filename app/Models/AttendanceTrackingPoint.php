<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single GPS breadcrumb belonging to an attendance_tracking_sessions row.
 * Written via App\Services\FieldTracking\TrackingPointIngestService (bulk
 * insertOrIgnore) — this model is for reads only, no $timestamps updated_at.
 */
class AttendanceTrackingPoint extends Model
{
    use TenantTrait;

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = [
        // Serialized as local "Y-m-d H:i:s" (not ISO/UTC) in every API/JSON response.
        'track_time' => 'datetime:Y-m-d H:i:s',
        'created_at' => 'datetime',
    ];

    /** The points table for DB::table(); may be in another database (config location.points_table). Never write its name by hand. */
    public static function table(): string
    {
        return (string) config('location.points_table', 'attendance_tracking_points');
    }

    public function getTable(): string
    {
        return self::table();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceTrackingSession::class, 'session_id');
    }

    /**
     * Points for every tracking session tied to one day-rollup attendances.id —
     * the compatibility read path for the legacy attendance_id-keyed views
     * (todayLocations, admin map view, profile "today's trail").
     */
    public static function forAttendanceId(int $attendanceId, ?string $date = null): Builder
    {
        $sessionIds = AttendanceTrackingSession::where('attendance_id', $attendanceId)->pluck('id');

        $query = static::whereIn('session_id', $sessionIds)->orderBy('track_time', 'asc');

        if ($date) {
            $query->whereBetween('track_time', ["{$date} 00:00:00", "{$date} 23:59:59"]);
        }

        return $query;
    }

    /**
     * Same compatibility read path as forAttendanceId(), for several
     * day-rollup attendance ids at once — annotates each point with its own
     * session's attendance_id so callers can group by it, matching the old
     * AttendanceTrack::whereIn('attendance_id', $ids)->groupBy('attendance_id')
     * shape used by the admin map view.
     *
     * @param  array<int,int>  $attendanceIds
     */
    public static function forAttendanceIds(array $attendanceIds): \Illuminate\Support\Collection
    {
        $points = self::table();

        return static::query()
            ->join('attendance_tracking_sessions', 'attendance_tracking_sessions.id', '=', "{$points}.session_id")
            ->whereIn('attendance_tracking_sessions.attendance_id', $attendanceIds)
            ->orderBy("{$points}.track_time")
            ->get([
                "{$points}.track_time",
                "{$points}.lat",
                "{$points}.long",
                "{$points}.address",
                "{$points}.battery_per",
                'attendance_tracking_sessions.attendance_id',
            ]);
    }
}
