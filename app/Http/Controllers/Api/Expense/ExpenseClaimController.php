<?php

namespace App\Http\Controllers\Api\Expense;

use App\Exceptions\ExpenseException;
use App\Exceptions\InsufficientBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\DecideExpenseClaimRequest;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Services\Expense\ExpenseApiClaimService;
use App\Services\Expense\ExpenseGroupService;
use App\Services\ExpenseNotificationService;
use App\Traits\AuthorizesByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mobile API for multi-line claims (GRP-…). New endpoints only — the existing expense endpoints keep
 * their responses (the grouped list is opt-in: ?group=1 on view-expense / view-team-expense).
 * Legacy envelope: errors are HTTP 200 + success=false.
 */
class ExpenseClaimController extends Controller
{
    use AuthorizesByScope;

    public function __construct(
        private ExpenseApiClaimService $claims,
        private ExpenseGroupService $groups,
        private ExpenseNotificationService $notifications,
    ) {}

    /** GET /api/expense-details?id=… (one expense) or ?group_id=… (a whole claim). Own, or in the caller's view scope. */
    public function details(Request $request): JsonResponse
    {
        $group = $request->filled('group_id') ? ExpenseGroup::find((int) $request->group_id) : null;
        $expense = ! $group && $request->filled('id') ? Expense::find((int) $request->id) : null;
        if (! $group && ! $expense) {
            return $this->fail($request->filled('group_id') || $request->filled('id') ? 'Expense not found.' : 'Send id or group_id.');
        }

        $user = Auth::user();
        $ownerId = (int) ($group ? $group->user_id : $expense->user_id);
        if ($ownerId !== (int) $user->id && ! $this->scopeCoversOwner($user, 'expenses', 'view', $ownerId)) {
            return $this->fail('You are not authorized to view this expense.');
        }

        try {
            return response()->json(['success' => true, 'message' => 'Data fetched successfully!', 'data' => $this->claims->details($expense, $group)]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'An error occurred. Please try again later.'], 500);
        }
    }

    /** POST /api/team/expense-claim-decide — Approve all / Reject all (the web's expense.group.decide). */
    public function decide(DecideExpenseClaimRequest $request): JsonResponse
    {
        $user = Auth::user();
        $group = ExpenseGroup::find((int) $request->group_id);
        if (! $group) {
            return $this->fail('Expense claim not found.');
        }
        if (! $this->scopeCoversOwner($user, 'expenses', 'approve', (int) $group->user_id)) {
            return $this->fail(\App\Support\SelfApproval::blocks($user, (int) $group->user_id) ? \App\Support\SelfApproval::MESSAGE : 'You are not authorized to decide this claim.');
        }

        try {
            $result = $this->groups->decide((int) $group->id, $user, (string) $request->status, $request->remarks, $request->boolean('cover_shortfall'));
        } catch (InsufficientBalanceException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()] + $e->toPayload(), 200);
        } catch (ExpenseException $e) {
            return $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'An error occurred. Please try again later.'], 500);
        }

        $approved = $request->status === Expense::STATUS_APPROVED;
        $count = count($result['expenses']);
        try {
            $this->notifications->notifyGroupDecided($group, $approved ? 'approved' : 'rejected', $count, $request->remarks);
        } catch (\Throwable $e) {
            report($e);     // a notification never undoes the decision
        }
        $fresh = $group->fresh('expenses');

        return response()->json([
            'success' => true,
            'message' => "Claim {$group->group_number}: {$count} ".($count === 1 ? 'expense' : 'expenses').' '.($approved ? 'approved' : 'rejected').'.'
                .($result['warnings'] ? ' Note: '.implode(' ', $result['warnings']) : ''),
            'data' => [
                'group_id' => (int) $group->id,
                'status' => $fresh->status(),
                'decided_ids' => array_map(fn (Expense $e) => (int) $e->id, $result['expenses']),
                'pending_ids' => \App\Support\ExpenseDetails::pendingIds($fresh),
            ],
        ]);
    }

    private function fail(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 200);
    }
}
