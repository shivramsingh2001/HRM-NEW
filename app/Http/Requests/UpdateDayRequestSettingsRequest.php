<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Company Policies → Late waiver & short leave card (half-day plan Phase 6). */
class UpdateDayRequestSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(auth()->user()->role ?? null, ['admin', 'hr'], true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'late_waiver_enabled' => ['nullable', 'boolean'],
            'late_waiver_monthly_cap' => ['required', 'integer', 'min:1', 'max:31'],
            'short_leave_enabled' => ['nullable', 'boolean'],
            'short_leave_minutes' => ['required', 'integer', 'min:15', 'max:480'],
            'short_leave_monthly_count' => ['required', 'integer', 'min:1', 'max:31'],
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        $data['late_waiver_enabled'] = $this->boolean('late_waiver_enabled');
        $data['short_leave_enabled'] = $this->boolean('short_leave_enabled');

        return $data;
    }
}
