<?php

namespace App\Services\Expense;

use App\Exceptions\ExpenseException;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;

/**
 * The company's per-category claim rules, enforced on submit AND edit.
 *
 * Configured on the expense category (Expense Types page); every rule is optional and NULL means
 * "no rule", so a company that configures nothing sees no change:
 *   max_amount              a claim may not exceed this
 *   receipt_required_above  a receipt is mandatory when the amount is above this (0 = always)
 *   max_backdate_days       a settlement/reimbursement must be filed within N days of the expense date
 *                           (not applied to advances — an advance is a request for FUTURE money)
 *
 * Duplicate detection is a FLAG, never a block: two identical taxi fares on one day are legitimate,
 * and the mobile app has no way to "confirm anyway". Approvers see "possible duplicate" instead.
 */
class ExpensePolicyService
{
    /** Largest quantity one line may claim (e.g. 100,000 km) — a typo guard, not a business rule. */
    public const MAX_QUANTITY = 100000;

    /**
     * Works out what a claim line is worth BEFORE any other check (2026-12-21), and returns
     * $data with amount / quantity / unit_label / unit_rate set:
     *
     *  - The category must be the one to claim under: a type that has active sub-types
     *    (Travel → Car, Bike, Bus) cannot be claimed directly — pick the sub-type.
     *  - 'per_unit' category (Car at ₹12/km): quantity is required and the amount is
     *    ALWAYS quantity × the category's CURRENT rate, whatever the client sent.
     *    The rate and unit are stored on the expense, so later rate changes never touch it.
     *  - 'amount' category: the typed amount is kept and the per-unit fields are cleared.
     *
     * An unknown / other-company category is left for check() to refuse.
     *
     * @throws ExpenseException
     */
    public function price(User $actor, array $data): array
    {
        $type = ExpenseType::withoutGlobalScopes()->where('tenant_id', $actor->tenant_id)->find($data['expense_type'] ?? 0);
        if (! $type) {
            return $data;
        }

        $hasSubTypes = ExpenseType::withoutGlobalScopes()->where('tenant_id', $actor->tenant_id)
            ->where('parent_id', $type->id)->where('status', 1)->exists();
        if ($hasSubTypes) {
            throw new ExpenseException("Choose a sub type of {$type->name}.", 422);
        }

        if (! $type->isPerUnit()) {
            if (! is_numeric($data['amount'] ?? null) || (float) $data['amount'] <= 0) {
                throw new ExpenseException("Enter the amount for {$type->name}.", 422);
            }

            return array_merge($data, ['quantity' => null, 'unit_label' => null, 'unit_rate' => null]);
        }

        $unit = $type->unit();
        $rateCents = $type->rate_per_unit !== null ? Money::toCents($type->rate_per_unit) : 0;
        if ($rateCents <= 0) {
            throw new ExpenseException("The rate per {$unit} for {$type->name} is not set. Ask HR to set it under Expense Types.", 422);
        }

        $quantity = $data['quantity'] ?? null;
        if (! is_numeric($quantity) || (float) $quantity <= 0) {
            throw new ExpenseException("Enter the {$unit} for {$type->name}.", 422);
        }
        $quantity = round((float) $quantity, 2);
        if ($quantity > self::MAX_QUANTITY) {
            throw new ExpenseException("The {$unit} for {$type->name} is too large.", 422);
        }

        // Integer paise: quantity has 2 decimals, so work in hundredths and round once.
        $amountCents = (int) round(((int) round($quantity * 100)) * $rateCents / 100);
        if ($amountCents <= 0) {
            throw new ExpenseException("The amount for {$type->name} works out to zero.", 422);
        }

        return array_merge($data, [
            'amount' => Money::fromCents($amountCents),
            'quantity' => number_format($quantity, 2, '.', ''),
            'unit_label' => $unit,
            'unit_rate' => Money::fromCents($rateCents),
        ]);
    }

    /**
     * @param  array{expense_type:mixed, amount:mixed, date:string, requirement_type:string}  $data
     * @param  int  $receiptCount  receipts the claim will have AFTER this operation
     *
     * @throws ExpenseException
     */
    public function check(User $actor, array $data, int $receiptCount): ExpenseType
    {
        // Tenant-scoped lookup: a bare `exists:expense_types,id` accepted another company's category.
        $type = ExpenseType::withoutGlobalScopes()->where('tenant_id', $actor->tenant_id)->find($data['expense_type'] ?? 0);

        if (! $type) {
            throw new ExpenseException('The selected expense category does not exist.', 422);
        }
        if ((int) $type->status !== 1) {
            throw new ExpenseException("The expense category '{$type->name}' is no longer active.", 422);
        }

        $cents = Money::toCents($data['amount'] ?? 0);

        if ($type->max_amount !== null && $cents > Money::toCents($type->max_amount)) {
            throw new ExpenseException(
                "The limit for {$type->name} claims is ₹" . Money::format(Money::toCents($type->max_amount)) . ' per claim.', 422
            );
        }

        if ($type->receipt_required_above !== null && $cents > Money::toCents($type->receipt_required_above) && $receiptCount < 1) {
            $above = Money::toCents($type->receipt_required_above);
            throw new ExpenseException(
                $above > 0
                    ? "A receipt is required for {$type->name} claims above ₹" . Money::format($above) . '.'
                    : "A receipt is required for {$type->name} claims.",
                422
            );
        }

        if ($type->max_backdate_days !== null && ($data['requirement_type'] ?? null) !== Expense::TYPE_ADVANCE) {
            $incurred = Carbon::parse($data['date'])->startOfDay();
            $age = (int) $incurred->diffInDays(today(), false);

            if ($age > (int) $type->max_backdate_days) {
                throw new ExpenseException(
                    "{$type->name} claims must be filed within {$type->max_backdate_days} day(s) of the expense date "
                    . "(this one is {$age} day(s) old).",
                    422
                );
            }
        }

        return $type;
    }

    /** Id of an earlier claim by the same person with the same category, type, amount and date — or null. */
    public function findDuplicate(User $actor, array $data, ?int $ignoreId = null): ?int
    {
        $query = Expense::where('user_id', $actor->id)
            ->where('expense_type', $data['expense_type'])
            ->where('requirement_type', $data['requirement_type'])
            ->whereDate('date', Carbon::parse($data['date'])->toDateString())
            ->whereRaw('ROUND(amount * 100) = ?', [Money::toCents($data['amount'])])
            ->where('status', '!=', Expense::STATUS_CANCELLED);

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->orderBy('id')->value('id');
    }
}
