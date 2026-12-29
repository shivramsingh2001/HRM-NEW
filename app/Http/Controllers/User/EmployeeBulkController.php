<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\BulkUpdateEmployeesRequest;
use App\Models\User;
use App\Services\Company\EmployeeCompany;
use App\Services\Company\GroupCompanyException;
use App\Services\User\AssignableReportees;
use App\Services\User\EmployeeBulkUpdater;
use App\Services\User\EmployeeBulkValues;
use App\Services\User\EmployeeListQuery;
use App\Services\User\OrgGroupMembers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Employee page → bulk edit of job details (admin + HR). Rules: EmployeeBulkUpdater. */
class EmployeeBulkController extends Controller
{
    public function update(BulkUpdateEmployeesRequest $request, EmployeeBulkUpdater $updater): JsonResponse
    {
        $data = $request->validated();
        $result = $updater->update($data['action'], array_map('intval', $data['user_ids']), $data, Auth::user());
        $parts = array_filter([
            count($result['updated']) ? count($result['updated']).' updated' : null,
            count($result['unchanged']) ? count($result['unchanged']).' already the same' : null,
            count($result['failed']) ? count($result['failed']).' not updated' : null,
        ]);

        return response()->json(['status' => true, 'message' => implode(', ', $parts).'.', 'data' => $result]);
    }

    /** Ids of every employee matching the list's current filters ("Select all matching"). */
    public function ids(Request $request, EmployeeListQuery $employees): JsonResponse
    {
        $request->validate(array_fill_keys(EmployeeListQuery::FILTERS, ['nullable', 'string', 'max:255']));
        $ids = $employees->build($request->only(EmployeeListQuery::FILTERS))->pluck('users.id')->unique()->values();

        return response()->json(['status' => true, 'ids' => $ids, 'count' => $ids->count()]);
    }

    /** A manager's row → Assign Reportees: who reports to them and who can be added. */
    public function assignableReportees(int $manager, AssignableReportees $reportees): JsonResponse
    {
        $user = User::where('tenant_id', Auth::user()->tenant_id)->where('role', 'manager')->where('status', 1)->findOrFail($manager);

        return response()->json(['status' => true] + $reportees->for($user));
    }

    /** Department / designation / branch page → Remove: the employee is left without one. Group company page: back to the main company. */
    public function removeFromGroup(Request $request, OrgGroupMembers $members, EmployeeCompany $companies): JsonResponse
    {
        $data = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(OrgGroupMembers::FIELDS))],
            'group_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
        ] + BulkUpdateEmployeesRequest::transferRules(), BulkUpdateEmployeesRequest::transferMessages());
        // Branches are a plan module with their own permission; the other two are open to every admin / HR.
        abort_if($data['field'] === 'branch' && ! $members->canManageBranches(Auth::user()), 403, 'You do not have permission for this action.');
        abort_if($data['field'] === 'company' && ! $companies->enabled(), 403, 'Group Companies is not included in your current plan.');
        try {
            $removed = $members->remove($data['field'], (int) $data['group_id'], (int) $data['user_id'], Auth::user(), $data);
        } catch (GroupCompanyException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }
        if (! $removed) {
            return response()->json(['status' => false, 'message' => "This employee is not in this {$data['field']} any more. Reload the page."], 422);
        }

        return response()->json(['status' => true, 'message' => $data['field'] === 'company'
            ? 'Employee moved back to '.$companies->nameOf(null).'.' : "Employee removed from the {$data['field']}."]);
    }

    /** What the chosen employees have now, for the popup. */
    public function values(Request $request, EmployeeBulkValues $values): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'string', Rule::in(array_keys(EmployeeBulkUpdater::ACTIONS))],
            'user_ids' => ['required', 'array', 'min:1', 'max:'.BulkUpdateEmployeesRequest::MAX_EMPLOYEES],
            'user_ids.*' => ['integer', 'distinct'],
        ]);

        return response()->json(['status' => true, 'employees' => $values->for($data['action'], $data['user_ids'], (int) Auth::user()->tenant_id)]);
    }
}
