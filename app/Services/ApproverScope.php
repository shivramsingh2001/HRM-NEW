<?php

namespace App\Services;

use App\Models\User;
use App\Services\Company\CompanyAccess;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whose requests an approver sees on a mobile manager list (regularization,
 * overtime), from RbacService::scopeFor(user, module, action):
 *  - company (HR, admin): every employee of the caller's company;
 *  - team (manager):      the people the caller is a reporting head of (any head);
 *  - own / none:          nobody.
 * The caller's own requests are never listed — they go to their own reporting
 * head (App\Support\SelfApproval), admin included, as before.
 */
class ApproverScope
{
    public function __construct(private RbacService $rbac)
    {
    }

    public function scope(User $user, string $module, string $action = 'approve'): ?string
    {
        $scope = $this->rbac->scopeFor($user, $module, $action);

        return in_array($scope, ['team', 'company'], true) ? $scope : null;
    }

    /** True when the list can only be empty (a manager with no reportees, or no grant). */
    public function isEmpty(User $user, string $module, string $action = 'approve'): bool
    {
        return match ($this->scope($user, $module, $action)) {
            'company' => false,
            'team' => ! DB::table('user_reporting_heads')->where('reporting_head_id', $user->id)->exists(),
            default => true,
        };
    }

    /**
     * Limits $query (Eloquent or query builder) to the owners in scope.
     *
     * @template T of QueryBuilder
     * @param  T  $query
     * @param  string  $ownerColumn  column holding the request owner's user id
     * @return T
     */
    public function constrain($query, string $ownerColumn, User $user, string $module, string $action = 'approve')
    {
        return match ($this->scope($user, $module, $action)) {
            'company' => app(CompanyAccess::class)->limit($query->whereIn($ownerColumn, fn ($q) => $q->select('id')->from('users')
                ->where('tenant_id', $user->tenant_id)->where('id', '!=', $user->id)), $ownerColumn),
            'team' => $query->whereIn($ownerColumn, fn ($q) => $q->select('user_id')->from('user_reporting_heads')
                ->where('reporting_head_id', $user->id)->where('user_id', '!=', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * The people an approver can filter the list by (id, name, employee_id,
     * designation id), ordered by name: every non-admin employee for company
     * scope, the reportees for team scope.
     */
    public function people(User $user, string $module, string $action = 'approve'): Collection
    {
        $query = DB::table('users as u')
            ->select('u.id', 'u.name', 'u.employee_id', 'jd.designation')
            ->leftJoin('user_job_details as jd', 'u.id', '=', 'jd.user_id')
            ->orderBy('u.name');
        if ($this->scope($user, $module, $action) === 'company') {
            $query->where('u.status', 1)->where('u.role', '!=', 'admin');
        }

        return $this->constrain($query, 'u.id', $user, $module, $action)->get();
    }
}
