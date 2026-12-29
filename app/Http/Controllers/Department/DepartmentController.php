<?php

namespace App\Http\Controllers\Department;

use App\Http\Controllers\Controller;
use App\Http\Requests\Department\SaveDepartmentRequest;
use App\Models\Department;
use App\Services\User\OrgGroupMembers;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $data['departments'] = Department::with('head')->withCount('activeEmployees as employees_count')->orderBy('name')->get();
        // Active people, plus anyone who is a head now: otherwise saving the edit form would drop an inactive head.
        $data['users'] = User::where('status', 1)->orWhereIn('id', $data['departments']->pluck('department_head')->filter())->orderBy('name')->get();
        return view('client.department.department', $data);
    }
    public function detail(OrgGroupMembers $members, $id)
    {

        $id = decrypt($id);
        $data['department'] = Department::with('head')->where('id', $id)->first();
        $data['users'] = $members->members('department', (int) $id);
        $data['canManage'] = in_array(Auth::user()->role, ['admin', 'hr'], true);
        $data['candidates'] = $data['canManage'] && $data['department']?->getAttribute('status') ? $members->candidates('department', (int) $id) : collect();
        return view('client.department.department-detail', $data);
    }
    public function store(SaveDepartmentRequest $request)
    {
        try {
            Department::create($request->safe()->only(['name', 'department_head', 'description']));
            return response()->json(['success' => true, 'message' => 'Department Created Successfully!!!'], 200);
        } catch (Exception $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Something went wrong. Please try again later.'], 500);
        }
    }

    public function update(SaveDepartmentRequest $request, $id)
    {
        try {
            // Only what was sent: an empty head clears it, a head that was not sent stays.
            Department::findOrFail(decrypt($id))->update($request->validated());
            return response()->json(['success' => true, 'message' => 'Department Updated Successfully!'], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['success' => false, 'message' => 'Department not found.'], 404);
        } catch (Exception $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'Something went wrong. Please try again later.'], 500);
        }
    }
    public function status(Request $request)
    {
        $request->validate([
            'status' => 'required|in:0,1',
            'id' => 'required|exists:departments,id'
        ]);
        try {
            $department = Department::find($request->id);
            if (!$department) {
                return response()->json(['success' => false, 'message' => 'Designation not found.'], 404);
            }
            $department->status = $request->status;
            $department->save();
            return response()->json(['success' => true, 'message' => 'Status Updated Successfully'], 200);
        } catch (Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again later.'
            ], 500);
        }
    }
}
