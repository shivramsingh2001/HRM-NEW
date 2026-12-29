<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Services\Company\GroupCompanies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add / edit a group company. Of the main company only the registration numbers can change here. */
class SaveGroupCompanyRequest extends FormRequest
{
    private const CODES = ['gstnumber', 'pannumber', ...GroupCompanies::NUMBERS];

    /** Route middleware (feature:group_companies + role:admin) already decides who may get here. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (self::CODES as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => strtoupper(preg_replace('/\s+/', '', (string) $this->input($field)))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $company = $this->route('id') ? Company::findOrFail($this->route('id')) : null;
        $numbers = [
            'tan_number' => ['nullable', 'regex:/^[A-Z]{4}[0-9]{5}[A-Z]$/'],
            'pf_number' => ['nullable', 'string', 'max:50'],
            'esi_number' => ['nullable', 'string', 'max:50'],
            'pt_number' => ['nullable', 'string', 'max:50'],
            'lin_number' => ['nullable', 'string', 'max:50'],
        ];
        if ($company?->isdefault) {
            return $numbers;
        }
        $tenant = app('current_tenant');

        return $numbers + [
            'name' => ['required', 'string', 'max:255', Rule::notIn([$tenant->company_name]),
                Rule::unique('companies', 'name')->where('tenant_id', $tenant->id)->ignore($company?->id)],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['required', Rule::in(array_keys(GroupCompanies::states()))],
            'pincode' => ['nullable', 'digits:6'],
            'gstnumber' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]{3}$/'],
            'pannumber' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'logo' => file_storage()->rules('tenant_logo'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'A company with this name already exists.',
            'name.not_in' => 'This is the name of the main company.',
            'state.required' => 'Choose a state.',
            'state.in' => 'Choose a state from the list.',
            'gstnumber.regex' => 'A GST number looks like 09ABCDE1234F1Z5.',
            'pannumber.regex' => 'A PAN looks like ABCDE1234F.',
            'tan_number.regex' => 'A TAN looks like ABCD12345E.',
            'pincode.digits' => 'The PIN code has 6 digits.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'company name', 'pf_number' => 'PF number', 'esi_number' => 'ESI number', 'pt_number' => 'PT number', 'lin_number' => 'LIN'];
    }
}
