<?php

namespace App\Http\Requests\Finance;

use App\Services\Finance\SalarySettlementService;
use App\Services\Payroll\SalaryPaymentService;
use App\Services\Storage\FileStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Finance → Pay Salaries. The reference may be common, per employee, or both; SalarySettlementService checks every line has one. */
class StoreSalarySettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: finance:settle
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => 'required|array|min:1|max:'.SalarySettlementService::MAX_LINES,
            'ids.*' => 'integer|distinct',
            'references' => 'nullable|array',
            'references.*' => 'nullable|string|max:100',
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_mode' => ['required', Rule::in(SalaryPaymentService::MODES)],
            'transaction_reference' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
            'idempotency_key' => 'required|string|max:64',
            'proof' => app(FileStorageService::class)->rules('finance_proof'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['ids.required' => 'Select at least one salary to pay.', 'payment_date.before_or_equal' => 'The payment date can\'t be in the future.'];
    }

    /** @return array<int, ?string> review id => that employee's own reference */
    public function lines(): array
    {
        $references = (array) $this->validated('references');

        return collect($this->validated('ids'))->mapWithKeys(fn ($id) => [(int) $id => $references[$id] ?? null])->all();
    }
}
