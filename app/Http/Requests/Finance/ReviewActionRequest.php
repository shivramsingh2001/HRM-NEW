<?php

namespace App\Http\Requests\Finance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Finance → Salary Check / Expense Check actions on one or many rows; hold needs a reason. */
class ReviewActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: finance:view_salary / view_expense / assign
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'reason' => [Rule::requiredIf($this->routeIs('finance.*.hold')), 'nullable', 'string', 'min:5', 'max:500'],
            'user_id' => 'nullable|integer',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['ids.required' => 'Select at least one row.', 'reason.required' => 'Write why this is on hold.'];
    }
}
