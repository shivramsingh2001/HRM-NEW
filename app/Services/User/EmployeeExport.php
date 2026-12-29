<?php

namespace App\Services\User;

use App\Models\AttendanceLocation;
use App\Models\City;
use App\Models\CompanyBranch;
use App\Models\Country;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Language;
use App\Models\LeaveType;
use App\Models\State;
use App\Models\User;
use App\Models\UserBankDetail;
use App\Models\UserBasicDetail;
use App\Models\UserJobDetail;
use App\Models\UserLocation;
use App\Services\Attendance\AttendanceMethods;
use App\Services\Company\EmployeeCompany;
use Carbon\Carbon;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Employee page → download. Always every employee matching the page's filters
 * (or the ticked ones), never just the page on screen.
 *  - list: the columns of the list (CSV)
 *  - full: every detail except salary and passwords (Excel); bank account and ID
 *    numbers only when asked for.
 */
class EmployeeExport
{
    private const CHUNK = 500;

    /** relation on User => its model */
    private const DETAILS = ['jobDetails' => UserJobDetail::class, 'basicDetails' => UserBasicDetail::class,
        'location' => UserLocation::class, 'bankDetails' => UserBankDetail::class];

    private const GENDERS = ['m' => 'Male', 'f' => 'Female', 'o' => 'Other'];

    /** @var array<class-string, array<int|string, string>> */
    private array $names = [];

    private bool $withCompany = false;

    public function __construct(private EmployeeListQuery $employees, private EmployeeCompany $companies)
    {
    }

    /**
     * @param  array<string, mixed>  $filters  EmployeeListQuery::FILTERS; ignored when employees are ticked
     * @param  list<int>  $selected
     * @return list<int> user ids in the order of the list
     */
    public function ids(array $filters, array $selected = []): array
    {
        return $this->employees->build($selected ? [] : $filters)
            ->when($selected, fn (Builder $q) => $q->whereIn('users.id', $selected))
            ->orderBy('users.id')->pluck('users.id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Header row, then one row per employee.
     *
     * @param  list<int>  $ids
     * @return Generator<int, list<string>>
     */
    public function rows(array $ids, bool $full, bool $private = false): Generator
    {
        $this->withCompany = $this->companies->enabled();
        $header = false;
        $number = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $users = User::whereIn('id', $chunk)->with($full ? ['reportingHeads', 'attendanceLocations'] : [])->get()->keyBy('id');
            $details = array_map(fn (string $model) => $model::query()->whereIn('user_id', $chunk)->get()->keyBy('user_id'), $full ? self::DETAILS : ['jobDetails' => UserJobDetail::class]);
            foreach ($chunk as $id) {
                if (! $user = $users->get($id)) {
                    continue;
                }
                foreach ($details as $relation => $rows) {
                    $user->setRelation($relation, $rows->get($id));
                }
                $cells = ['Sr. No.' => (string) ++$number] + ($full ? $this->full($user, $private) : $this->list($user));
                if (! $header) {
                    yield array_keys($cells);
                    $header = true;
                }
                yield array_values($cells);
            }
        }
    }

    /** @return array<string, string> column => value */
    private function list(User $user): array
    {
        return [
            'Employee ID' => (string) $user->employee_id,
            'Name' => (string) $user->name,
            'Email' => (string) $user->email,
            'Designation' => $this->name(Designation::class, data_get($user, 'jobDetails.designation')),
            'Department' => $this->name(Department::class, data_get($user, 'jobDetails.department')),
        ] + ($this->withCompany ? ['Company' => $this->companies->nameOf(data_get($user, 'jobDetails.company_id'))] : []) + [
            'Role' => $user->role === 'hr' ? 'HR' : ucfirst((string) $user->role),
            'Contact' => (string) $user->contact,
            'Status' => (string) $user->status === '1' ? 'Active' : 'Inactive',
            'Face Register' => data_get($user, 'jobDetails.face_register') ? 'Registered' : 'Not Registered',
            'Attendance Type' => AttendanceMethods::LABELS[data_get($user, 'jobDetails.attendance_type')] ?? '',
            'Field Tracking' => data_get($user, 'jobDetails.location_tracking_enabled') ? 'On' : 'Off',
        ];
    }

    /** @return array<string, string> column => value */
    private function full(User $user, bool $private): array
    {
        $job = fn (string $column) => data_get($user, 'jobDetails.'.$column);
        $basic = fn (string $column) => (string) data_get($user, 'basicDetails.'.$column);
        $home = fn (string $column) => data_get($user, 'location.'.$column);
        $bank = fn (string $column) => (string) data_get($user, 'bankDetails.'.$column);
        $heads = $user->reportingHeads->sortByDesc(fn ($head) => (bool) $head->pivot->is_primary)->pluck('id')->all() ?: [$job('reporting_head')];
        $locations = $user->attendanceLocations->pluck('id')->all() ?: [$job('office_branch')];

        return $this->list($user) + [
            'Work Type' => ucfirst((string) $job('type')),
            'Employment Type' => ucwords((string) $job('employment_type'), '- '),
            'Joining Date' => $this->date($job('joining_date')),
        ] + ($this->withCompany ? ['First Hire Date' => $this->date($job('first_hire_date'))] : []) + [
            'Leaving Date' => $this->date($job('leaving_date')),
            'Reporting Head' => $this->namesOf(User::class, $heads),
            'Branch' => $this->name(CompanyBranch::class, $job('branch_id')),
            'Attendance Location' => $this->namesOf(AttendanceLocation::class, $locations) ?: 'All Locations',
            'Leave Types' => $this->namesOf(LeaveType::class, $this->idList($job('leave_assigned'))),
            'Card Number' => (string) $user->card_number,
            'Date of Birth' => $this->date($basic('dob')),
            'Gender' => self::GENDERS[$basic('gender')] ?? '',
            'Father Name' => $basic('father_name'),
            'Mother Name' => $basic('mother_name'),
            'Marital Status' => ucfirst($basic('marital_status')),
            'Blood Group' => $basic('blood_group'),
            'Nationality' => $basic('nationality'),
            'Languages' => $this->namesOf(Language::class, $this->idList($basic('language'))),
            'Alternate Phone' => $basic('alternate_phone'),
            'Personal Email' => $basic('personal_email'),
            'Address' => (string) $home('address'),
            'Permanent Address' => (string) $home('permanent_address'),
            'City' => $this->name(City::class, $home('city')),
            'State' => $this->name(State::class, $home('state')),
            'Country' => $this->name(Country::class, $home('country')),
            'Pincode' => (string) $home('pincode'),
        ] + ($private ? [
            'Aadhaar No' => $basic('aadhaar_no'),
            'PAN No' => $basic('pan_no'),
            'Passport No' => $basic('passport_number'),
            'UAN No' => $bank('uan_no') ?: $basic('uan_no'), // older employees have these on the basic details
            'PF No' => $bank('pf_no') ?: $basic('pf_no'),
            'ESI No' => $bank('esi_no') ?: $basic('esic_no'),
            'Bank Name' => $bank('bank_name'),
            'Bank Branch' => $bank('branch_name'),
            'Account Number' => $bank('account_number'),
            'IFSC' => $bank('ifsc'),
        ] : []);
    }

    private function date(mixed $value): string
    {
        return $value ? Carbon::parse($value)->format('d-m-Y') : '';
    }

    /** @return list<mixed> ids out of a JSON column */
    private function idList(mixed $json): array
    {
        $ids = is_array($json) ? $json : json_decode((string) $json, true);

        return is_array($ids) ? array_values($ids) : [];
    }

    /**
     * @param  class-string  $model
     * @param  array<mixed>  $ids
     */
    private function namesOf(string $model, array $ids): string
    {
        return implode(', ', array_filter(array_map(fn ($id) => $this->name($model, $id), $ids)));
    }

    /** @param class-string $model with id and name; loaded once per export */
    private function name(string $model, mixed $id): string
    {
        if (! $id || ! is_scalar($id)) {
            return '';
        }
        $this->names[$model] ??= $model::query()->pluck('name', 'id')->all();

        return (string) ($this->names[$model][$id] ?? '');
    }
}
