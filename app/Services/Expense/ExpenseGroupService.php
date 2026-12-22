<?php

namespace App\Services\Expense;

use App\Exceptions\ExpenseException;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Expense claims with several lines (the "Add Expense" drawer with + Add more).
 *
 * A claim = one ExpenseGroup (GRP-000123) + one normal Expense row per line (own EXP number,
 * `expense_group_id` set). Lines share requirement type, project and description; each has its
 * own expense type, amount, date and receipts. Every line goes through ExpenseService::submit(),
 * so each one gets exactly the same checks as a single expense (category policy, monthly limit —
 * which counts the earlier lines of the same claim, as they are already inserted — duplicate flag,
 * receipts, status history, audit).
 *
 * All or nothing: one transaction for the whole claim. A failing line rolls everything back, its
 * message says which line ("Expense 2: …"), and receipts already stored for earlier lines are
 * deleted again. Approval stays per line (ExpenseService::decide), so a manager can approve or
 * reject a single line.
 */
class ExpenseGroupService
{
    public const MAX_ITEMS = 10;
    public const MAX_RECEIPTS_TOTAL = 20; // PHP's default max_file_uploads is 20 per request

    public function __construct(
        private ExpenseService $expenses,
        private ExpenseAttachmentService $attachments,
        private AuditLogger $audit,
        private ExpensePolicyService $policy,
    ) {
    }

    /**
     * Save a claim as pending (employee's own "Add Expense").
     *
     * @param  array{requirement_type:string, project_id?:mixed, description?:?string}  $shared
     * @param  array<int, array{expense_type:int|string, amount:mixed, date:string, receipts?:array<int, UploadedFile>}>  $items
     */
    public function submit(User $employee, array $shared, array $items, string $source = 'web', ?User $raisedBy = null): ExpenseGroup
    {
        $this->assertSize($items);
        $paths = [];

        try {
            // A closure, not fn (): $paths must be collected by reference.
            return DB::transaction(function () use ($employee, $shared, $items, $source, $raisedBy, &$paths) {
                return $this->saveClaim($employee, $shared, $items, $source, $raisedBy, $paths);
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($paths);

            throw $e;
        }
    }

    /**
     * The claim rows, inside the caller's transaction. $paths collects every receipt stored for
     * lines that were saved, so the caller can delete them if the transaction rolls back
     * (submit() of the failing line cleans up its own files).
     *
     * @param  string[]  $paths
     * @param-out string[]  $paths
     */
    private function saveClaim(User $employee, array $shared, array $items, string $source, ?User $raisedBy, array &$paths): ExpenseGroup
    {
        // Price every line first (per-km lines: amount = km × rate) so the claim total is right.
        $items = array_values($items);
        foreach ($items as $n => $item) {
            try {
                $items[$n] = $this->policy->price($employee, $item);
            } catch (ExpenseException $e) {
                throw new ExpenseException('Expense ' . ($n + 1) . ': ' . $e->getMessage(), $e->httpStatus());
            }
        }

        $totalCents = array_sum(array_map(fn ($i) => Money::toCents($i['amount']), $items));

        $group = ExpenseGroup::create([
            'tenant_id' => $employee->tenant_id,
            'user_id' => $employee->id,
            'created_by' => $raisedBy?->id,
            'requirement_type' => $shared['requirement_type'],
            'project_id' => $shared['project_id'] ?? null,
            'description' => $shared['description'] ?? null,
            'items_count' => count($items),
            'total_amount' => Money::fromCents($totalCents),
        ]);

        foreach ($items as $n => $item) {
            $data = [
                'expense_type' => $item['expense_type'],
                'amount' => $item['amount'],
                'quantity' => $item['quantity'] ?? null, // submit() re-prices from the category's rate
                'date' => $item['date'],
                'requirement_type' => $shared['requirement_type'],
                'project_id' => $shared['project_id'] ?? null,
                'description' => $shared['description'] ?? null,
                'expense_group_id' => $group->id,
            ];

            try {
                $expense = $this->expenses->submit($employee, $data, $item['receipts'] ?? [], $source, $raisedBy);
            } catch (InsufficientBalanceException $e) {
                throw $e;
            } catch (ExpenseException $e) {
                throw new ExpenseException('Expense '.($n + 1).': '.$e->getMessage(), $e->httpStatus());
            }
            $lineFiles = array_merge(array_filter([$expense->file]),
                ExpenseAttachment::where('expense_id', $expense->id)->pluck('file_path')->all());
            $paths = array_merge($paths, array_map('strval', $lineFiles));
        }

        $this->audit->record('tenant_user', ($raisedBy ?? $employee)->id, (int) $employee->tenant_id,
            $raisedBy ? 'expenses.group_created_on_behalf' : 'expenses.group_submitted', 'ExpenseGroup', (int) $group->id, [], [
                'group_number' => $group->group_number,
                'items' => count($items),
                'total_amount' => (string) $group->total_amount,
                'requirement_type' => $group->requirement_type,
                'source' => $source,
            ] + ($raisedBy ? ['on_behalf_of' => $employee->id, 'employee_name' => $employee->name, 'raised_by' => $raisedBy->name, 'raised_by_role' => $raisedBy->role] : []));

        return $group;
    }

    /**
     * Admin / HR raises a claim for an employee and approves every line in the same step (the
     * same writes as a normal approval, line by line). All or nothing: if any line cannot be
     * approved — e.g. the settlements together exceed the advance balance and $coverShortfall is
     * off — nothing is saved.
     *
     * @return array{group: ExpenseGroup, expenses: Expense[], messages: string[], warnings: string[]}
     */
    public function submitOnBehalf(User $actor, User $employee, array $shared, array $items, bool $coverShortfall = false): array
    {
        $this->assertSize($items);
        $paths = [];

        try {
            return DB::transaction(function () use ($actor, $employee, $shared, $items, $coverShortfall, &$paths) {
                $group = $this->saveClaim($employee, $shared, $items, 'on_behalf', $actor, $paths);
                $remarks = "Raised and approved by {$actor->name} (claim {$group->group_number})";

                $approved = [];
                $messages = [];
                $warnings = [];
                foreach ($this->lineIds($group) as $n => $id) {
                    try {
                        $result = $this->expenses->decide($id, $actor, Expense::STATUS_APPROVED, $remarks, $coverShortfall);
                    } catch (InsufficientBalanceException $e) {
                        throw $e;
                    } catch (ExpenseException $e) {
                        throw new ExpenseException('Expense '.($n + 1).': '.$e->getMessage(), $e->httpStatus());
                    }
                    $approved[] = $result['expense'];
                    $messages[] = $result['message'];
                    $warnings = array_merge($warnings, $result['warnings']);
                }

                return ['group' => $group, 'expenses' => $approved, 'messages' => $messages, 'warnings' => array_values(array_unique($warnings))];
            }, 1);
        } catch (\Throwable $e) {
            $this->deleteFiles($paths);

            throw $e;
        }
    }

    /**
     * Approve all / Reject all: every line of the claim that is STILL PENDING gets the same decision
     * and remark, through the same locked ExpenseService::decide() a single approval uses (budget,
     * advance balance, history, audit per line). Lines already decided one by one are left alone.
     * All or nothing: if one line cannot be approved (budget cap, advance balance without
     * $coverShortfall…) no line changes and the message names the line.
     *
     * Authorization (does the actor's scope cover the employee?) is the caller's job, as for decide().
     *
     * @return array{group: ExpenseGroup, expenses: Expense[], messages: string[], warnings: string[]}
     */
    public function decide(int $groupId, User $actor, string $status, ?string $remarks, bool $coverShortfall = false): array
    {
        if (! in_array($status, [Expense::STATUS_APPROVED, Expense::STATUS_CANCELLED], true)) {
            throw new ExpenseException('Unknown decision.', 422);
        }

        return DB::transaction(function () use ($groupId, $actor, $status, $remarks, $coverShortfall) {
            $group = ExpenseGroup::whereKey($groupId)->lockForUpdate()->first();
            if (! $group) {
                throw new ExpenseException('Expense claim not found.', 404);
            }

            // Lock the lines in id order (same order as every other expense lock) and keep the
            // position of each one, so an error can say "Expense 2".
            $lines = Expense::where('expense_group_id', $group->id)->orderBy('id')->lockForUpdate()->get(['id', 'status'])->values();
            $pending = $lines->filter(fn ($l) => $l->status === Expense::STATUS_PENDING);
            if ($pending->isEmpty()) {
                throw new ExpenseException('Nothing left to decide — every expense in this claim has already been processed.', 400);
            }

            $decided = [];
            $messages = [];
            $warnings = [];
            foreach ($pending as $position => $line) {
                try {
                    $result = $this->expenses->decide((int) $line->id, $actor, $status, $remarks, $coverShortfall);
                } catch (InsufficientBalanceException $e) {
                    throw $e;
                } catch (ExpenseException $e) {
                    throw new ExpenseException('Expense '.($position + 1).': '.$e->getMessage(), $e->httpStatus());
                }
                $decided[] = $result['expense'];
                $messages[] = $result['message'];
                $warnings = array_merge($warnings, $result['warnings']);
            }

            $this->audit->record('tenant_user', $actor->id, (int) $group->tenant_id,
                $status === Expense::STATUS_APPROVED ? 'expenses.group_approved' : 'expenses.group_rejected',
                'ExpenseGroup', (int) $group->id, [], [
                    'group_number' => $group->group_number,
                    'lines' => array_map(fn (Expense $e) => (int) $e->id, $decided),
                    'skipped_already_decided' => $lines->count() - count($decided),
                    'remarks' => $remarks,
                ]);

            return ['group' => $group, 'expenses' => $decided, 'messages' => $messages, 'warnings' => array_values(array_unique($warnings))];
        }, 3);
    }

    /** @return int[] the claim's lines, in the order they were entered */
    public function lineIds(ExpenseGroup $group): array
    {
        return Expense::where('expense_group_id', $group->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertSize(array $items): void
    {
        if ($items === []) {
            throw new ExpenseException('Add at least one expense.', 422);
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new ExpenseException('A claim can have at most '.self::MAX_ITEMS.' expenses.', 422);
        }
        $receipts = array_sum(array_map(fn ($i) => count($i['receipts'] ?? []), $items));
        if ($receipts > self::MAX_RECEIPTS_TOTAL) {
            throw new ExpenseException('A claim can have at most '.self::MAX_RECEIPTS_TOTAL.' receipts in total.', 422);
        }
    }

    /** @param  string[]  $paths  receipts of rolled-back lines */
    private function deleteFiles(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            $this->attachments->delete($path);
        }
    }
}
