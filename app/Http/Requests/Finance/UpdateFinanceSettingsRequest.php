<?php

namespace App\Http\Requests\Finance;

use App\Models\Tenant;
use App\Services\Finance\FinanceSettings;
use Illuminate\Foundation\Http\FormRequest;

/** Finance settings. A start month already saved may be kept; a new one can't be in the past. */
class UpdateFinanceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: finance:settings
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'start_month' => ['nullable', 'date_format:Y-m', function ($attribute, $value, $fail) {
                $saved = app(FinanceSettings::class)->for(Tenant::find($this->user()->tenant_id))['start_month'];
                if ($value !== $saved && $value < now()->format('Y-m')) {
                    $fail('The start month can\'t be in the past.');
                }
            }],
            'allow_same_person' => 'nullable|boolean',
        ];
    }
}
