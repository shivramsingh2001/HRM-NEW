<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** "Send test email" on Settings → Daily Summary Email — one address, default the signed-in user's. */
class SendTestDailySummaryEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(auth()->user()->role ?? null, ['admin', 'hr'], true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'test_email' => ['required', 'email:rfc', 'max:190'],
        ];
    }
}
