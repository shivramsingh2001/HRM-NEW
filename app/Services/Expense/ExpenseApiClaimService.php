<?php

namespace App\Services\Expense;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Support\ExpenseDetails;
use Illuminate\Support\Collection;

/**
 * Multi-line claims (GRP-…) for the legacy mobile API — OPT-IN only, so the app already in
 * production sees exactly the responses it always did:
 *
 *   GET /api/view-expense?group=1 and GET /api/view-team-expense?group=1
 *       → group(): the SAME rows the endpoint already built, folded so a claim is ONE item
 *         (kind=claim, its lines under `lines`) and every other expense stays as it was (kind=single).
 *   GET /api/expense-details?id=… | ?group_id=…   → details(): the web "Expense details" drawer data.
 *
 * Reads only; nothing here changes an expense.
 */
class ExpenseApiClaimService
{
    /** Employee fields the team list carries on every row; a claim item repeats them once. */
    private const EMPLOYEE_KEYS = ['employee_id', 'employee_name', 'employee_email', 'employee_profile_image'];

    /**
     * @param  Collection<int, Expense>  $rows  the endpoint's rows, newest first
     * @return array<int, array<string, mixed>>
     */
    public function group(Collection $rows): array
    {
        $ids = $rows->pluck('id')->all();
        // looked up separately so the endpoints' own select (and so the old response) stays untouched
        $groupOf = $ids ? Expense::whereIn('id', $ids)->whereNotNull('expense_group_id')->pluck('expense_group_id', 'id') : collect();
        $groups = ExpenseGroup::whereIn('id', $groupOf->unique()->values())->get()->keyBy('id');

        $items = [];
        $slot = [];         // claim id => position in $items (a claim sits where its newest line was)
        foreach ($rows as $row) {
            $line = $row->toArray();
            $groupId = $groupOf[$row->id] ?? null;
            $group = $groupId ? $groups->get($groupId) : null;
            if (! $group) {
                $items[] = ['kind' => 'single'] + $line;
                continue;
            }
            if (! isset($slot[$group->id])) {
                $slot[$group->id] = count($items);
                $items[] = ['group' => $group, 'lines' => []];
            }
            $items[$slot[$group->id]]['lines'][] = $line;
        }

        return array_map(fn ($item) => isset($item['group']) ? $this->claim($item['group'], $item['lines']) : $item, $items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines  the claim's rows from the list (newest first)
     * @return array<string, mixed>
     */
    private function claim(ExpenseGroup $group, array $lines): array
    {
        $lines = collect($lines)->sortBy('id')->values();      // in the order they were entered
        $status = ExpenseGroup::statusFrom($lines->map(fn ($l) => $l['withdrawn_at'] ?? null ? Expense::STATUS_CANCELLED : $l['status']));
        $dates = $lines->pluck('date')->filter()->map(fn ($d) => substr((string) $d, 0, 10))->sort()->values();
        $first = $lines->first();

        $item = [
            'kind' => 'claim',
            'id' => null,
            'group_id' => (int) $group->id,
            'group_number' => $group->group_number,
            'requirement_type' => $group->requirement_type,
            'project_name' => $first['project_name'] ?? null,
            'description' => $group->description,
            'items_count' => $lines->count(),
            'total_amount' => number_format((float) $lines->sum(fn ($l) => (float) $l['amount']), 2, '.', ''),
            'date_from' => $dates->first(),
            'date_to' => $dates->last(),
            'status' => $status,
            'status_label' => ExpenseGroup::STATUS_LABELS[$status] ?? ucfirst($status),
            'expense_types' => $lines->pluck('expense_type')->filter()->unique()->values()->all(),
            'pending_ids' => $lines->filter(fn ($l) => $l['status'] === Expense::STATUS_PENDING && empty($l['withdrawn_at']))
                ->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'created_at' => $group->created_at?->toISOString(),
        ];
        foreach (self::EMPLOYEE_KEYS as $key) {
            if (array_key_exists($key, $first)) {
                $item[$key] = $first[$key];
            }
        }

        return $item + ['lines' => $lines->all()];
    }

    /**
     * One expense or one claim, as the web details drawer shows it (ExpenseDetails), plus the raw
     * values an app needs to act on it (ids, status keys, plain amounts and dates).
     *
     * @return array<string, mixed>
     */
    public function details(?Expense $expense, ?ExpenseGroup $group): array
    {
        $with = ['expenseType.parent', 'attachments', 'payments',   // same relations as the web View All drawer
            'approver', 'rejector', 'possibleDuplicateOf'];

        if ($group) {
            $group->load(['user', 'project', 'expenses' => fn ($q) => $q->orderBy('id')->with($with)]);
            $data = ExpenseDetails::forClaim($group);
            $lines = $group->expenses;
            $status = $group->status();
            $data += ['group_id' => (int) $group->id, 'status_key' => $status, 'pending_ids' => ExpenseDetails::pendingIds($group)];
        } else {
            $expense->load(array_merge(['user', 'project'], $with));
            $data = ExpenseDetails::for($expense);
            $lines = collect([$expense]);
            $data += ['id' => (int) $expense->id, 'group_id' => null, 'status_key' => $expense->withdrawn_at ? 'withdrawn' : $expense->status,
                'pending_ids' => $expense->status === Expense::STATUS_PENDING && ! $expense->withdrawn_at ? [(int) $expense->id] : []];
        }

        // same order as ExpenseDetails built them
        $data['lines'] = array_map(fn (array $line, Expense $e) => $line + [
            'id' => (int) $e->id,
            'status_key' => $e->withdrawn_at ? 'withdrawn' : $e->status,
            'amount_value' => number_format((float) $e->amount, 2, '.', ''),
            'paid_value' => number_format((float) $e->paid_amount, 2, '.', ''),
            'date_value' => $e->date ? substr((string) $e->date, 0, 10) : null,
        ], $data['lines'], $lines->values()->all());

        return $data;
    }
}
