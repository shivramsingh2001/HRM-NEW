<?php

namespace App\Http\Requests\Expense;

use App\Services\Expense\ExpenseAttachmentService;
use App\Services\Expense\ExpenseGroupService;
use App\Services\Expense\ExpensePolicyService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * A claim with several lines (web "Add Expense" drawer, both the employee's own and Admin / HR's
 * "Add expense for an employee"). Shared fields at the top, then items[n][expense_type|amount|date|files][].
 * Every line gets the same rules as StoreExpenseRequest. Errors keep the field key
 * (`items.1.amount`) so the drawer can show them on the right line, and the message names the
 * line ("Expense 2 amount …"). Web only: 422 {success:false, errors}.
 */
class StoreExpenseGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Same rule as a single expense: only an advance may be dated in the future.
        $date = $this->input('requirement_type') === 'advance'
            ? ['required', 'date']
            : ['required', 'date', 'before_or_equal:today'];

        return [
            'requirement_type' => 'required|in:advance,settlement,reimbursement',
            'project_id' => 'nullable|exists:projects,id',
            'description' => 'nullable|string|max:1000',
            'cover_shortfall' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:' . ExpenseGroupService::MAX_ITEMS,
            'items.*.expense_type' => 'required|exists:expense_types,id',
            // A per-km line sends quantity (km) instead; the server prices it (ExpensePolicyService::price).
            'items.*.amount' => ['nullable', 'required_without:items.*.quantity', 'numeric', 'gt:0', 'max:9999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:' . ExpensePolicyService::MAX_QUANTITY, 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.date' => $date,
            'items.*.files' => 'nullable|array|max:' . ExpenseAttachmentService::MAX_FILES,
            'items.*.files.*' => 'file|' . ExpenseAttachmentService::rule(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one expense.',
            'items.min' => 'Add at least one expense.',
            'items.max' => 'A claim can have at most ' . ExpenseGroupService::MAX_ITEMS . ' expenses.',
            'items.*.amount.gt' => 'The :attribute must be greater than zero.',
            'items.*.amount.regex' => 'The :attribute can have at most 2 decimal places.',
            'items.*.amount.max' => 'The :attribute is too large.',
            'items.*.date.before_or_equal' => 'The :attribute cannot be in the future.',
            'items.*.files.max' => ':attribute: at most ' . ExpenseAttachmentService::MAX_FILES . ' receipts.',
            'items.*.files.*.mimes' => 'Every receipt must be a JPG, PNG or PDF file.',
            'items.*.files.*.max' => 'Each receipt may not be larger than 5 MB.',
        ];
    }

    /** "Expense 2 amount" instead of "items.1.amount". */
    public function attributes(): array
    {
        $names = [];
        foreach (array_keys((array) $this->input('items', [])) as $i) {
            if (! is_int($i) && ! ctype_digit((string) $i)) {
                continue;
            }
            $n = 'Expense ' . ((int) $i + 1);
            $names["items.$i.expense_type"] = "$n expense type";
            $names["items.$i.amount"] = "$n amount";
            $names["items.$i.date"] = "$n date";
            $names["items.$i.files"] = "$n receipts";
        }

        return $names;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $count = 0;
            foreach ((array) $this->file('items', []) as $item) {
                $count += count(array_filter((array) ($item['files'] ?? [])));
            }
            if ($count > ExpenseGroupService::MAX_RECEIPTS_TOTAL) {
                $v->errors()->add('items', 'A claim can have at most ' . ExpenseGroupService::MAX_RECEIPTS_TOTAL . ' receipts in total.');
            }
        });
    }

    /** @return array{requirement_type:string, project_id:mixed, description:?string} */
    public function shared(): array
    {
        return [
            'requirement_type' => (string) $this->validated('requirement_type'),
            'project_id' => $this->validated('project_id'),
            'description' => $this->validated('description'),
        ];
    }

    /**
     * The lines in the order entered, each with its uploaded receipts.
     *
     * @return array<int, array{expense_type:mixed, amount:mixed, date:string, receipts:array<int, \Illuminate\Http\UploadedFile>}>
     */
    public function items(): array
    {
        $files = (array) $this->file('items', []);
        $lines = [];
        foreach ((array) $this->validated('items') as $i => $item) {
            $lines[] = [
                'expense_type' => $item['expense_type'],
                'amount' => $item['amount'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'date' => (string) $item['date'],
                'receipts' => array_values(array_filter((array) ($files[$i]['files'] ?? []))),
            ];
        }

        return $lines;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
