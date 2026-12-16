<?php

namespace App\Services\Attendance;

use App\Models\OvertimeRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Mobile "Overtime approvals" list (GET /api/overtime/pending-approvals).
 *
 * Since 2026-12-03 it lists the requests of the people the caller is a reporting
 * head of (any head, user_reporting_heads) — since 2026-12-11 every employee's for
 * HR / admin (App\Services\ApproverScope) — in every status — pending first, then
 * the newest dates. `status` (pending / approved / rejected) narrows it. The URL
 * keeps its old name because the app is in production.
 */
class OvertimeTeamListService
{
    /**
     * @param  array{status?: ?string, from_date?: ?string, to_date?: ?string, user_id?: mixed, per_page?: mixed}  $filters
     * @return LengthAwarePaginator<int, mixed> the page, items already shaped by row()
     */
    public function paginate(User $me, array $filters): LengthAwarePaginator
    {
        $tenantId = (int) $me->tenant_id;
        $status = in_array($filters['status'] ?? null, ['pending', 'approved', 'rejected'], true) ? $filters['status'] : null;

        $query = OvertimeRequest::with(['user', 'approver'])->where('tenant_id', $tenantId);
        // HR / admin: every employee's requests; a manager: their reportees'. Never the caller's own.
        $page = app(\App\Services\ApproverScope::class)->constrain($query, 'user_id', $me, 'overtime')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($filters['from_date'] ?? null, fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($filters['to_date'] ?? null, fn ($q, $d) => $q->whereDate('date', '<=', $d))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->orderByRaw("status = 'pending' DESC")
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20) ?: 20);

        return $page->through(fn (OvertimeRequest $r) => $this->row($r));
    }

    /**
     * One list item: the keys the app already reads, unchanged, plus the decision
     * details (added 2026-12-03) now that decided requests are listed too.
     *
     * @return array<string, mixed>
     */
    public function row(OvertimeRequest $r): array
    {
        return [
            'id' => $r->id,
            'user' => [
                'id' => $r->user->id,
                'name' => $r->user->name,
                'email' => $r->user->email,
                'employee_id' => $r->user->employee_id,
            ],
            'date' => $r->date,
            'date_formatted' => Carbon::parse($r->date)->format('d M Y'),
            'overtime_hours' => number_format((float) $r->overtime_hours, 1),
            'reason' => $r->reason,
            'status' => $r->status,
            'created_at' => $r->created_at,
            'created_at_formatted' => Carbon::parse($r->created_at)->format('d M Y h:i A'),
            // added 2026-12-03
            'status_label' => ucfirst((string) $r->status),
            'source' => $r->source ?? OvertimeRequest::SOURCE_REQUEST,
            'approved_hours' => $r->approved_hours !== null ? number_format((float) $r->approved_hours, 1) : null,
            'rejection_reason' => $r->rejection_reason,
            'decided_by' => $r->status !== 'pending' ? $r->approver?->name : null,
            'decided_at' => $r->status !== 'pending' ? $r->approved_at : null,
            'decided_at_formatted' => $r->status !== 'pending' && $r->approved_at ? Carbon::parse($r->approved_at)->format('d M Y h:i A') : null,
        ];
    }
}
