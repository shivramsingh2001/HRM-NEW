<?php

namespace App\Http\Controllers\Payroll;

use App\Exceptions\ExpenseException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\UpdatePayrollStatusRequest;
use App\Models\MonthlyPayroll;
use App\Services\Attendance\PeriodLockService;
use App\Services\Payroll\SalaryPaymentException;
use App\Services\Payroll\SalaryPaymentService;
use App\Services\PayrollNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Payslip status — processed / paid / cancelled (one or in bulk) and
 * reopening a processed / paid payslip for correction. The rules live in
 * SalaryPaymentService; this only answers the page.
 */
class MonthlyPayrollStatusController extends Controller
{
    public function __construct(
        private SalaryPaymentService $payments,
        private PayrollNotificationService $notifier,
    ) {
    }

    /**
     * Payroll Audit Phase 3 — H8. The audited way to correct a processed /
     * paid payslip: back to 'pending', after which the normal edit flow works
     * again.
     */
    public function reopen(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        try {
            $monthlyPayroll = MonthlyPayroll::findOrFail($id);

            if (auth()->user()->cannot('reopen', $monthlyPayroll)) {
                return redirect()->back()->with(
                    'error',
                    $monthlyPayroll->payment_status === 'pending'
                        ? 'This payroll is already pending -- nothing to reopen.'
                        : 'You do not have permission to reopen this payroll for correction.'
                );
            }

            $tenantId = $monthlyPayroll->tenant_id;
            if ($tenantId && app(PeriodLockService::class)->isLocked($tenantId, $monthlyPayroll->payroll_month)) {
                return redirect()->back()
                    ->with('error', $monthlyPayroll->payroll_month.' is locked. Reopen the period before reopening this payroll for correction.');
            }

            $previousStatus = $this->payments->reopen($monthlyPayroll, $request->reason, Auth::user());
            $this->notifier->notifyStatusChange($monthlyPayroll->fresh(), $previousStatus, 'pending');

            return redirect()->route('monthly-payrolls.edit', $id)
                ->with('success', 'Payroll reopened for correction -- make your changes and save.');
        } catch (SalaryPaymentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return redirect()->back()->with('error', 'Failed to reopen payroll: '.$e->getMessage());
        }
    }

    public function updateStatus(UpdatePayrollStatusRequest $request, $id)
    {
        try {
            $slip = MonthlyPayroll::findOrFail($id);
            $status = $request->validated('payment_status');

            $result = $this->payments->changeStatus([$slip->id], $status, $request->validated(), $request->validated('remarks'), Auth::user());

            if ($result['skipped']) {
                return redirect()->back()->with('error', 'Nothing was changed: this payslip is '.$result['skipped'][0]['reason'].'.');
            }

            foreach ($result['changed'] as $row) {
                $this->notifier->notifyStatusChange($row['slip'], $row['from'], $status);
            }

            return redirect()->back()->with('success', 'Payment status updated successfully.');
        } catch (ExpenseException $e) {
            return redirect()->back()->with('error', 'Cannot change the status: '.$e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return redirect()->back()->with('error', 'Failed to update status: '.$e->getMessage());
        }
    }

    public function bulkUpdate(UpdatePayrollStatusRequest $request)
    {
        try {
            $status = $request->validated('payment_status');

            $result = $this->payments->changeStatus($request->validated('ids'), $status, $request->validated(),
                'Bulk updated on '.now()->toDateTimeString(), Auth::user());

            // One push per employee can take a while for a big batch - send them after the response.
            $previous = collect($result['changed'])->mapWithKeys(fn ($row) => [$row['slip']->id => $row['from']])->all();
            dispatch(function () use ($previous, $status) {
                $notifier = app(PayrollNotificationService::class);
                foreach (MonthlyPayroll::withoutGlobalScopes()->whereIn('id', array_keys($previous))->get() as $slip) {
                    $notifier->notifyStatusChange($slip, $previous[$slip->id], $status);
                }
            })->afterResponse();

            return $this->bulkAnswer(count($result['changed']), $result['skipped']);
        } catch (ExpenseException $e) {
            return redirect()->back()->with('error', 'Nothing was changed - a reimbursement on one of the payslips cannot be paid: '.$e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return redirect()->back()->with('error', 'Failed to update: '.$e->getMessage());
        }
    }

    /** @param  array<int, array{name: string, reason: string}>  $skipped */
    private function bulkAnswer(int $changed, array $skipped)
    {
        $back = redirect()->back();
        if ($changed > 0) {
            $back->with('success', $changed.' payroll records updated successfully.');
        }
        if ($skipped) {
            $names = collect($skipped)->take(5)->map(fn ($s) => $s['name'].' ('.$s['reason'].')')->implode(', ');
            $more = count($skipped) > 5 ? ' and '.(count($skipped) - 5).' more' : '';
            $back->with($changed > 0 ? 'warning' : 'error', count($skipped).' not changed: '.$names.$more);
        } elseif ($changed === 0) {
            $back->with('error', 'No matching payslips were found.');
        }

        return $back;
    }
}
