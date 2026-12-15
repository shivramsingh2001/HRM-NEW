<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreviewDailySummaryEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is role:admin,hr
    }

    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
