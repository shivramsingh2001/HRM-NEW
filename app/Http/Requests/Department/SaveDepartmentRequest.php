<?php

namespace App\Http\Requests\Department;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add / edit a department. The head is optional; one person may head several departments. */
class SaveDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['admin', 'hr'], true); // same as the page's buttons
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = (int) $this->user()->tenant_id;
        $id = $this->route('id') ? (int) decrypt($this->route('id')) : null;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->where('tenant_id', $tenantId)->ignore($id)],
            'department_head' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenantId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => [$id ? 'required' : 'nullable', 'in:0,1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['department_head.exists' => 'Choose an employee of your company.'];
    }
}
