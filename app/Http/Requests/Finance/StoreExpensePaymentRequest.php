<?php

namespace App\Http\Requests\Finance;

use App\Services\Expense\ExpensePaymentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Finance → Pay Expenses: the selected expenses, or a direct payment. Money rules: ExpensePaymentService. */
class StoreExpensePaymentRequest extends FormRequest
{
    public const MODES = ['bank_transfer' => 'Bank Transfer', 'upi' => 'UPI', 'cheque' => 'Cheque', 'cash' => 'Cash'];

    public function authorize(): bool
    {
        return true; // route middleware: finance:settle / finance:pay_direct
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_mode' => ['required', Rule::in(array_keys(self::MODES))],
            'reference_number' => 'nullable|required_unless:payment_mode,cash|string|max:100',
            'remarks' => 'nullable|string|max:500',
            'idempotency_key' => 'required|string|max:64',
        ];

        return $rules + ($this->routeIs('finance.expense.direct') ? [
            'direct_user_id' => 'required|integer',
            'expense_type' => 'required|integer',
            'amount' => 'required|numeric|gt:0|max:9999999.99',
        ] : [
            'ids' => 'required|array|min:1|max:'.ExpensePaymentService::MAX_BATCH_LINES,
            'ids.*' => 'integer|distinct',
            'amounts' => 'required|array',
            'amounts.*' => 'nullable|numeric|gt:0|max:9999999.99',
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ids.required' => 'Select at least one expense to pay.',
            'payment_date.before_or_equal' => 'The payment date can\'t be in the future.',
            'reference_number.required_unless' => 'Enter the transaction reference (UTR / cheque number). Only cash can go without one.',
            'amounts.*.gt' => 'Every amount must be greater than zero.',
        ];
    }

    /** @return list<array{expense_id: int, amount: mixed}> */
    public function lines(): array
    {
        $amounts = (array) $this->validated('amounts');

        return array_map(fn ($id) => ['expense_id' => (int) $id, 'amount' => $amounts[$id] ?? 0], $this->validated('ids'));
    }
}
