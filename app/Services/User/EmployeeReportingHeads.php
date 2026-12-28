<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

/** The one place that saves an employee's reporting heads (user_reporting_heads). Used by the employee form and bulk edit. */
class EmployeeReportingHeads
{
    public function __construct(private AuditLogger $audit)
    {
    }

    /**
     * Replace the employee's reporting heads; the first id is the primary. Returns
     * the primary id (or null) — the caller must save it to
     * user_job_details.reporting_head, which the ~100 single-head readers use.
     * An employee is never made their own head.
     *
     * @param  array<int|string>  $headIds  already validated for the employee's company
     */
    public function sync(User $user, array $headIds): ?int
    {
        $after = array_values(array_unique(array_filter(array_map('intval', $headIds), fn (int $id) => $id !== (int) $user->id)));

        // sync() writes pivot rows via a raw query, bypassing UserReportingHead's
        // TenantTrait::creating() hook — tenant_id must be set explicitly here.
        $rows = [];
        foreach ($after as $i => $headId) {
            $rows[$headId] = ['is_primary' => $i === 0, 'tenant_id' => $user->tenant_id];
        }

        // sync() writes the pivot without model events, so log the change here (audit log).
        $before = $this->ids($user);
        $user->reportingHeads()->sync($rows);
        $user->unsetRelation('reportingHeads');
        if (self::differs($before, $after)) {
            $actorId = Auth::id();
            $this->audit->record($actorId ? 'tenant_user' : 'system', $actorId ? (int) $actorId : null, (int) $user->tenant_id,
                'employee.reporting_heads_changed', 'users', (int) $user->id,
                ['reporting_heads' => $before], ['reporting_heads' => $after], ['subject_user_id' => (int) $user->id]);
        }

        return $after[0] ?? null;
    }

    /** @return int[] primary first */
    public function ids(User $user): array
    {
        return $user->reportingHeads()->orderByDesc('user_reporting_heads.is_primary')->pluck('users.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Different set, or a different primary (the order of the others does not matter).
     *
     * @param  int[]  $before
     * @param  int[]  $after
     */
    public static function differs(array $before, array $after): bool
    {
        return ($before[0] ?? null) !== ($after[0] ?? null)
            || array_diff($before, $after) !== []
            || array_diff($after, $before) !== [];
    }
}
