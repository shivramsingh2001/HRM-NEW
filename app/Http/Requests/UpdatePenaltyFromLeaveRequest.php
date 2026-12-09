<?php

namespace App\Http\Requests;

use App\Services\Attendance\PenaltySettlementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Company Policies → Penalty from leave card (half-day plan Phase 3). */
class UpdatePenaltyFromLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(auth()->user()->role ?? null, ['admin', 'hr'], true);
    }

    /** The card has three "1st / 2nd / 3rd choice" selects; empty ones are dropped. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'penalty_leave_order' => array_values(array_filter((array) $this->input('penalty_leave_order', []), fn ($v) => $v !== null && $v !== '')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $paidTypes = PenaltySettlementService::leaveTypeOptions((int) auth()->user()->tenant_id)->keys()->all();

        return [
            'penalty_from_leave' => ['nullable', 'boolean'],
            // Leave types to use, in order (first one with balance is used).
            'penalty_leave_order' => ['nullable', 'array', 'required_if_accepted:penalty_from_leave'],
            'penalty_leave_order.*' => ['integer', 'distinct', Rule::in($paidTypes)],
            // Phase 7: also cover plain absent days; push reminders, the last one N days before month end (0 = none).
            'auto_adjust_absent_from_leave' => ['nullable', 'boolean'],
            'penalty_notifications' => ['nullable', 'boolean'],
            'fix_reminder_days' => ['nullable', 'integer', 'min:0', 'max:15'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'penalty_leave_order.required_if_accepted' => 'Choose at least one leave type to take penalty days from.',
            'penalty_leave_order.*.in' => 'Choose paid leave types of this company.',
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null)
    {
        parent::validated($key, $default);

        $order = array_values(array_filter(array_map('intval', (array) $this->input('penalty_leave_order', []))));

        return [
            'penalty_from_leave' => $this->boolean('penalty_from_leave'),
            'penalty_leave_order' => $order ? implode(',', $order) : null,
            'auto_adjust_absent_from_leave' => $this->boolean('auto_adjust_absent_from_leave'),
            'penalty_notifications' => $this->boolean('penalty_notifications'),
            'fix_reminder_days' => (int) $this->input('fix_reminder_days', 3),
        ];
    }
}
