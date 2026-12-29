<?php

namespace App\Http\Requests\Finance;

use App\Models\FinanceMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Finance Team → add / edit a member. Who may set which level is decided in FinanceTeamService. */
class FinanceMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: finance:manage_team
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => $this->route('id') ? 'prohibited' : 'required|integer',
            'level' => ['required', Rule::in(array_keys(FinanceMember::LEVELS))],
            'finance_manager_id' => 'nullable|integer',
            'can_view_salary' => 'nullable|boolean',
            'can_settle' => 'nullable|boolean',
            'can_export' => 'nullable|boolean',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['user_id.required' => 'Choose an employee.'];
    }
}
