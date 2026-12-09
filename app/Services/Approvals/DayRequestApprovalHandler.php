<?php

namespace App\Services\Approvals;

use App\Models\ApprovalRequest;
use App\Models\AttendanceDayRequest;
use App\Models\User;
use App\Services\Attendance\DayRequestService;

/**
 * A finalised "day_request" approval workflow (late waiver / short leave,
 * half-day plan Phase 6) — the same effect as DayRequestService::decide()
 * without a workflow.
 */
class DayRequestApprovalHandler implements ApprovalOutcomeHandler
{
    public function approved(ApprovalRequest $request, User $finalActor): void
    {
        $subject = AttendanceDayRequest::withoutGlobalScopes()->where('tenant_id', $request->tenant_id)->find($request->subject_id);
        if ($subject && $subject->status === 'pending') {
            app(DayRequestService::class)->applyApproved($subject, (int) $finalActor->id);
        }
    }

    public function rejected(ApprovalRequest $request, User $finalActor, ?string $remarks): void
    {
        $subject = AttendanceDayRequest::withoutGlobalScopes()->where('tenant_id', $request->tenant_id)->find($request->subject_id);
        if ($subject && $subject->status === 'pending') {
            app(DayRequestService::class)->applyRejected($subject, (int) $finalActor->id, $remarks);
        }
    }
}
