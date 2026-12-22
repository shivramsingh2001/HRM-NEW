<?php

namespace App\Http\Controllers\Expense;

use App\Exceptions\ExpenseException;
use App\Exceptions\InsufficientBalanceException;
use App\Http\Controllers\Concerns\RaisesOnBehalf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\DecideExpenseRequest;
use App\Http\Requests\Expense\StoreExpenseGroupRequest;
use App\Models\Expense;
use App\Models\ExpenseGroup;
use App\Services\Expense\ExpenseGroupService;
use App\Services\ExpenseNotificationService;
use App\Traits\AuthorizesByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Expense claims with several lines (the "Add Expense" drawer). Each line becomes its own
 * expense, linked by one claim number (GRP-…); see ExpenseGroupService.
 */
class ExpenseGroupController extends Controller
{
    use AuthorizesByScope;
    use RaisesOnBehalf;

    public function __construct(
        private ExpenseGroupService $groups,
        private ExpenseNotificationService $notifications,
    ) {
    }

    /** The employee's own claim — saved pending. */
    public function store(StoreExpenseGroupRequest $request): JsonResponse
    {
        try {
            $group = $this->groups->submit(Auth::user(), $request->shared(), $request->items());
        } catch (ExpenseException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->httpStatus());
        } catch (\Throwable $e) {
            return $this->failure($e);
        }

        $this->notify(fn () => $this->notifications->notifyGroupSubmitted($group));

        return response()->json([
            'success' => true,
            'message' => "Claim {$group->group_number} submitted: {$group->items_count} "
                . ($group->items_count === 1 ? 'expense' : 'expenses') . ', total ₹' . number_format((float) $group->total_amount, 2) . '.',
            'group_number' => $group->group_number,
        ]);
    }

    /** Admin / HR raises a claim for an employee — every line saved approved. */
    public function storeOnBehalf(StoreExpenseGroupRequest $request): JsonResponse
    {
        $employee = $this->onBehalfEmployee($request);

        try {
            $result = $this->groups->submitOnBehalf(Auth::user(), $employee, $request->shared(), $request->items(),
                $request->boolean('cover_shortfall'));
        } catch (InsufficientBalanceException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()] + $e->toPayload(), $e->httpStatus());
        } catch (ExpenseException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->httpStatus());
        } catch (\Throwable $e) {
            return $this->failure($e);
        }

        $group = $result['group'];
        $this->notify(fn () => $this->notifications->notifyGroupDecided($group, 'approved', count($result['expenses']), 'Raised by ' . Auth::user()->name));

        return response()->json([
            'success' => true,
            'message' => "Claim {$group->group_number} recorded and approved for {$employee->name}: {$group->items_count} "
                . ($group->items_count === 1 ? 'expense' : 'expenses') . ', total ₹' . number_format((float) $group->total_amount, 2) . '.'
                . ($result['warnings'] ? ' Note: ' . implode(' ', $result['warnings']) : ''),
            'group_number' => $group->group_number,
        ]);
    }

    /**
     * Approve all / Reject all — every line of the claim that is still pending. Lines can still be
     * decided one by one through expense.update-status.
     */
    public function decide(DecideExpenseRequest $request, int $id): JsonResponse
    {
        $group = ExpenseGroup::find($id);
        if (! $group) {
            return response()->json(['success' => false, 'message' => 'Expense claim not found.'], 404);
        }
        if (! $this->scopeCoversOwner(Auth::user(), 'expenses', 'approve', (int) $group->user_id)) {
            return response()->json(['success' => false, 'message' => 'You are not authorized to decide this claim.'], 403);
        }

        try {
            $result = $this->groups->decide($id, Auth::user(), (string) $request->status, $request->remarks, $request->boolean('cover_shortfall'));
        } catch (InsufficientBalanceException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()] + $e->toPayload(), $e->httpStatus());
        } catch (ExpenseException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->httpStatus());
        } catch (\Throwable $e) {
            return $this->failure($e);
        }

        $approved = $request->status === Expense::STATUS_APPROVED;
        $count = count($result['expenses']);
        $this->notify(fn () => $this->notifications->notifyGroupDecided($group, $approved ? 'approved' : 'rejected', $count, $request->remarks));

        return response()->json([
            'success' => true,
            'message' => "Claim {$group->group_number}: {$count} " . ($count === 1 ? 'expense' : 'expenses') . ' ' . ($approved ? 'approved' : 'rejected') . '.'
                . ($result['warnings'] ? ' Note: ' . implode(' ', $result['warnings']) : ''),
            'status' => $group->fresh('expenses')->status(),
        ]);
    }

    /** Notifications never undo a saved claim. */
    private function notify(callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function failure(\Throwable $e): JsonResponse
    {
        report($e);

        return response()->json(['success' => false, 'message' => 'Something went wrong. Please try again or contact support.'], 500);
    }
}
