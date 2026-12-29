<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

/**
 * @property int $user_id
 * @property string|null $type office / field
 * @property string|null $attendance_type
 * @property string|null $employment_type
 * @property string|null $joining_date
 * @property string|null $leaving_date
 */
class UserJobDetail extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'employee_job';

    use TenantTrait;
     protected $guarded = [];

     /** Work type of a new employee when none is chosen (2026-12-29: field = no location check at clock in / out). */
     public const DEFAULT_TYPE = 'field';

     protected $attributes = ['type' => self::DEFAULT_TYPE];
     
      /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Designation, $this> */
      public function Designation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
     {
          return $this->belongsTo(Designation::class, 'designation');
     }
     /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Department, $this> */
     public function Department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
     {
          return $this->belongsTo(Department::class, 'department');
     }
     /**
      * Attendance geofence location (renamed from Branch() 2026_09_20 —
      * this is the attendance check-in location, not organizational
      * structure; column name office_branch kept unchanged).
      */
     public function attendanceLocation()
     {
          return $this->belongsTo(AttendanceLocation::class, 'office_branch');
     }

     /**
      * Organizational Branch membership — separate from attendanceLocation()
      * above. Optional; only used by multi-location companies.
      */
     /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<CompanyBranch, $this> */
     public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
     {
          return $this->belongsTo(CompanyBranch::class, 'branch_id');
     }
     public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function departmentRel()
    {
        return $this->belongsTo(Department::class, 'department');
    }

    public function designationRel()
    {
        return $this->belongsTo(Designation::class, 'designation');
    }

    public function reportingHead()
    {
        return $this->belongsTo(User::class, 'reporting_head');
    }
     public function offboardingRequest()
    {
        // Local key is UserJobDetail.user_id; the owner key on
        // offboarding_requests is employee_id (that table has no user_id
        // column at all) — this previously joined on a column that doesn't
        // exist and never resolved.
        return $this->belongsTo(OffboardingRequest::class, 'user_id', 'employee_id')
            ->where('status', 'completed');
    }

    // Check if employee has left
    public function getHasLeftAttribute()
    {
        return !is_null($this->leaving_date) && $this->leaving_date <= now();
    }

    /**
     * Leave type ids assigned to the employee (`leave_assigned`: a JSON list, or
     * {"leave_types": [...]}). Empty when nothing is assigned — such an employee
     * gets no automatic leave credit (2026-12-14).
     *
     * @return int[]
     */
    public function assignedLeaveTypeIds(): array
    {
        $raw = $this->getAttribute('leave_assigned');
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        if (is_array($list) && isset($list['leave_types'])) {
            $list = $list['leave_types'];
        }

        return is_array($list) ? array_values(array_unique(array_map('intval', array_filter($list, 'is_numeric')))) : [];
    }
}
