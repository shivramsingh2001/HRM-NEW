<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ApprovalDecisionRequest;
use App\Http\Requests\Api\StoreDayRequestRequest;
use App\Models\AttendanceDayRequest;
use App\Services\Attendance\DayFixService;
use App\Services\Attendance\DayRequestService;
use App\Services\RbacService;
use App\Support\SelfApproval;
use App\Traits\AuthorizesByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mobile API (legacy /api, JWT) — half-day plan Phases 4 & 6.
 *  - day-fix-options: why a day lost pay and what the employee can do
 *    (DayFixService; the app opens the existing leave / regularization /
 *    comp-off screens prefilled);
 *  - day-requests: late waiver and short leave, the comp-off pattern
 *    (DayRequestService). Envelope { success, message, data }; a refused
 *    request is 422 with the reason in `message`. New endpoints only.
 */
class DayFixController extends Controller
{
    use AuthorizesByScope;

    public function __construct(private DayRequestService $requests) {}

    public function options(Request $request, DayFixService $fix): JsonResponse
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);

        return $this->ok('Day fix options', $fix->options(Auth::user(), $data['date']));
    }

    /** My requests and the rules for the month of ?date= (default this month). */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();

        return $this->ok('Late waiver & short leave', [
            'rules' => $this->requests->rules((int) $user->tenant_id, (int) $user->id, $this->safeDate($request->input('date'))),
            'requests' => AttendanceDayRequest::with('decider:id,name')->where('user_id', $user->id)
                ->when($request->kind, fn ($q, $k) => $q->where('kind', $k))
                ->orderByDesc('date')->limit(100)->get()->map(fn (AttendanceDayRequest $r) => $r->toApi())->all(),
        ]);
    }

    public function store(StoreDayRequestRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $row = $this->requests->request(Auth::user(), $data['kind'], $data['date'], $data['side'] ?? null,
                isset($data['minutes']) ? (int) $data['minutes'] : null, $data['reason'] ?? null);
        } catch (\RuntimeException $e) {
            return $this->refused($e->getMessage());
        }

        return $this->ok(AttendanceDayRequest::KINDS[$row->kind].' requested.', $row->toApi());
    }

    public function cancel($id): JsonResponse
    {
        try {
            $this->requests->cancel(AttendanceDayRequest::findOrFail($id), Auth::user());
        } catch (\RuntimeException $e) {
            return $this->refused($e->getMessage());
        }

        return $this->ok('Request cancelled.', []);
    }

    /** Requests of the employees this manager / HR / admin may decide for (status=pending by default). */
    public function approvals(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! app(RbacService::class)->can($user, 'attendance', 'approve')) {
            return response()->json(['success' => false, 'message' => 'You cannot approve these requests.'], 403);
        }
        $query = AttendanceDayRequest::with(['user:id,name,employee_id', 'decider:id,name'])->where('user_id', '!=', $user->id)
            ->where('status', $request->input('status', 'pending'))
            ->when($request->kind, fn ($q, $k) => $q->where('kind', $k));
        $page = $this->applyScope($query, 'user_id', $user, 'attendance', 'approve')->orderByDesc('date')
            ->paginate(min(50, (int) $request->input('per_page', 20)));

        return $this->ok('Late waiver & short leave requests', [
            'requests' => array_map(fn ($row) => self::row($row), $page->items()),
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()],
        ]);
    }

    public function decide(ApprovalDecisionRequest $request, $id): JsonResponse
    {
        $user = Auth::user();
        $row = AttendanceDayRequest::findOrFail($id);
        if (! app(RbacService::class)->can($user, 'attendance', 'approve') || ! $this->scopeCoversOwner($user, 'attendance', 'approve', (int) $row->user_id)) {
            return response()->json(['success' => false, 'message' => SelfApproval::blocks($user, (int) $row->user_id)
                ? SelfApproval::MESSAGE : 'You cannot decide this request.'], 403);
        }
        try {
            $row = $this->requests->decide($row, $user, $request->validated('action'), $request->validated('remarks'));
        } catch (\RuntimeException $e) {
            return $this->refused($e->getMessage());
        }

        return $this->ok($row->status === 'pending' ? 'Recorded — waiting for the next approval level.' : AttendanceDayRequest::KINDS[$row->kind]." {$row->status}.",
            $row->load(['user:id,name,employee_id', 'decider:id,name'])->toApi(true));
    }

    /** A valid Y-m-d, else today. */
    private function safeDate(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : now()->toDateString();
    }

    private function ok(string $message, array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data]);
    }

    private function refused(string $reason): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $reason, 'errors' => [$reason]], 422);
    }

    /** One approver-list row (the scope helper hides the model type from static analysis). */
    private static function row(mixed $row): array
    {
        /** @var AttendanceDayRequest $row */
        return $row->toApi(true);
    }
}
