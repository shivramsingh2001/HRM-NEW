<?php

namespace App\Http\Requests\Company;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Group Companies → HR Access: `access[HR user id][] = company id`; no company = all companies. */
class SaveHrAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'users' => ['required', 'array'],
            'users.*' => ['bail', 'integer', Rule::in(User::where('role', 'hr')->pluck('id'))],
            'access' => ['nullable', 'array'],
            'access.*' => ['array'],
            'access.*.*' => ['bail', 'integer', Rule::exists('companies', 'id')->where('tenant_id', $this->user()->tenant_id)],
        ];
    }

    public function messages(): array
    {
        return ['users.*.in' => 'One of the users is not HR any more. Reload the page.', 'access.*.*.exists' => 'Choose companies from the list.'];
    }
}
