<?php

namespace App\Services\Payroll;

use App\Models\MonthlyPayroll;
use Carbon\Carbon;

/**
 * Summary cards on the Monthly Payrolls list (/monthly-payrolls). They are for
 * ONE payroll month — the month picked in the filter, else the latest month
 * with payslips — not every payslip ever made (the old "Total Employees" card
 * counted payslip rows of all months: 184 for a company of 15 active people).
 * The employee / status filters still apply.
 */
class MonthlyPayrollCardsService
{
    /**
     * @return array{month: ?string, month_label: ?string, employees: int, net: float, paid: float, pending: float, unpaid_count: int, progress: float}
     */
    public function forList(?string $month, ?string $status, ?int $userId, ?int $branchId = null, ?int $departmentId = null, ?string $search = null, ?int $companyId = null): array
    {
        $month = $month ?: MonthlyPayroll::query()->max('payroll_month');
        if (! $month) {
            return ['month' => null, 'month_label' => null, 'employees' => 0, 'net' => 0.0, 'paid' => 0.0, 'pending' => 0.0, 'unpaid_count' => 0, 'progress' => 0.0];
        }

        $q = MonthlyPayroll::query()->where('payroll_month', $month)
            ->when($status, fn ($q) => $q->where('payment_status', $status))
            ->when($userId, fn ($q) => $q->where('user_id', $userId));
        self::scopePeople($q, $branchId, $departmentId, $search);
        app(PayslipCompany::class)->limit($q, $companyId);

        $net = (float) (clone $q)->sum('net_payable');
        $paid = (float) (clone $q)->where('payment_status', 'paid')->sum('net_payable');

        return [
            'month' => $month,
            'month_label' => Carbon::createFromFormat('Y-m', substr($month, 0, 7))->format('M Y'),
            'employees' => (int) (clone $q)->distinct()->count('user_id'),
            'net' => $net,
            'paid' => $paid,
            'pending' => max(0.0, $net - $paid),
            'unpaid_count' => (int) (clone $q)->where('payment_status', '!=', 'paid')->count(),
            'progress' => $net > 0 ? round($paid / $net * 100, 1) : 0.0,
        ];
    }

    /**
     * Payslips of employees in a branch / department and / or matching a search
     * (name, employee ID, email). Used by the list and the cards alike.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<MonthlyPayroll>  $query
     * @return \Illuminate\Database\Eloquent\Builder<MonthlyPayroll>
     */
    public static function scopePeople($query, ?int $branchId, ?int $departmentId, ?string $search)
    {
        $search = trim((string) $search);
        if ($branchId === null && $departmentId === null && $search === '') {
            return $query;
        }

        $people = \App\Models\User::query()->select('id')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('employee_id', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($branchId !== null || $departmentId !== null, fn ($q) => $q->whereIn('id', \App\Models\UserJobDetail::query()->select('user_id')
                ->when($branchId !== null, fn ($x) => $x->where('branch_id', $branchId))
                ->when($departmentId !== null, fn ($x) => $x->where('department', $departmentId))));

        return $query->whereIn('user_id', $people);
    }

    /** ₹2.4L for lakhs, ₹85,000 below a lakh (small months used to show "₹0.9L"). */
    public static function money(float $amount): string
    {
        return $amount >= 100000
            ? '₹'.number_format($amount / 100000, 1).'L'
            : '₹'.number_format($amount, 0);
    }
}
