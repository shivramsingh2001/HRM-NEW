<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Concerns\FiltersReportEmployees;
use App\Http\Controllers\Controller;
use App\Http\Requests\PenaltyReviewActionRequest;
use App\Models\AttendanceDayAdjustment;
use App\Models\AttendanceDayRequest;
use App\Models\User;
use App\Services\Attendance\DayAdjustmentService;
use App\Services\Attendance\DayRequestService;
use App\Services\Attendance\PenaltyReviewService;
use App\Services\Attendance\PenaltySettlementService;
use App\Support\SelfApproval;
use App\Traits\AuthorizesByScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Attendance → Penalty Review (half-day plan Phase 5; permission attendance,approve).
 * Days that lost pay in a month, decided one at a time or in bulk (waive /
 * from leave / keep / undo), "Finalize month" (Penalty-from-leave settlement)
 * and the late-waiver / short-leave requests waiting for a decision. Employees
 * are limited to the approver's scope; the rules live in the services.
 */
class PenaltyReviewController extends Controller
{
    use AuthorizesByScope;
    use FiltersReportEmployees;

    public function __construct(private PenaltyReviewService $review) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;
        $month = $this->month($request);
        $employees = $this->employees($request);
        $rows = $this->review->rows($tenantId, $month, $employees);

        $requests = $this->applyScope(AttendanceDayRequest::with(['user:id,name,employee_id', 'decider:id,name'])
            ->where('user_id', '!=', $user->id)->where('status', 'pending'), 'user_id', $user, 'attendance', 'approve')
            ->orderBy('date')->limit(300)->get();

        return view('client.attendance.penalty-review', [
            'month' => $month,
            'locked' => $this->review->isLocked($tenantId, $month),
            'pending' => $rows['pending'],
            'decided' => $rows['decided'],
            'requests' => $requests,
            'employeeOptions' => $this->scopedUsers()->orderBy('name')->get(['id', 'name', 'employee_id']),
            'leaveTypes' => PenaltySettlementService::leaveTypeOptions($tenantId),
        ]);
    }

    /** Waive / from leave / keep for the ticked days (one row = a one-item list). */
    public function act(PenaltyReviewActionRequest $request)
    {
        $days = $request->days();
        foreach ($days as $d) {
            if (! $this->scopeCoversOwner(Auth::user(), 'attendance', 'approve', $d['user_id'])) {
                return back()->with('error', SelfApproval::blocks(Auth::user(), $d['user_id']) ? SelfApproval::MESSAGE : 'One of the employees is outside your team.');
            }
        }
        $result = $this->review->bulk((int) Auth::user()->tenant_id, $days, $request->validated('action'),
            $request->validated('leave_type_id') ? (int) $request->validated('leave_type_id') : null, $request->validated('reason'), (int) Auth::id());

        $message = "{$result['done']} day(s) updated.";

        return back()->with($result['failed'] ? 'error' : 'success', $result['failed'] ? $message.' Not done: '.implode('; ', array_slice($result['failed'], 0, 5)) : $message);
    }

    public function undo(Request $request, $id, DayAdjustmentService $adjustments)
    {
        $adjustment = AttendanceDayAdjustment::findOrFail($id);
        if (! $this->scopeCoversOwner(Auth::user(), 'attendance', 'approve', (int) $adjustment->user_id)) {
            return back()->with('error', 'This employee is outside your team.');
        }
        try {
            $adjustments->undo($adjustment, (int) Auth::id(), 'Undone on Penalty Review');
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Decision undone — the day is back in the list.');
    }

    /** Run Penalty-from-leave for the listed employees now (it also runs before payroll). */
    public function finalize(Request $request, PenaltySettlementService $settlement)
    {
        $month = $this->month($request);
        $ids = $this->employees($request)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $result = $settlement->settle((int) Auth::user()->tenant_id, $month, $ids, false, (int) Auth::id());

        return back()->with('success', "Month settled: {$result['from_leave']} day(s) taken from leave for {$result['employees']} employee(s); "
            ."{$result['left_unpaid']} day(s) stay unpaid. Days not covered by the Penalty-from-leave policy are unchanged.");
    }

    /** Approve / reject a late waiver or short leave. */
    public function decide(Request $request, $id, DayRequestService $requests)
    {
        $data = $request->validate(['action' => 'required|in:approved,rejected', 'remarks' => 'nullable|string|max:500']);
        $row = AttendanceDayRequest::findOrFail($id);
        if (! $this->scopeCoversOwner(Auth::user(), 'attendance', 'approve', (int) $row->user_id)) {
            return back()->with('error', SelfApproval::blocks(Auth::user(), (int) $row->user_id) ? SelfApproval::MESSAGE : 'You cannot decide this request.');
        }
        try {
            $row = $requests->decide($row, Auth::user(), $data['action'], $data['remarks'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $row->status === 'pending' ? 'Recorded — waiting for the next approval level.' : AttendanceDayRequest::KINDS[$row->kind]." {$row->status}.");
    }

    private function month(Request $request): string
    {
        $month = (string) $request->input('month', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) && $month <= now()->format('Y-m') ? $month : now()->format('Y-m');
    }

    /** Active employees in the viewer's scope, after the page filters (never the viewer). */
    private function employees(Request $request)
    {
        $query = $this->applyReportEmployeeFiltersToUsers($this->scopedUsers(), $request)
            ->when($request->filled('user_id'), fn ($q) => $q->where('id', (int) $request->input('user_id')));

        return $query->orderBy('name')->limit(300)->get(['id', 'name', 'employee_id']);
    }

    private function scopedUsers()
    {
        $user = Auth::user();

        return $this->applyScope(User::mine()->where('status', 1)->where('id', '!=', $user->id), 'id', $user, 'attendance', 'approve');
    }
}
