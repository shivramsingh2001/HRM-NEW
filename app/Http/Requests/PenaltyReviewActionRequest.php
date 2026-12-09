<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Attendance → Penalty Review: decide one or many days (half-day plan Phase 5). */
class PenaltyReviewActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'in:waive,leave,keep'],
            'days' => ['required', 'array', 'min:1', 'max:500'],
            'days.*' => ['required', 'string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],   // "user_id|Y-m-d"
            'leave_type_id' => ['nullable', 'required_if:action,leave', 'integer'],
            'reason' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'days.required' => 'Tick at least one day.',
            'leave_type_id.required_if' => 'Choose the leave type to take the days from.',
        ];
    }

    /** @return list<array{user_id: int, date: string}> */
    public function days(): array
    {
        return array_map(function (string $d) {
            [$user, $date] = explode('|', $d);

            return ['user_id' => (int) $user, 'date' => $date];
        }, (array) $this->validated('days'));
    }
}
