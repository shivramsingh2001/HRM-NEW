<?php

namespace App\Support;

use App\Models\Expense;
use Illuminate\Support\Collection;

/**
 * Expense lists (My Expenses, View All): keep the lines of one multi-line claim (GRP-…) next to
 * each other on the page, at the position of the claim's first line in the list's own order, so
 * the claim row can sit right above them. Single expenses keep their place.
 *
 * Sets on every line of a claim:
 *   claim_first  true on the first line shown on this page (the claim row is printed above it)
 *   claim_pos    "2 of 3" — its position in the whole claim (by id = the order it was entered)
 *
 * Needs `group.expenses:id,expense_group_id,status` eager-loaded (one query per list).
 */
class ExpenseClaimRows
{
    /**
     * @param  Collection<int, Expense>  $expenses  one page, in the list's order
     * @return Collection<int, Expense>
     */
    public static function order(Collection $expenses): Collection
    {
        $byGroup = $expenses->filter(fn (Expense $e): bool => (bool) $e->expense_group_id)->groupBy('expense_group_id');
        $placed = [];
        $out = collect();

        foreach ($expenses as $expense) {
            $gid = $expense->expense_group_id;
            if (! $gid) {
                $out->push($expense);
                continue;
            }
            if (isset($placed[$gid])) {
                continue;
            }
            $placed[$gid] = true;

            $lines = $byGroup[$gid]->sortBy('id')->values();
            /** @var \App\Models\ExpenseGroup|null $group */
            $group = $expense->group;
            $allIds = $group
                ? $group->expenses->sortBy('id')->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                : $lines->pluck('id')->all();

            foreach ($lines as $i => $line) {
                $pos = array_search((int) $line->id, $allIds, true);
                $line->setAttribute('claim_first', $i === 0);
                $line->setAttribute('claim_pos', ($pos === false ? $i + 1 : $pos + 1) . ' of ' . count($allIds));
                $out->push($line);
            }
        }

        return $out;
    }
}
