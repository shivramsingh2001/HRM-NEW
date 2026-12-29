<?php

namespace App\Http\Requests\Payroll;

use App\Services\Payroll\SalaryPaymentService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Change one payslip's status, or many (`ids[]`, bulk-update route). Paid needs date + mode, and a reference unless cash. */
class UpdatePayrollStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: permission:payroll,edit
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $paid = $this->input('payment_status') === 'paid';
        $needsReference = $paid && ! in_array($this->input('payment_mode'), SalaryPaymentService::MODES_WITHOUT_REFERENCE, true);

        return [
            'ids' => [Rule::requiredIf($this->routeIs('monthly-payrolls.bulk-update')), 'array', 'min:1'],
            'ids.*' => 'integer',
            'payment_status' => 'required|in:pending,processed,paid,cancelled',
            'payment_date' => [Rule::requiredIf($paid), 'nullable', 'date'],
            'payment_mode' => [Rule::requiredIf($paid), 'nullable', Rule::in(SalaryPaymentService::MODES)],
            'transaction_reference' => [Rule::requiredIf($needsReference), 'nullable', 'string', 'max:100'],
            'remarks' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'payment_date.required' => 'Enter the payment date to mark salary as paid.',
            'payment_mode.required' => 'Choose the payment mode to mark salary as paid.',
            'transaction_reference.required' => 'Enter the transaction reference (UTR / cheque number). Only cash can be paid without one.',
        ];
    }

    /** The payroll pages show session('error'), not the error bag. */
    protected function failedValidation(Validator $validator): void
    {
        if (! $this->expectsJson()) {
            $this->session()->flash('error', $validator->errors()->first());
        }

        parent::failedValidation($validator);
    }
}
