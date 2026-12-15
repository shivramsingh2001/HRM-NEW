<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Settings → Daily Summary Email form (tenants.settings['daily_summary_email']). */
class UpdateDailySummaryEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(auth()->user()->role ?? null, ['admin', 'hr'], true);
    }

    /** The textarea "one email per line or comma" becomes a clean, de-duplicated list. */
    protected function prepareForValidation(): void
    {
        $raw = (string) $this->input('extra_recipients_text', '');
        $emails = array_values(array_unique(array_filter(array_map(
            fn ($e) => strtolower(trim($e)),
            preg_split('/[\s,;]+/', $raw) ?: [],
        ))));

        $this->merge([
            'extra_recipients' => $emails,
            'enabled' => $this->boolean('enabled'),
            'include_admin_hr' => $this->boolean('include_admin_hr'),
            'include_absent_list' => $this->boolean('include_absent_list'),
            'include_exceptions' => $this->boolean('include_exceptions'),
            'include_branches' => $this->boolean('include_branches'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enabled' => ['boolean'],
            'send_time' => ['required', 'date_format:H:i'],
            'extra_recipients' => ['array', 'max:'.(int) config('daily_summary_email.max_extra_recipients', 10)],
            'extra_recipients.*' => ['email:rfc', 'max:190'],
            'include_admin_hr' => ['boolean'],
            'include_absent_list' => ['boolean'],
            'include_exceptions' => ['boolean'],
            'include_branches' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'extra_recipients.max' => 'Add at most :max extra recipients.',
            'extra_recipients.*.email' => '":input" is not a valid email address.',
        ];
    }
}
