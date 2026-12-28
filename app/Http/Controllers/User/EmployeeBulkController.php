<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\BulkUpdateEmployeesRequest;
use App\Services\User\EmployeeBulkUpdater;
use App\Services\User\EmployeeBulkValues;
use App\Services\User\EmployeeListQuery;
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
