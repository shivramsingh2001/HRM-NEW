<?php

namespace App\Http\Requests\User;

use App\Services\Attendance\AttendanceMethods;
use App\Services\FeatureService;
use App\Services\User\EmployeeBulkUpdater;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One bulk edit: `action` (EmployeeBulkUpdater::ACTIONS), the employees and that
 * action's own fields. Everything offered must be active and of the actor's
 * company. An unknown employee id is reported per employee, not refused here.
 */
class BulkUpdateEmployeesRequest extends FormRequest
{
    public const MAX_EMPLOYEES = 100;

    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'hr'], true);
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(array_keys(EmployeeBulkUpdater::ACTIONS))],
            'user_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_EMPLOYEES],
            'user_ids.*' => ['integer', 'distinct'],
        ] + $this->actionRules();
    }

    /** @return array<string, mixed> */
    private function actionRules(): array
    {
        $action = $this->input('action');
        $active = fn (string $table) => Rule::exists($table, 'id')->where('tenant_id', $this->user()->tenant_id)->where('status', 1);
        $mode = ['required', Rule::in(['replace', 'add'])];
        $date = ['date_format:Y-m-d', 'after:1950-01-01'];

        return match (is_string($action) ? $action : '') {
            'reporting_head' => ['mode' => $mode, 'heads' => ['required', 'array', 'min:1'],
                // Same people the employee form offers: active and not a plain employee.
                'heads.*' => ['bail', 'integer', 'distinct', $active('users')->whereNot('role', 'employee')]],
            'department' => ['value' => ['bail', 'required', 'integer', $active('departments')]],
            'designation' => ['value' => ['bail', 'required', 'integer', $active('designations')]],
            'work_location' => ['type' => ['nullable', 'required_if:location_mode,keep', Rule::in(['office', 'field'])],
                'location_mode' => ['required', Rule::in(['keep', 'all', 'replace', 'add'])],
                'locations' => ['required_if:location_mode,replace,add', 'array', 'min:1'],
                'locations.*' => ['bail', 'integer', 'distinct', $active('attendance_locations')]],
            'leave_types' => ['mode' => $mode, 'leave_types' => ['required', 'array', 'min:1'],
                'leave_types.*' => ['bail', 'integer', 'distinct', $active('leave_types')]],
            'joining_date' => ['joining_date' => ['nullable', 'required_without:dates', ...$date], 'dates' => ['nullable', 'array'], 'dates.*' => ['required', ...$date]],
            'employment_type' => ['value' => ['required', Rule::in(['full-time', 'part-time', 'contract'])]],
            'branch' => ['value' => ['present', 'bail', 'nullable', 'integer', $active('company_branches')]],
            'attendance_type' => ['value' => ['required', Rule::in(array_keys(AttendanceMethods::FEATURES))]],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('action') === 'attendance_type' && ! app(AttendanceMethods::class)->inPlan($this->input('value'))) {
                $validator->errors()->add('value', 'That attendance method is not included in your current plan.');
            }
            if ($this->input('action') === 'branch' && ! app(FeatureService::class)->enabledForCurrentTenant('branches')) {
                $validator->errors()->add('value', 'Branches are not included in your current plan.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'user_ids.required' => 'Select at least one employee.',
            'user_ids.max' => 'At most '.self::MAX_EMPLOYEES.' employees can be updated at a time.',
            'type.required_if' => 'Choose a work type or a location to change.',
            'locations.required_if' => 'Choose at least one attendance location.',
            'heads.*.exists' => 'A chosen reporting head is not active or cannot be a reporting head.',
            'value.required' => 'Choose a value.',
            'value.exists' => 'The chosen value is not active any more. Reload the page.',
            'joining_date.required_without' => 'Enter a joining date.',
        ];
    }
}
