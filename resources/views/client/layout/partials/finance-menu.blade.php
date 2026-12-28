{{-- Finance menu: shown to whoever has finance access (App\Services\Finance\FinanceAccess), not by role --}}
@php
    $financeAccess = app(\App\Services\Finance\FinanceAccess::class);
    $financeFeatures = app(\App\Services\FeatureService::class);
    $financeSettles = $financeAccess->can(Auth::user(), 'settle');
    $financeSalary = $financeAccess->can(Auth::user(), 'view_salary') && $financeFeatures->enabledForCurrentTenant('payroll');
    $financeExpense = $financeAccess->can(Auth::user(), 'view_expense') && $financeFeatures->enabledForCurrentTenant('expense_management');
    $financeMenu = $financeAccess->can(Auth::user(), 'access') ? array_filter([
        'finance.dashboard' => 'Finance Dashboard',
        'finance.salary.index' => $financeSalary ? 'Salary Check' : null,
        'finance.salary.pay' => $financeSalary && $financeSettles ? 'Pay Salaries' : null,
        'finance.vouchers.index' => $financeSalary && $financeSettles ? 'Salary Vouchers' : null,
        'finance.expense.index' => $financeExpense ? 'Expense Check' : null,
        'finance.expense.pay' => $financeExpense && $financeSettles ? 'Pay Expenses' : null,
        'finance.expense-vouchers.index' => $financeExpense && $financeSettles ? 'Expense Vouchers' : null,
        'finance.payments.index' => ($financeSalary || $financeExpense) && $financeAccess->can(Auth::user(), 'view_payments') ? 'Payment History' : null,
        'finance.reports.index' => ($financeSalary || $financeExpense) && $financeAccess->can(Auth::user(), 'view_payments') ? 'Finance Reports' : null,
        'finance.team.index' => $financeAccess->can(Auth::user(), 'manage_team') ? 'Finance Team' : null,
    ]) : [];
@endphp
@if ($financeMenu)
    <li class="nxl-item nxl-hasmenu">
        <a href="#" class="nxl-link">
            <span class="nxl-micon"><i class="feather-briefcase"></i></span>
            <span class="nxl-mtext">Finance</span><span class="nxl-arrow"><i class="feather-chevron-right"></i></span>
        </a>
        <ul class="nxl-submenu">
            @foreach ($financeMenu as $financeRoute => $financeLabel)
                <li class="nxl-item"><a class="nxl-link" href="{{ route($financeRoute) }}">
                        {{ $financeLabel }}</a>
                </li>
            @endforeach
        </ul>
    </li>
@endif
