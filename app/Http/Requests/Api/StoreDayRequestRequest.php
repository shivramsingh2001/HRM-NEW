<?php

namespace App\Http\Requests\Api;

/** POST /api/user/attendance/day-requests — a late waiver or a short leave (half-day plan Phase 6). */
class StoreDayRequestRequest extends MobileApiRequest
{
    public function rules(): array
    {
        return [
            'kind' => 'required|in:late_waiver,short_leave',
            'date' => 'required|date_format:Y-m-d',
            'side' => 'required_if:kind,short_leave|nullable|in:late,early',
            'minutes' => 'required_if:kind,short_leave|nullable|integer|min:15|max:480',
            'reason' => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'kind.in' => 'kind must be late_waiver or short_leave.',
            'side.required_if' => 'side (late or early) is required for a short leave.',
            'minutes.required_if' => 'minutes is required for a short leave.',
        ];
    }
}
