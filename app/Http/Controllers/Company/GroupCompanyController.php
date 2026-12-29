<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\SaveGroupCompanyRequest;
use App\Http\Requests\Company\SaveHrAccessRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\Company\CompanyAccess;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\GroupCompanies;
use App\Services\Company\GroupCompanyException;
use App\Services\User\OrgGroupMembers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Company → Group Companies (plan feature group_companies). Admin and HR see the companies and
 * move employees between them (CompanyTransfers); only the admin adds or changes a company and
 * chooses the companies an HR user works with (CompanyAccess). Rules: GroupCompanies.
 */
class GroupCompanyController extends Controller
{
    public function __construct(private GroupCompanies $companies, private CompanyAccess $access)
    {
    }

    public function index()
    {
        $mine = $this->access->companyIds();
        $companies = $this->companies->list(app('current_tenant'));

        return view('client.company.index', [
            'companies' => $mine === null ? $companies : $companies->whereIn('id', $mine)->values(),
            'states' => GroupCompanies::states(),
            'canEdit' => Auth::user()->role === 'admin',
            'hrUsers' => User::where('role', 'hr')->where('status', 1)->orderBy('name')->get(['id', 'name', 'employee_id']),
            'hrAccess' => $this->access->all((int) Auth::user()->tenant_id),
        ]);
    }

    public function show(OrgGroupMembers $members, int $id)
    {
        $all = $this->companies->all(app('current_tenant'));
        $mine = $this->access->companyIds();
        $company = $mine === null || in_array($id, $mine, true) ? $all->firstWhere('id', $id) : null;
        abort_if($company === null, 404);

        return view('client.company.company-detail', [
            'company' => $company,
            'mainCompany' => $all->first()?->name,
            'canRemove' => ! $company->isdefault && ($mine === null || in_array((int) $all->first()?->id, $mine, true)), // removing = back to the main company
            'users' => $members->members('company', $id),
            'candidates' => $company->status ? $members->candidates('company', $id) : collect(),
        ]);
    }

    public function store(SaveGroupCompanyRequest $request)
    {
        $company = $this->companies->create(app('current_tenant'), $request->safe()->except('logo'), $request->file('logo'), (int) Auth::id());

        return response()->json(['status' => true, 'message' => "{$company->name} added."]);
    }

    public function update(SaveGroupCompanyRequest $request, int $id)
    {
        $this->companies->update(Company::findOrFail($id), $request->safe()->except('logo'), $request->file('logo'));

        return response()->json(['status' => true, 'message' => 'Company updated.']);
    }

    /** The companies each HR user works with; none = all. */
    public function access(SaveHrAccessRequest $request)
    {
        $access = $request->validated('access') ?? [];
        foreach (User::where('role', 'hr')->whereIn('id', $request->validated('users'))->get() as $hr) {
            $this->access->save($hr, array_values(array_unique(array_map('intval', $access[$hr->id] ?? []))), Auth::user());
        }

        return response()->json(['status' => true, 'message' => 'HR access saved.']);
    }

    /** Employee 360 → Company history: takes back the last transfer. */
    public function undoTransfer(CompanyTransfers $transfers, int $userId, int $transfer)
    {
        $employee = User::mine()->where('role', '!=', 'admin')->findOrFail($userId);
        try {
            $transfers->undo($employee, $transfer);
        } catch (GroupCompanyException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => 'Transfer undone.']);
    }

    public function status(Request $request, int $id)
    {
        $active = (bool) $request->validate(['status' => 'required|in:0,1'])['status'];
        try {
            $this->companies->setStatus(Company::findOrFail($id), $active);
        } catch (GroupCompanyException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => $active ? 'Company is active again.' : 'Company is now inactive.']);
    }
}
