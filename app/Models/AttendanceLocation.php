<?php

namespace App\Models;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use App\Traits\TenantTrait;

/**
 * A geofenced check-in point for attendance (name + lat/long + radius),
 * read by mobile clock-in/out. Purely an attendance concept — organizational
 * structure lives on the separate CompanyBranch model.
 *
 * Table renamed from `branches` (2026_09_20_000001) to stop conflating this
 * with organizational Branch membership.
 *
 * @property int $id
 * @property string $name
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int|null $radius metres
 * @property bool $geofence_enabled
 */
class AttendanceLocation extends Model
{
    use TenantTrait;

    protected $table = 'attendance_locations';

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'latitude',
        'longitude',
        'radius',
        'geofence_enabled',
        'status',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius' => 'integer',
        'geofence_enabled' => 'boolean',
        'status' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /**
     * Display label for an employee's assigned attendance location
     * (user_job_details.office_branch): 0 means "any location".
     */
    public static function labelFor($officeBranch, ?string $name): string
    {
        if ($officeBranch === null || $officeBranch === '') {
            return '—';
        }
        if ((int) $officeBranch === 0) {
            return 'Any location';
        }

        return $name ?: '—';
    }

    /** Same label with every assigned location, primary first. Eager-load jobDetails.attendanceLocation + attendanceLocations for lists. */
    public static function labelForUser(User $user): string
    {
        $job = $user->getRelationValue('jobDetails');

        return self::labelFor($job?->office_branch, $user->attendanceLocations->pluck('name')->implode(', ') ?: $job?->attendanceLocation?->name);
    }

    /**
     * Select column for query-builder reports: every location assigned to the
     * employee ("Noida, Delhi", primary first), or $fallback when there is no list.
     */
    public static function namesColumn(string $userColumn, string $fallback, string $as): Expression
    {
        return DB::raw("COALESCE((SELECT GROUP_CONCAT(xl.name ORDER BY xu.is_primary DESC, xu.id SEPARATOR ', ')
            FROM user_attendance_locations xu JOIN attendance_locations xl ON xl.id = xu.attendance_location_id
            WHERE xu.user_id = {$userColumn}), {$fallback}) as {$as}");
    }

    /**
     * Limit a query on user_job_details (joined as $jobAlias) to employees who
     * have this location assigned, as primary or additional.
     *
     * @template T of \Illuminate\Contracts\Database\Query\Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function whereAssigned($query, int $locationId, string $jobAlias = 'user_job_details')
    {
        return $query->where(fn ($q) => $q->where("{$jobAlias}.office_branch", $locationId)
            ->orWhereIn("{$jobAlias}.user_id", fn ($s) => $s->select('user_id')->from('user_attendance_locations')
                ->where('attendance_location_id', $locationId)));
    }
}
