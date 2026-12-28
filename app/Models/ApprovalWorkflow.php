<?php

namespace App\Models;

use App\Services\Attendance\EmployeeAttendanceLocations;
use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflow extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'applies_to' => 'array',
    ];

    public function steps()
    {
        return $this->hasMany(ApprovalWorkflowStep::class, 'workflow_id')->orderBy('level');
    }

    /**
     * Does this workflow apply to the given subject user (by department /
     * designation / attendance location / organizational branch)? A null
     * applies_to matches everyone.
     */
    public function matchesUser(?User $user): bool
    {
        $scope = $this->applies_to;
        if (empty($scope) || ! $user) {
            return true;
        }

        $jd = $user->jobDetails;
        $checks = [
            'departments' => $jd->department ?? null,
            'designations' => $jd->designation ?? null,
            // Organizational Branch (company_branches.id) — separate from
            // attendance_locations below.
            'branches' => $jd->branch_id ?? null,
        ];

        foreach ($checks as $key => $value) {
            $allowed = $scope[$key] ?? [];
            if (! empty($allowed) && ! in_array($value, $allowed)) {
                return false;
            }
        }

        // Attendance (geofence) locations: any one the employee has is enough.
        $locations = $scope['attendance_locations'] ?? [];

        return empty($locations)
            || array_intersect(app(EmployeeAttendanceLocations::class)->allowedIds($user), $locations) !== [];
    }
}
