<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinanceMemberRequest;
use App\Http\Requests\Finance\UpdateFinanceSettingsRequest;
use App\Models\FinanceMember;
use App\Models\Tenant;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinanceException;
use App\Services\Finance\FinanceSettings;
use App\Services\Finance\FinanceTeamService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finance → Finance Team: members, their access and the company's finance settings. Rules live in the services. */
class FinanceTeamController extends Controller
{
    public function __construct(private FinanceTeamService $team)
    {
    }

    public function index(FinanceAccess $access, FinanceSettings $settings)
    {
        $user = Auth::user();
        $tenantId = (int) $user->tenant_id;

        return view('client.finance.team', [
            'members' => $this->team->members($tenantId),
            'candidates' => $this->team->candidates($tenantId),
            'financeManagers' => $this->team->financeManagers($tenantId),
            'canManageManagers' => $this->team->mayManage($user, FinanceMember::MANAGER),
            'canEditSettings' => $access->can($user, 'settings'),
            'settings' => $settings->for(Tenant::find($tenantId)),
        ]);
    }

    public function store(FinanceMemberRequest $request): JsonResponse
    {
        return $this->answer(fn () => $this->team->add((int) Auth::user()->tenant_id, $request->validated(), Auth::user()), 'Added to the finance team.');
    }

    public function update(FinanceMemberRequest $request, $id): JsonResponse
    {
        $member = FinanceMember::findOrFail($id);

        return $this->answer(fn () => $this->team->update($member, $request->validated(), Auth::user()), 'Finance access updated.');
    }

    public function status(Request $request, $id): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:active,inactive']);
        $member = FinanceMember::findOrFail($id);

        return $this->answer(fn () => $this->team->setStatus($member, $data['status'], Auth::user()),
            $data['status'] === 'active' ? 'Finance access switched on.' : 'Finance access switched off.');
    }

    public function settings(UpdateFinanceSettingsRequest $request, FinanceSettings $settings)
    {
        $settings->save((int) Auth::user()->tenant_id, $request->validated('start_month'), $request->boolean('allow_same_person'));

        return redirect()->route('finance.team.index')->with('success', 'Finance settings saved.');
    }

    private function answer(Closure $action, string $message): JsonResponse
    {
        try {
            $action();
        } catch (FinanceException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => $message]);
    }
}
