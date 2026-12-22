<?php

namespace App\Http\Requests\Expense;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Mobile API: Approve all / Reject all on a multi-line claim (POST /api/team/expense-claim-decide).
 * Legacy envelope: a validation error is HTTP 200 + success=false, like the other mobile expense calls.
 */
class DecideExpenseClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'group_id' => 'required|integer|min:1',
            'status' => 'required|in:approved,cancelled',
            'remarks' => 'nullable|string|max:500',
            'cover_shortfall' => 'nullable|boolean',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
        ], 200));
    }
}
