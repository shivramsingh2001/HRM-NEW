<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ReviewActionRequest;
use App\Models\FinanceReview;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinanceException;
use App\Services\Finance\FinanceReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Verify / hold / release / assign, the same for Salary Check and Expense Check. Rules: FinanceReviewService. */
abstract class FinanceReviewController extends Controller
{
    protected const FILTERS = ['search', 'month', 'status', 'assigned_to'];

    public function __construct(protected FinanceReviewService $reviews, protected FinanceAccess $access)
    {
    }

    public function verify(ReviewActionRequest $request): JsonResponse
    {
        return $this->answer($this->reviews->verify($request->validated('ids'), Auth::user()), 'verified');
    }

    public function hold(ReviewActionRequest $request): JsonResponse
    {
        return $this->answer($this->reviews->hold($request->validated('ids'), $request->validated('reason'), Auth::user()), 'put on hold');
    }

    public function release(ReviewActionRequest $request): JsonResponse
    {
        return $this->answer($this->reviews->release($request->validated('ids'), Auth::user()), 'sent back to review');
    }

    public function assign(ReviewActionRequest $request): JsonResponse
    {
        try {
            $result = $this->reviews->assign($request->validated('ids'), $request->filled('user_id') ? (int) $request->validated('user_id') : null, Auth::user());
        } catch (FinanceException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return $this->answer($result, 'assigned');
    }

    protected function find($id): FinanceReview
    {
        return $this->reviews->visibleTo(Auth::user())->findOrFail($id);
    }

    /** @param array{done: int, skipped: list<string>} $result */
    private function answer(array $result, string $verb): JsonResponse
    {
        $skipped = count($result['skipped']);
        $message = $result['done'].' '.Str::plural($this->reviews->noun(), $result['done']).' '.$verb.'.';
        if ($skipped) {
            $message .= ' '.$skipped.' not changed: '.implode(', ', array_slice($result['skipped'], 0, 5)).($skipped > 5 ? ' and '.($skipped - 5).' more' : '').'.';
        }

        return response()->json(['status' => $result['done'] > 0, 'message' => $message], $result['done'] > 0 ? 200 : 422);
    }
}
