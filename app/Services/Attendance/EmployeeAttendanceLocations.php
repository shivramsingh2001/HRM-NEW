<?php

namespace App\Services\Attendance;

use App\Models\AttendanceLocation;
use App\Models\User;
use App\Models\UserJobDetail;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The one place that saves which attendance locations an employee may clock
 * in / out at (user_attendance_locations). No locations = any location.
 */
class EmployeeAttendanceLocations
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Replace the employee's locations; the first id is the primary. Returns
     * the primary id (or null) — the caller must save it to
     * user_job_details.office_branch, which every single-location reader uses.
     *
     * @param  array<int|string|null>  $locationIds  already validated for the employee's company
     */
    public function sync(User $user, array $locationIds): ?int
    {
        $after = array_values(array_unique(array_filter(array_map('intval', $locationIds))));
        $before = $this->ids($user);

        // sync() skips model events, so tenant_id is set here and the change logged below.
        $rows = [];
        foreach ($after as $i => $id) {
            $rows[$id] = ['is_primary' => $i === 0, 'tenant_id' => $user->tenant_id];
        }
        $user->attendanceLocations()->sync($rows);
        $user->unsetRelation('attendanceLocations');

        // A plain one-location change is already logged as office_branch.
        if ($this->differs($before, $after) && max(count($before), count($after)) > 1) {
            $actorId = Auth::id();
            $this->audit->record($actorId ? 'tenant_user' : 'system', $actorId ? (int) $actorId : null, (int) $user->tenant_id,
                'employee.attendance_locations_changed', 'users', (int) $user->id,
                ['attendance_locations' => $before], ['attendance_locations' => $after], ['subject_user_id' => (int) $user->id]);
        }

        return $after[0] ?? null;
    }

    /**
     * The posted `branch` field as a clean list: accepts one id (older pages)
     * or several; empty and the legacy "0" mean any location.
     *
     * @return list<mixed> still to be validated with rules()
     */
    public static function fromInput(mixed $branch): array
    {
        return array_values(array_unique(array_filter((array) $branch, fn ($id) => ! in_array($id, [null, '', '0', 0], true)), SORT_REGULAR));
    }

    /** @return array<string, mixed> validation rules for the `branch` list */
    public static function rules(int $tenantId): array
    {
        return [
            'branch' => ['nullable', 'array'],
            'branch.*' => ['bail', 'integer', Rule::exists('attendance_locations', 'id')->where('tenant_id', $tenantId)],
        ];
    }

    /**
     * Locations to offer on the employee's form: the active ones, plus any
     * inactive one still assigned (otherwise saving the form would drop it).
     *
     * @return Collection<int, AttendanceLocation>
     */
    public function options(User $user): Collection
    {
        return AttendanceLocation::where(fn ($q) => $q->where('status', 1)->orWhereIn('id', $this->ids($user)))->orderBy('name')->get();
    }

    /** @return int[] primary first */
    public function ids(User $user): array
    {
        return $user->attendanceLocations()->pluck('attendance_locations.id')->map(fn ($id) => (int) $id)->all();
    }

    /** The locations that limit the employee; also covers a job row written without the list. @return int[] */
    public function allowedIds(User $user): array
    {
        $ids = $this->ids($user);
        if ($ids === [] && $primary = (int) UserJobDetail::where('user_id', $user->id)->value('office_branch')) {
            $ids = [$primary];
        }

        return $ids;
    }

    /**
     * Active employees who may also use this location but whose primary is
     * another one (the location report counts them there).
     *
     * @return Collection<int, string> "Name (ID)"
     */
    public function additionalEmployees(int $tenantId, int $locationId): Collection
    {
        return DB::table('user_attendance_locations as x')->join('users as u', 'u.id', '=', 'x.user_id')
            ->where('u.tenant_id', $tenantId)->where('x.attendance_location_id', $locationId)->where('x.is_primary', 0)
            ->where('u.status', 1)->where('u.role', '!=', 'admin')
            ->orderBy('u.name')->get(['u.name', 'u.employee_id'])
            ->map(fn ($u) => $u->name.($u->employee_id ? " ({$u->employee_id})" : ''));
    }

    /** Different set, or a different primary (the order of the others does not matter). */
    private function differs(array $before, array $after): bool
    {
        return ($before[0] ?? null) !== ($after[0] ?? null)
            || array_diff($before, $after) !== []
            || array_diff($after, $before) !== [];
    }
}
