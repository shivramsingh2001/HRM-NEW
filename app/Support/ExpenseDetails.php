<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Expense\ExpenseAttachmentService;

/**
 * Everything the "Expense details" drawer of Team Expenses (view-all) shows, as a plain array
 * that a row's eye button carries (data-details, JSON) — one shape for both:
 *   - a single expense:            for($expense)
 *   - a multi-line claim (GRP-…):  forClaim($group) — header + totals + every line of the claim.
 *
 * Built from what the list eager-loads (see ExpenseController::view_all: user, expenseType.parent,
 * project, attachments, payments, approver, rejector, possibleDuplicateOf, and group.expenses with
 * the same), so the page needs no extra request per row. Names of whoever raised a claim on behalf
 * are looked up once per page.
 */
class ExpenseDetails
{
    /** Line status → badge class (same colours as the list). */
    private const LINE_BADGE = ['complete' => 'bg-success', 'cancelled' => 'bg-danger', 'approved' => 'bg-info',
        'pending' => 'bg-warning', 'withdrawn' => 'bg-secondary'];

    /** Claim status (ExpenseGroup::status()) → badge class (same as the claim row). */
    public const CLAIM_BADGE = ['pending' => 'bg-warning', 'approved' => 'bg-info', 'rejected' => 'bg-danger',
        'partly_approved' => 'bg-primary', 'partly_rejected' => 'bg-secondary'];

    /** @var array<int, string> */
    private static array $names = [];

    /** @return array<string, mixed> */
    public static function for(Expense $e): array
    {
        $line = self::line($e);

        return [
            'kind' => 'single',
            'code' => $line['number'],
            'status' => $line['status'],
            'status_class' => $line['status_class'],
            'employee' => self::employee($e->user_name ?? $e->user->name ?? null, $e->employee_id ?? $e->user->employee_id ?? null, $e->user_email ?? $e->user->email ?? null),
            'requirement' => self::requirement((string) $e->requirement_type),
            'project' => $e->project->name ?? null,
            'date' => $line['date'],
            'submitted_at' => $e->created_at?->format('d M Y, h:i A'),
            'raised_by' => self::raisedBy($e->created_by, $e->user_id),
            'description' => $e->description,
            'totals' => self::totals([$e]),
            'lines' => [$line],
        ];
    }

    /**
     * A whole multi-line claim. Needs group.expenses (with the relations above), group.user and
     * group.project loaded.
     *
     * @return array<string, mixed>
     */
    public static function forClaim(ExpenseGroup $group): array
    {
        $lines = $group->expenses;
        $status = $group->status();
        $dates = $lines->pluck('date')->filter()->map(fn ($d) => strtotime((string) $d))->sort()->values();
        $first = $dates->first();
        $last = $dates->last();

        return [
            'kind' => 'claim',
            'code' => (string) $group->group_number,
            'status' => ExpenseGroup::STATUS_LABELS[$status] ?? ucfirst($status),
            'status_class' => self::CLAIM_BADGE[$status] ?? 'bg-secondary',
            'employee' => self::employee($group->user->name ?? null, $group->user->employee_id ?? null, $group->user->email ?? null),
            'requirement' => self::requirement((string) $group->requirement_type),
            'project' => $group->project->name ?? null,
            'date' => $first ? date('d M Y', $first) . ($last !== $first ? ' – ' . date('d M Y', $last) : '') : null,
            'submitted_at' => $group->created_at?->format('d M Y, h:i A'),
            'raised_by' => self::raisedBy($group->created_by, $group->user_id),
            'description' => $group->description,
            'totals' => self::totals($lines->all()),
            'lines' => $lines->map(fn (Expense $e) => self::line($e))->values()->all(),
        ];
    }

    /**
     * IDs of a claim's lines still waiting for a decision (bulk select / Approve all).
     *
     * @return array<int, int>
     */
    public static function pendingIds(ExpenseGroup $group): array
    {
        return $group->expenses->where('status', Expense::STATUS_PENDING)->whereNull('withdrawn_at')
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @return array<string, mixed> one expense, as a card in the drawer */
    private static function line(Expense $e): array
    {
        $key = $e->withdrawn_at ? 'withdrawn' : (string) $e->status;
        $flags = [];
        if ($e->possible_duplicate_of) {
            $flags[] = ['text' => 'Possible duplicate of ' . ($e->possibleDuplicateOf->expense_number ?? 'an earlier claim'), 'cls' => 'bg-warning text-dark'];
        }
        if ($e->parent_expense_id) {
            $flags[] = ['text' => 'Split from a settlement', 'cls' => 'bg-light text-dark'];
        }
        if ($e->payout_channel === 'payroll') {
            $flags[] = ['text' => 'Via payroll ' . $e->payroll_target_month, 'cls' => 'bg-info'];
        }

        // Loaded by the Team Expenses page only, so the mobile API answer stays as it was.
        if ($e->relationLoaded('financeReview') && $e->financeReview) {
            $flags[] = ['text' => 'Finance: ' . $e->financeReview->statusText(), 'cls' => 'bg-light text-dark'];
        }

        return [
            'number' => $e->expense_number ?: 'NA',
            'status' => $e->withdrawn_at ? 'Withdrawn' : ucfirst((string) $e->status),
            'status_class' => self::LINE_BADGE[$key],
            'type' => $e->typeLabel(),
            'km' => $e->unitSummary(),
            'date' => $e->date ? date('d M Y', strtotime((string) $e->date)) : null,
            'amount' => self::money((float) $e->amount),
            'paid' => (float) $e->paid_amount > 0 ? self::money((float) $e->paid_amount) : null,
            'description' => $e->description,
            'flags' => $flags,
            'approved' => $e->approved_at ? trim(($e->approver->name ?? '') . ' · ' . $e->approved_at->format('d M Y, h:i A'), ' ·') : null,
            'approval_remarks' => $e->approval_remarks,
            'rejected' => $e->rejected_at ? trim(($e->rejector->name ?? '') . ' · ' . $e->rejected_at->format('d M Y, h:i A'), ' ·') : null,
            'rejection_reason' => $e->rejection_reason,
            'withdrawn_reason' => $e->withdrawn_at ? ($e->withdrawn_reason ?: 'Withdrawn by the employee') : null,
            'payments' => $e->payments->map(fn (ExpensePayment $p) => [
                'date' => date('d M Y', strtotime((string) $p->payment_date)),
                'amount' => self::money((float) $p->amount),
                'mode' => $p->payment_mode ? ucwords(str_replace('_', ' ', (string) $p->payment_mode)) : null,
                'reference' => $p->reference_number,
            ])->values()->all(),
            'receipts' => array_values(array_map(fn ($r) => [
                'url' => $r['url'] ?? null,
                'name' => $r['name'] ?? 'Receipt',
                'is_image' => (bool) ($r['is_image'] ?? false),
            ], (array) ($e->receipt_list ?? app(ExpenseAttachmentService::class)->receipts($e)))),
        ];
    }

    /**
     * Claimed / paid / still to pay over the lines that count (rejected and withdrawn ones don't).
     *
     * @param  array<int, Expense>  $lines
     * @return array<string, mixed>
     */
    private static function totals(array $lines): array
    {
        $claimed = $paid = $counted = 0;
        foreach ($lines as $e) {
            $claimed += Money::toCents($e->amount);
            if ($e->status === Expense::STATUS_CANCELLED || $e->withdrawn_at) {
                continue;
            }
            $counted += Money::toCents($e->amount);
            $paid += Money::toCents($e->paid_amount ?? 0);
        }

        return [
            'count' => count($lines),
            'claimed' => self::money(Money::fromCents($claimed)),
            'paid' => self::money(Money::fromCents($paid)),
            'balance' => self::money(Money::fromCents(max(0, $counted - $paid))),
        ];
    }

    /** @return array<string, string|null> */
    private static function employee(?string $name, ?string $code, ?string $email): array
    {
        $name = trim((string) $name) ?: 'N/A';

        return ['name' => $name, 'code' => $code, 'email' => $email, 'initials' => strtoupper(substr($name, 0, 2))];
    }

    private static function requirement(string $type): string
    {
        return ['advance' => 'Advance', 'settlement' => 'Settlement', 'reimbursement' => 'Reimbursement'][$type] ?? ucfirst($type);
    }

    private static function raisedBy(?int $createdBy, ?int $ownerId): ?string
    {
        if (! $createdBy || $createdBy === (int) $ownerId) {
            return null;
        }

        return self::$names[$createdBy] ??= (string) (User::withoutGlobalScopes()->whereKey($createdBy)->value('name') ?? 'Admin');
    }

    private static function money(float $amount): string
    {
        return '₹' . number_format($amount, 2);
    }
}
