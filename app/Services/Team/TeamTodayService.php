<?php

namespace App\Services\Team;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use App\Services\RbacService;
use App\Support\AttendanceDayStatus;
use App\Support\WeekOffRule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mobile manager "Team" screen (GET /api/user/team-view): the members the caller
 * may see (team:view scope — HR / admin every active non-admin employee, a manager
 * their reportees) with today's status and the status counts.
 *
 * Same rules and keys the endpoint always returned, but today's week-offs,
 * attendances and approved leaves are read for all members in one query each
 * (it was three queries per member, too slow for HR's whole-company list).
 *
 * Optional (2026-12-12, for HR's long list): search, department_id,
 * designation_id, status, page / per_page. Without page / per_page the whole
 * list comes back as before and no `pagination` key is added.
 */
class TeamTodayService
{
    /** `status` filter values => the count bucket a member falls in. */
    public const STATUSES = ['present', 'half_day', 'absent', 'on_leave', 'holiday', 'weekoff'];

    public function __construct(private RbacService $rbac)
    {
    }

    /** null when the caller has no team to view (scope own / none). */
    public function scope(User $viewer): ?string
    {
        $scope = $this->rbac->scopeFor($viewer, 'team', 'view');

        return in_array($scope, ['team', 'company'], true) ? $scope : null;
    }

    /**
     * @param  array<string, mixed>  $input  raw query parameters (bad values are ignored, never an error)
     * @return array<string, mixed> the `data` block of the response
     */
    public function build(User $viewer, string $scope, array $input, string $date): array
    {
        $members = $this->members($viewer, $scope, $input);
        $rows = $this->rows($members, $date);

        $counts = ['present' => 0, 'absent' => 0, 'on_leave' => 0, 'holiday' => 0, 'weekoff' => 0, 'total' => count($rows)];
        foreach ($rows as $row) {
            $counts[$row['_bucket']] = ($counts[$row['_bucket']] ?? 0) + 1;
        }

        $status = $input['status'] ?? null;
        if (is_string($status) && in_array($status, self::STATUSES, true)) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['_bucket'] === $status));
        }
        $rows = array_map(function ($r) {
            unset($r['_bucket']);

            return $r;
        }, $rows);

        $data = ['teams' => $rows, 'count' => $counts, 'date' => $date, 'day' => date('l', strtotime($date))];

        if (isset($input['page']) || isset($input['per_page'])) {
            $perPage = min(100, max(1, (int) ($input['per_page'] ?? 20)));
            $page = max(1, (int) ($input['page'] ?? 1));
            $total = count($rows);
            $data['teams'] = array_slice($rows, ($page - 1) * $perPage, $perPage);
            $data['pagination'] = ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))];
        }

        return $data;
    }

    /** @return Collection<int, User> */
    private function members(User $viewer, string $scope, array $input): Collection
    {
        $query = $scope === 'company'
            ? User::mine()->where('status', 1)->whereNotIn('role', ['admin'])
            : User::managedBy($viewer->id)->where('status', 1);

        $search = trim((string) ($input['search'] ?? ''));
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.employee_id', 'like', "%{$search}%")
                ->orWhere('users.email', 'like', "%{$search}%"));
        }
        foreach (['department_id' => 'department', 'designation_id' => 'designation'] as $param => $column) {
            if (! empty($input[$param]) && is_numeric($input[$param])) {
                $query->whereHas('jobDetails', fn ($q) => $q->where($column, (int) $input[$param]));
            }
        }

        return $query->with(['basicDetails', 'jobDetails.designationRel', 'jobDetails.departmentRel'])
            ->orderBy('users.id') // the order the app always got; stable for paging
            ->get();
    }

    /**
     * One row per member: the keys the app reads, plus an internal `_bucket`.
     *
     * @param  Collection<int, User>  $members
     * @return array<int, array<string, mixed>>
     */
    private function rows(Collection $members, string $date): array
    {
        $ids = $members->pluck('id')->all();
        $dayName = date('l', strtotime($date));
        $baseUrl = config('app.url');

        $isHoliday = Holiday::where('status', 1)->whereDate('start_date', '<=', $date)->whereDate('start_date', '>=', $date)->exists();
        $weekOff = $ids ? array_flip($this->weekOffUserIds($ids, $date, $dayName)) : [];
        $onLeave = $ids ? array_flip(Leave::whereIn('user_id', $ids)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)
            ->whereRaw('COALESCE(end_date, start_date) >= ?', [$date]) // every day of a multi-day leave
            ->distinct()->pluck('user_id')->all()) : [];
        // First row of the day per member (as the old per-member ->first()).
        $attendances = $ids ? Attendance::whereIn('user_id', $ids)->whereDate('date', $date)->orderBy('id')->get()
            ->groupBy('user_id')->map->first() : collect();

        $rows = [];
        foreach ($members as $member) {
            $attendance = $attendances->get($member->id);
            $isWeekOff = isset($weekOff[$member->id]);
            [$status, $bucket] = $this->status($attendance, $isHoliday, isset($onLeave[$member->id]), $isWeekOff);

            $rows[] = [
                'id' => $member->id,
                'employee_id' => $member->employee_id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->role,
                'designation' => $member->jobDetails?->designationRel?->name,
                'department' => $member->jobDetails?->departmentRel?->name,
                'profile_image' => $member->basicDetails?->profile_image
                    ? file_url($member->basicDetails->profile_image, 'profile_photo')
                    : $baseUrl . '/profile2.jpg',
                'punch_in' => $attendance?->clock_in,
                'punch_out' => $attendance?->clock_out,
                'clock_in_lat' => $attendance?->clock_in_lat,
                'clock_in_long' => $attendance?->clock_in_long,
                'clock_in_address' => $attendance?->clock_in_address,
                'clock_out_lat' => $attendance?->clock_out_lat,
                'clock_out_long' => $attendance?->clock_out_long,
                'clock_out_address' => $attendance?->clock_out_address,
                'status' => $status,
                'is_week_off' => $isWeekOff,
                '_bucket' => $bucket,
            ];
        }

        return $rows;
    }

    /**
     * Clocked in = worked, even on a holiday or an approved leave day (attendance
     * first, as the web calendars); then holiday, leave, week off, absent.
     *
     * @return array{0: string, 1: string} [status label, count bucket]
     */
    private function status(?Attendance $attendance, bool $isHoliday, bool $onLeave, bool $isWeekOff): array
    {
        if ($attendance && $attendance->clock_in) {
            if ($attendance->clock_out) {
                $status = AttendanceDayStatus::forRowOrHours($attendance); // company-policy grade (or policy hours), as /history

                return [$status, AttendanceDayStatus::summaryKey($status)];
            }

            return ['Present (Not Checked Out)', 'present'];
        }

        return match (true) {
            $isHoliday => ['Holiday', 'holiday'],
            $onLeave => ['On Leave', 'on_leave'],
            $isWeekOff => ['Week Off', 'weekoff'],
            default => ['Absent', 'absent'],
        };
    }

    /**
     * Members whose user_weekoffs make $date a week off: a date range covering it,
     * or its weekday (no dates = every week, as a fixed company shift).
     *
     * @param  int[]  $ids
     * @return int[]
     */
    private function weekOffUserIds(array $ids, string $date, string $dayName): array
    {
        return DB::table('user_weekoffs')
            ->whereIn('user_id', $ids)
            ->where('status', 1)
            ->where(function ($query) use ($dayName, $date) {
                $query->where(fn ($q) => $q->where('off_type', 'date_based')
                    ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date))
                    ->orWhere(fn ($q) => $q->where('off_type', 'day_based')->where('day_name', $dayName)
                        ->where(fn ($d) => $d->whereNull('start_date')->orWhereDate('start_date', '<=', $date))
                        ->where(fn ($d) => $d->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
                        ->where(fn ($w) => WeekOffRule::whereCoversDate($w, Carbon::parse($date))));
            })
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
