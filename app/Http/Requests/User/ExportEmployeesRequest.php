<?php

namespace App\Http\Requests\User;

use App\Services\User\EmployeeListQuery;
use Illuminate\Foundation\Http\FormRequest;

/** Employee page → download. The route limits who may export; the full file is for admin + HR. */
class ExportEmployeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->input('format') !== 'full' || in_array($this->user()?->role, ['admin', 'hr'], true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_fill_keys(EmployeeListQuery::FILTERS, ['nullable', 'string', 'max:255']) + [
            'format' => ['required', 'in:list,full'],
            'private' => ['nullable', 'boolean'],
            // "12,15,18": one field, because PHP drops form fields after the first 1,000
            'user_ids' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/', 'max:100000'],
        ];
    }

    /** @return list<int> the ticked employees; empty = everyone matching the filters */
    public function selected(): array
    {
        return array_map('intval', array_filter(explode(',', (string) $this->validated('user_ids'))));
    }
}
