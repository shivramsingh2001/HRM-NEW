@extends('client.layout.master')

@section('style')
    @include('client.expense._ui')
    <style>
        /* Payment Type Card */
        .payment-type-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 10px;
            margin-bottom: 20px;
            border: 2px solid #e2e8f0;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .payment-type-card.active {
            border-color: #0D6EFD;
            background: white;
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.1);
        }

        .payment-type-card:hover {
            border-color: #0D6EFD;
            transform: translateY(-2px);
        }

        .payment-type-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(13, 110, 253, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }

        .payment-type-icon i {
            font-size: 24px;
            color: var(--icon-color, #0D6EFD);
        }

        .expense-option {
            background: white;
            transition: all 0.2s;
        }

        .expense-option:hover {
            background: #f8fafc;
            transform: translateX(4px);
            border-color: #0D6EFD !important;
        }

        .cursor-pointer {
            cursor: pointer;
        }

        /* Reimbursement Card Specific */
        .payment-type-card.reimbursement-card.active {
            border-color: #10b981;
        }

        .payment-type-card.reimbursement-card .payment-type-icon i {
            color: #10b981;
        }

        .payment-type-card.reimbursement-card.active .payment-type-icon {
            background: rgba(16, 185, 129, 0.1);
        }

        @media (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }


        }

        .payment-type-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 10px;
            margin-bottom: 20px;
            border: 2px solid #e2e8f0;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .payment-type-card.active {
            border-color: #0D6EFD;
            background: white;
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.1);
        }

        .payment-type-card:hover {
            border-color: #0D6EFD;
            transform: translateY(-2px);
        }

        .payment-type-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(13, 110, 253, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }

        .payment-type-icon i {
            font-size: 24px;
            color: var(--icon-color, #0D6EFD);
        }

        /* Reimbursement Card Specific */
        .payment-type-card.reimbursement-card.active {
            border-color: #10b981;
        }

        .payment-type-card.reimbursement-card .payment-type-icon i {
            color: #10b981;
        }

        .payment-type-card.reimbursement-card.active .payment-type-icon {
            background: rgba(16, 185, 129, 0.1);
        }

        /* Compact Add Payment modal */
        .pay-modal .form-label { font-size: 12px; font-weight: 600; margin-bottom: 4px; }
        .pay-type-switch { display: flex; gap: 6px; background: #EFF6FF; padding: 4px; border-radius: 8px; }
        .pay-type-btn { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            border: 1px solid transparent; background: transparent; border-radius: 6px; padding: 6px 8px;
            font-size: 13px; font-weight: 500; color: #475569; }
        .pay-type-btn:hover { background: #fff; }
        .pay-type-btn.active { background: #fff; border-color: #0D6EFD; color: #0D6EFD; box-shadow: 0 1px 2px rgba(13, 110, 253, .15); }
        .pay-type-btn .rupee-icon { font-weight: 700; font-size: 14px; line-height: 1; }
        .pay-note { font-size: 12px; color: #64748b; margin-top: 6px; }
        .pay-note i { font-size: 12px; margin-right: 2px; }
        .pay-summary { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; margin-top: 8px; font-size: 13px; }
        .pay-lines th, .pay-lines td { font-size: 12px; padding: 3px 4px; background: transparent; }
        tr.claim-row td { background: #fbfdff; }
    </style>
@endsection

@section('content-area')
    
    <x-ui.page-header title="Payment Management" current="Payments" :crumbs="[['label' => 'Expenses', 'url' => route('expense.view-all')]]" :back="route('expense.view-all')">
        <x-slot:actions>
            <div class="d-flex gap-2">
                @if (($bulkEnabled ?? false) && ($canManage ?? false))
                    <a href="{{ route('expense.payments.batch') }}" class="btn btn-primary btn-sm">
                        <i class="feather-layers me-2"></i>Pay Batch
                    </a>
                    <a href="{{ route('expense.vouchers.index') }}" class="btn btn-light-brand btn-sm">
                        <i class="feather-file-text me-2"></i>Vouchers
                    </a>
                @endif
                @if (in_array($userRole, ['admin', 'hr']))
                    <button type="button" class="btn btn-primary btn-sm" onclick="openAddPaymentModal()">
                        <i class="feather-plus me-2"></i>Add Payment
                    </button>
                @endif
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="main-content ex-page" style="padding: 20px !important;">
        @if ($canManage ?? false)
            @include('client.expense._finance-notice')
        @endif
        {{-- Success/Error Messages --}}
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-3">
                <i class="feather-check-circle me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-3">
                <i class="feather-alert-circle me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @php
            $modeIcons = [
                'cash' => 'fa-rupee-sign',
                'bank_transfer' => 'fa-university',
                'cheque' => 'fa-money-check-alt',
                'upi' => 'fa-mobile-alt',
                'payroll' => 'fa-briefcase',
            ];
            $modeLabel = fn($m) => ucwords(str_replace('_', ' ', (string) $m));
            $filterModes = array_values(array_unique(array_merge($paymentModes, ['payroll'])));
            $filterKeys = ['search', 'user_id', 'payment_mode', 'status', 'from_date', 'to_date'];
            $activeFilterCount = collect(request()->only($filterKeys))->filter()->count();
            $tagUrl = fn(array $drop) => route('expense.payments.index', request()->except(array_merge($drop, ['page'])));
        @endphp

        {{-- Overview tiles (same look as the dashboard's Expense Overview) --}}
        <div class="row ex-tiles">
            <div class="col-xxl-2 col-xl-3 col-md-4 col-6">
                <div class="ex-tile">
                    <div class="ex-tile-icon"><i class="fas fa-receipt"></i></div>
                    <div>
                        <h6 class="ex-tile-val">{{ number_format($totalPayments) }}</h6>
                        <div class="ex-tile-label">Total Payments</div>
                    </div>
                </div>
            </div>
            <div class="col-xxl-2 col-xl-3 col-md-4 col-6">
                <div class="ex-tile">
                    <div class="ex-tile-icon"><i class="fas fa-rupee-sign"></i></div>
                    <div>
                        <h6 class="ex-tile-val">₹{{ number_format($totalAmount, 2) }}</h6>
                        <div class="ex-tile-label">Total Amount</div>
                    </div>
                </div>
            </div>
            @foreach ($modeStats as $mode)
                <div class="col-xxl-2 col-xl-3 col-md-4 col-6">
                    <div class="ex-tile">
                        <div class="ex-tile-icon"><i class="fas {{ $modeIcons[$mode->payment_mode] ?? 'fa-credit-card' }}"></i></div>
                        <div>
                            <h6 class="ex-tile-val">₹{{ number_format($mode->total, 2) }}</h6>
                            <div class="ex-tile-label">{{ $modeLabel($mode->payment_mode) }}</div>
                            <div class="ex-tile-sub">{{ $mode->count }} {{ \Illuminate\Support\Str::plural('payment', $mode->count) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Filter Section --}}
        <div class="filter-wrapper">
            <div class="filter-header">
                <div>
                    <div class="filter-title">
                        <i class="feather-filter"></i>
                        Filter Payments
                        @if ($activeFilterCount > 0)
                            <span>{{ $activeFilterCount }} active</span>
                        @endif
                    </div>
                    <div class="filter-desc">Search by employee, expense code, voucher or reference, or narrow by mode, status and date — it updates as you choose.</div>
                </div>
                @if ($activeFilterCount > 0)
                    <a href="{{ route('expense.payments.index') }}" class="clear-all-link"><i class="feather-x"></i> Clear All</a>
                @endif
            </div>

            <form action="{{ route('expense.payments.index') }}" method="GET" id="filterForm">
                <input type="hidden" name="user_id" value="{{ request('user_id') }}">
                <div class="filter-row">
                    <div class="filter-item search">
                        <div class="search-wrapper">
                            <i class="feather-search"></i>
                            <input type="text" name="search" class="form-control" aria-label="Search" value="{{ request('search') }}"
                                placeholder="Employee, expense code, voucher, reference…" autocomplete="off">
                        </div>
                    </div>

                    <div class="filter-item">
                        <div class="custom-employee-dropdown">
                            <button class="btn btn-light w-100 d-flex align-items-center justify-content-between"
                                type="button" id="employeeDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="d-flex align-items-center gap-2 text-truncate" id="selectedEmployeeDisplay">
                                    @if (request('user_id') && ($selectedEmployee = $employees->firstWhere('id', request('user_id'))))
                                        <span class="employee-initials-sm">{{ strtoupper(substr($selectedEmployee->name, 0, 2)) }}</span>
                                        <span class="employee-name text-truncate">{{ $selectedEmployee->name }}</span>
                                    @else
                                        <span class="text-muted">All Employees</span>
                                    @endif
                                </span>
                                <i class="feather-chevron-down text-muted"></i>
                            </button>

                            <ul class="dropdown-menu p-2" aria-labelledby="employeeDropdown">
                                <li>
                                    <a class="dropdown-item rounded {{ !request('user_id') ? 'active' : '' }}"
                                        href="{{ $tagUrl(['user_id']) }}"><span>All Employees</span></a>
                                </li>
                                @foreach ($employees as $employee)
                                    <li>
                                        <a class="dropdown-item rounded d-flex align-items-center gap-2 {{ request('user_id') == $employee->id ? 'active' : '' }}"
                                            href="{{ route('expense.payments.index', array_merge(request()->except(['page']), ['user_id' => $employee->id])) }}">
                                            <span class="employee-initials">{{ strtoupper(substr($employee->name, 0, 2)) }}</span>
                                            <div class="d-flex flex-column">
                                                <span>{{ $employee->name }} (<small
                                                        class="text-muted">{{ $employee->employee_id }})</small></span>
                                                <small class="text-muted">{{ $employee->email }}</small>
                                            </div>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>

                    <div class="filter-item">
                        <select class="filter-select" name="payment_mode">
                            <option value="">All Modes</option>
                            @foreach ($filterModes as $mode)
                                <option value="{{ $mode }}" {{ request('payment_mode') == $mode ? 'selected' : '' }}>
                                    {{ $modeLabel($mode) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="filter-item">
                        <select class="filter-select" name="status">
                            <option value="">All Status</option>
                            <option value="posted" {{ request('status') == 'posted' ? 'selected' : '' }}>Completed</option>
                            <option value="voided" {{ request('status') == 'voided' ? 'selected' : '' }}>Voided</option>
                        </select>
                    </div>

                    <div class="filter-item">
                        <input type="date" class="filter-select filter-date" name="from_date" value="{{ request('from_date') }}" title="From date" aria-label="From date">
                    </div>

                    <div class="filter-item">
                        <input type="date" class="filter-select filter-date" name="to_date" value="{{ request('to_date') }}" title="To date" aria-label="To date">
                    </div>

                    <div class="filter-item reset">
                        <a href="{{ route('expense.payments.index') }}" class="reset-btn" title="Reset all filters">
                            <i class="feather-refresh-cw"></i>
                        </a>
                    </div>
                </div>
            </form>

            @if ($activeFilterCount > 0)
                <div class="active-filters">
                    <span class="active-filters-label">Active:</span>
                    @if (request('search'))
                        <span class="filter-tag"><i class="feather-search"></i> "{{ request('search') }}"
                            <a href="{{ $tagUrl(['search']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    @if (request('user_id') && ($tagEmployee = $employees->firstWhere('id', request('user_id'))))
                        <span class="filter-tag"><i class="feather-user"></i> Employee: {{ $tagEmployee->name }}
                            <a href="{{ $tagUrl(['user_id']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    @if (request('payment_mode'))
                        <span class="filter-tag"><i class="feather-credit-card"></i> Mode: {{ $modeLabel(request('payment_mode')) }}
                            <a href="{{ $tagUrl(['payment_mode']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    @if (request('status'))
                        <span class="filter-tag"><i class="feather-activity"></i> Status: {{ request('status') === 'voided' ? 'Voided' : 'Completed' }}
                            <a href="{{ $tagUrl(['status']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    @if (request('from_date'))
                        <span class="filter-tag"><i class="feather-calendar"></i> From: {{ request('from_date') }}
                            <a href="{{ $tagUrl(['from_date']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    @if (request('to_date'))
                        <span class="filter-tag"><i class="feather-calendar"></i> To: {{ request('to_date') }}
                            <a href="{{ $tagUrl(['to_date']) }}" class="remove-tag"><i class="feather-x"></i></a></span>
                    @endif
                    <a href="{{ route('expense.payments.index') }}" class="filter-tag clear-all"><i class="feather-refresh-cw"></i> Clear All</a>
                </div>
            @endif
        </div>

        {{-- Payments Table --}}
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table" id="paymentTable">
                        <thead>
                            <tr>
                                <th class="col-sr">Sr. No.</th>
                                <th>Expense / Claim #</th>
                                <th>Employee</th>
                                <th>Payment Date</th>
                                <th>Amount</th>
                                <th>Mode</th>
                                <th>Reference</th>
                                <th>Voucher</th>
                                <th>Processed By</th>
                                <th>Status</th>
                                @if (in_array($userRole, ['admin', 'hr']))
                                    <th class="text-center">Actions</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($payments as $row)
                                @php
                                    $fmtDate = fn($d) => $d ? date('d M Y', strtotime($d)) : '-';
                                    $dateText = $row->date_from === $row->date_to
                                        ? $fmtDate($row->date_from)
                                        : $fmtDate($row->date_from) . ' – ' . $fmtDate($row->date_to);
                                @endphp
                                <tr class="{{ $row->is_group ? 'claim-row' : '' }}">
                                    <td class="col-sr">{{ $payments->firstItem() + $loop->index }}</td>
                                    <td>
                                        <span class="code-link">{{ $row->number }}</span>
                                        <div class="employee-email">
                                            {{ $row->requirement_type ? ucfirst($row->requirement_type) : '' }}
                                            @if ($row->is_group)
                                                · {{ $row->expense_count }} {{ \Illuminate\Support\Str::plural('expense', $row->expense_count) }}
                                                @if ($row->payment_count > $row->expense_count)
                                                    · {{ $row->payment_count }} payments
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="employee-info">
                                            <div class="employee-avatar">
                                                {{ strtoupper(substr($row->employee_name ?? 'U', 0, 2)) }}
                                            </div>
                                            <div class="employee-details">
                                                <div class="employee-name">{{ $row->employee_name ?? 'N/A' }}</div>
                                                <div class="employee-email">{{ $row->employee_email ?? '' }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-nowrap">{{ $dateText }}</td>
                                    <td class="fw-bold text-nowrap">₹{{ number_format($row->amount, 2) }}</td>
                                    <td>
                                        @foreach ($row->modes as $mode)
                                            <span class="badge bg-primary">{{ $modeLabel($mode) }}</span>
                                        @endforeach
                                    </td>
                                    <td>{{ $row->references ? implode(', ', $row->references) : '-' }}</td>
                                    <td>
                                        @forelse ($row->vouchers as $voucher)
                                            @if (($bulkEnabled ?? false) && ($canManage ?? false))
                                                <a href="{{ route('expense.vouchers.show', $voucher['batch_id']) }}"
                                                    class="code-link d-block">{{ $voucher['number'] }}</a>
                                            @else
                                                <div>{{ $voucher['number'] }}</div>
                                            @endif
                                        @empty
                                            -
                                        @endforelse
                                    </td>
                                    <td>{{ $row->payers ? implode(', ', $row->payers) : 'N/A' }}</td>
                                    <td>
                                        @if ($row->status === 'voided')
                                            <span class="badge bg-danger" title="{{ $row->void_reason }}">Voided</span>
                                        @elseif ($row->status === 'partly_voided')
                                            <span class="badge bg-warning text-dark">Partly voided</span>
                                        @else
                                            <span class="badge bg-success">Completed</span>
                                        @endif
                                    </td>

                                    @if (in_array($userRole, ['admin', 'hr']))
                                        <td>
                                            @if ($row->is_group)
                                                {{-- a claim: its payments (edit / void each) in the details modal --}}
                                                <div class="d-flex gap-2 justify-content-center flex-nowrap">
                                                    <button type="button" class="action-btn js-claim-payments" title="View payments"
                                                        data-number="{{ $row->number }}" data-employee="{{ $row->employee_name }}"
                                                        data-total="{{ number_format($row->amount, 2) }}"
                                                        data-lines='@json($row->lines)'>
                                                        <i class="feather-eye"></i>
                                                    </button>
                                                </div>
                                            @elseif ($row->status === 'voided')
                                                <div class="text-center text-muted">—</div>
                                            @else
                                                <div class="d-flex gap-2 justify-content-center flex-nowrap">
                                                    <button type="button" class="action-btn" onclick="editPayment({{ $row->payment->id }})"
                                                        title="Edit details">
                                                        <i class="feather-edit-3"></i>
                                                    </button>
                                                    <button type="button" class="action-btn muted"
                                                        onclick="deletePayment({{ $row->payment->id }})" title="Void payment">
                                                        <i class="feather-slash"></i>
                                                    </button>
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ in_array($userRole, ['admin', 'hr']) ? 11 : 10 }}"
                                        class="text-center py-5">
                                        <div class="empty-state">
                                            <i class="feather-credit-card" style="font-size: 44px; color: #cbd5e1;"></i>
                                            <h6 class="mt-3">No Payments Found</h6>
                                            <p class="text-muted mb-0">No payment records match these filters</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($payments->hasPages())
                <x-ui.pagination-footer :paginator="$payments" label="payments" />
            @endif
        </div>
    </div>
@endsection

@section('create-modal')
    {{-- Add Payment Modal (compact). A multi-line claim (GRP-…) is ONE option: paid as one voucher, line by line. --}}
    @php
        // payable expenses → dropdown options; a claim's lines become one option
        $payOptions = function ($list) {
            $list = collect($list);
            $claims = $list->whereNotNull('expense_group_id')->groupBy('expense_group_id')->map(function ($lines, $groupId) {
                $first = $lines->first();
                return [
                    'value' => 'g' . $groupId, 'group' => $groupId,
                    'number' => $first->group->group_number ?? 'Claim',
                    'employee' => $first->user->name ?? '', 'employee_id' => $first->user_id,
                    'amount' => (float) $lines->sum('amount'),
                    'remaining' => (float) $lines->sum(fn($e) => $e->remaining_amount ?? $e->amount),
                    'count' => $lines->count(),
                    'lines' => $lines->sortBy('id')->map(fn($e) => [
                        'number' => $e->expense_number, 'type' => $e->expenseType->name ?? '',
                        'amount' => number_format((float) $e->amount, 2),
                        'remaining' => number_format((float) ($e->remaining_amount ?? $e->amount), 2),
                    ])->values()->all(),
                ];
            });
            $singles = $list->whereNull('expense_group_id')->map(fn($e) => [
                'value' => $e->id, 'group' => '', 'number' => $e->expense_number,
                'employee' => $e->user->name ?? '', 'employee_id' => $e->user_id,
                'amount' => (float) $e->amount, 'remaining' => (float) ($e->remaining_amount ?? $e->amount),
                'count' => 1, 'lines' => [],
            ]);
            return $claims->values()->concat($singles->values());
        };
    @endphp
    <div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content pay-modal">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-16" id="paymentModalTitle">Add Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="paymentForm">
                    @csrf
                    <input type="hidden" name="payment_id" id="payment_id">
                    <input type="hidden" name="expense_group_id" id="expense_group_id">

                    <div class="modal-body py-3">
                        {{-- Payment type: one compact row --}}
                        <div class="pay-type-switch mb-3" role="group" aria-label="Payment type">
                            <button type="button" class="pay-type-btn" id="directPaymentCard" onclick="selectPaymentType('direct')">
                                <i class="feather-user"></i><span>Direct</span>
                            </button>
                            <button type="button" class="pay-type-btn" id="advancePaymentCard" onclick="selectPaymentType('advance')">
                                <span class="rupee-icon">₹</span><span>Advance</span>
                            </button>
                            <button type="button" class="pay-type-btn" id="reimbursementPaymentCard" onclick="selectPaymentType('reimbursement')">
                                <i class="feather-rotate-ccw"></i><span>Reimbursement</span>
                            </button>
                        </div>

                        {{-- Direct --}}
                        <div id="directPaymentSection" style="display: none;">
                            <label class="form-label">Employee <span class="text-danger">*</span></label>
                            <select class="form-control" name="direct_user_id" id="direct_user_id">
                                <option value="">-- Select Employee --</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}" data-name="{{ $employee->name }}">
                                        {{ $employee->name }} ({{ $employee->employee_id }})
                                    </option>
                                @endforeach
                            </select>
                            <div class="pay-note"><i class="feather-info"></i> Added to the employee's balance as an advance.</div>
                        </div>

                        {{-- Advance / Reimbursement: same layout --}}
                        @foreach ([
                            'advance' => ['Advance request', $approvedAdvances ?? [], "Added to the employee's advance balance."],
                            'reimbursement' => ['Reimbursement request', $approvedReimbursements ?? [], "Paid to the employee's reimbursement balance."],
                        ] as $kind => [$label, $list, $note])
                            <div id="{{ $kind }}PaymentSection" style="display: none;">
                                <label class="form-label">{{ $label }} <span class="text-danger">*</span></label>
                                <select class="form-control js-payable" name="{{ $kind }}_expense_id" id="{{ $kind }}_expense_id" data-kind="{{ $kind }}">
                                    <option value="">-- Select {{ strtolower($label) }} --</option>
                                    @foreach ($payOptions($list) as $opt)
                                        <option value="{{ $opt['value'] }}" data-group="{{ $opt['group'] }}"
                                            data-number="{{ $opt['number'] }}" data-employee="{{ $opt['employee'] }}"
                                            data-employee-id="{{ $opt['employee_id'] }}" data-amount="{{ $opt['amount'] }}"
                                            data-remaining="{{ $opt['remaining'] }}" data-count="{{ $opt['count'] }}"
                                            data-lines='@json($opt['lines'])'>
                                            {{ $opt['number'] }}@if ($opt['group']) · {{ $opt['count'] }} {{ \Illuminate\Support\Str::plural('expense', $opt['count']) }}@endif
                                            - {{ $opt['employee'] }} (₹{{ number_format($opt['remaining'], 2) }} remaining)
                                        </option>
                                    @endforeach
                                </select>
                                <div class="pay-summary" id="{{ $kind }}InfoCard" style="display: none;">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="fw-semibold js-sum-number"></div>
                                            <div class="text-muted fs-12 js-sum-employee"></div>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-semibold js-sum-remaining"></div>
                                            <div class="text-muted fs-12 js-sum-total"></div>
                                        </div>
                                    </div>
                                    <table class="table table-sm pay-lines mb-0 mt-2 d-none">
                                        <thead><tr><th>Expense</th><th>Type</th><th class="text-end">Remaining</th></tr></thead>
                                        <tbody></tbody>
                                    </table>
                                    <div class="text-muted fs-12 mt-1 js-sum-hint d-none">A smaller amount is paid line by line, from the first line.</div>
                                </div>
                                <div class="pay-note"><i class="feather-info"></i> {{ $note }}</div>
                            </div>
                        @endforeach

                        {{-- Common fields --}}
                        <div class="row g-2 mt-1">
                            <div class="col-6">
                                <label class="form-label">Payment Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="payment_date" id="payment_date" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Amount <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0.01" class="form-control" name="amount"
                                        id="payment_amount" placeholder="0.00" required>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Payment Mode <span class="text-danger">*</span></label>
                                <select class="form-control" name="payment_mode" id="payment_mode" required>
                                    <option value="">Select Mode</option>
                                    @foreach ($paymentModes as $mode)
                                        <option value="{{ $mode }}">{{ ucwords(str_replace('_', ' ', $mode)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Paid To</label>
                                <input type="text" class="form-control" name="paid_to" id="paid_to">
                            </div>
                            <div class="col-6 js-ref-field">
                                <label class="form-label">Reference Number</label>
                                <input type="text" class="form-control" name="reference_number" id="reference_number">
                            </div>
                            <div class="col-6 js-ref-field">
                                <label class="form-label">Bank Name</label>
                                <input type="text" class="form-control" name="bank_name" id="bank_name">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remarks</label>
                                <textarea class="form-control" name="remarks" id="payment_remarks" rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm" id="paymentSubmitBtn">
                            <i class="feather-save me-1"></i>Save Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- A claim's payments (eye icon on a GRP row): edit / void each payment --}}
    <div class="modal fade" id="claimPaymentsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <div>
                        <h5 class="modal-title fs-16" id="claimPaymentsTitle"></h5>
                        <div class="text-muted fs-12" id="claimPaymentsSub"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr><th>Expense</th><th>Type</th><th>Date</th><th class="text-end">Amount</th><th>Mode</th>
                                    <th>Reference</th><th>Voucher</th><th>Status</th><th class="text-center">Actions</th></tr>
                            </thead>
                            <tbody id="claimPaymentsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Payment Modal --}}
    <div class="modal fade" id="editPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editPaymentForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="payment_id" id="edit_payment_id">

                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Payment Type</label>
                            <div class="alert alert-info mb-0">
                                <i class="feather-info me-2"></i>
                                <span id="edit_payment_type_display"></span>
                            </div>
                        </div>

                        <div id="editExpenseInfoCard" class="expense-info-card mb-3" style="display: none;">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1" id="editExpenseNumber"></h6>
                                    <p class="mb-0 text-muted small" id="editExpenseDetails"></p>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold" id="editExpenseAmount"></div>
                                    <div class="text-muted small" id="editExpenseRemaining"></div>
                                </div>
                            </div>
                        </div>

                        <div id="editDirectPaymentInfo" class="alert alert-info mb-3" style="display: none;">
                            <i class="feather-user me-2"></i>
                            <strong>Employee:</strong> <span id="editEmployeeName"></span>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Payment Date *</label>
                                <input type="date" class="form-control" name="payment_date" id="edit_payment_date"
                                    required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Amount *</label>
                                <input type="number" step="0.01" class="form-control" name="amount"
                                    id="edit_payment_amount" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Payment Mode *</label>
                                <select class="form-control" name="payment_mode" id="edit_payment_mode" required>
                                    <option value="">Select Mode</option>
                                    @foreach ($paymentModes as $mode)
                                        <option value="{{ $mode }}">{{ ucfirst($mode) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Paid To</label>
                                <input type="text" class="form-control" name="paid_to" id="edit_paid_to">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Reference Number</label>
                                <input type="text" class="form-control" name="reference_number"
                                    id="edit_reference_number">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bank Name</label>
                                <input type="text" class="form-control" name="bank_name" id="edit_bank_name">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Remarks</label>
                            <textarea class="form-control" name="remarks" id="edit_payment_remarks" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="editPaymentSubmitBtn">
                            <i class="feather-save me-2"></i>Update Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Delete Confirmation Modal --}}
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center p-4">
                    <i class="feather-alert-triangle text-danger" style="font-size: 48px;"></i>
                    <h5 class="mt-3">Void this payment?</h5>
                    <p class="text-muted">The payment stays on record as <b>voided</b>, its effect on the employee's
                        balance is reversed, and the expense is reopened if it was fully paid.</p>
                    <textarea id="voidReason" class="form-control" rows="2" maxlength="500"
                        placeholder="Reason (required, min 3 characters)"></textarea>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDelete">Void payment</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    @include('client.expense._filter-js')
    <script>
        // Configure toastr
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "3000"
        };

        let currentPaymentId = null;
        let currentPaymentType = 'direct';

        function handlePaymentModeChange() {
            const paymentMode = $('#payment_mode').val();
            const referenceField = $('#reference_number').closest('.js-ref-field');
            const bankField = $('#bank_name').closest('.js-ref-field');

            if (paymentMode === 'cash') {
                referenceField.hide();
                bankField.hide();
                $('#reference_number').val('');
                $('#bank_name').val('');
            } else {
                referenceField.show();
                bankField.show();
            }
        }

        function handleEditPaymentModeChange() {
            const paymentMode = $('#edit_payment_mode').val();
            const referenceField = $('#edit_reference_number').closest('.col-md-6');
            const bankField = $('#edit_bank_name').closest('.col-md-6');

            if (paymentMode === 'cash') {
                referenceField.hide();
                bankField.hide();
                $('#edit_reference_number').val('');
                $('#edit_bank_name').val('');
            } else {
                referenceField.show();
                bankField.show();
            }
        }

        function selectPaymentType(type) {
            currentPaymentType = type;

            // Reset active state on all cards
            $('#directPaymentCard, #advancePaymentCard, #reimbursementPaymentCard').removeClass('active');

            // Hide all sections
            $('#directPaymentSection, #advancePaymentSection, #reimbursementPaymentSection').hide();

            // Remove required from all selects
            $('#advance_expense_id, #reimbursement_expense_id, #direct_user_id').removeAttr('required');

            // Show selected section and set required attributes
            if (type === 'direct') {
                $('#directPaymentCard').addClass('active');
                $('#directPaymentSection').show();
                $('#direct_user_id').prop('required', true);
                $('#payment_amount').removeAttr('max');
                $('#payment_amount').val('');
                $('#advanceInfoCard, #reimbursementInfoCard').hide();
            } else if (type === 'advance') {
                $('#advancePaymentCard').addClass('active');
                $('#advancePaymentSection').show();
                $('#advance_expense_id').prop('required', true);
                $('#payment_amount').removeAttr('max');
                $('#reimbursementInfoCard').hide();
            } else if (type === 'reimbursement') {
                $('#reimbursementPaymentCard').addClass('active');
                $('#reimbursementPaymentSection').show();
                $('#reimbursement_expense_id').prop('required', true);
                $('#advanceInfoCard').hide();
            }

            // Reset amount field, paid_to and the chosen claim
            $('#payment_amount').val('').removeAttr('max');
            $('#paid_to').val('');
            $('#expense_group_id').val('');
            $('#advance_expense_id, #reimbursement_expense_id').val('');
            $('#advanceInfoCard, #reimbursementInfoCard').hide();
        }
        $(document).ready(function() {
            // Set default date to today
            let today = new Date();
            let todayFormatted = today.toISOString().split('T')[0];
            $('#payment_date').val(todayFormatted);

            // Handle payment mode change
            $('#payment_mode').on('change', function() {
                handlePaymentModeChange();
            });

            $('#edit_payment_mode').on('change', function() {
                handleEditPaymentModeChange();
            });

            // Advance / reimbursement selection: a single expense or a whole claim (GRP-…)
            $('.js-payable').on('change', function() {
                const kind = $(this).data('kind');
                const card = $('#' + kind + 'InfoCard');
                const selected = $(this).find(':selected');
                const money = (n) => '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                $('#expense_group_id').val(selected.data('group') || '');
                if (!selected.val()) {
                    card.hide();
                    $('#payment_amount').removeAttr('max').val('');
                    return;
                }

                const remaining = parseFloat(selected.data('remaining'));
                const lines = selected.data('lines') || [];
                const isClaim = !!selected.data('group');

                card.find('.js-sum-number').text(selected.data('number') + (isClaim ? ' · ' + lines.length + (lines.length === 1 ? ' expense' : ' expenses') : ''));
                card.find('.js-sum-employee').text(selected.data('employee'));
                card.find('.js-sum-remaining').text('Remaining ' + money(remaining));
                card.find('.js-sum-total').text('Total ' + money(selected.data('amount')));
                const body = card.find('.pay-lines tbody').empty();
                lines.forEach(function(l) {
                    body.append($('<tr>').append($('<td>').text(l.number), $('<td>').text(l.type || '-'),
                        $('<td class="text-end">').text('₹' + l.remaining)));
                });
                card.find('.pay-lines, .js-sum-hint').toggleClass('d-none', !isClaim);
                card.show();

                $('#payment_amount').attr('max', remaining).val(remaining.toFixed(2));
                $('#paid_to').val(selected.data('employee'));
            });

            // A claim row's payments (eye icon): edit / void each one
            $(document).on('click', '.js-claim-payments', function() {
                const btn = $(this);
                const lines = btn.data('lines') || [];
                $('#claimPaymentsTitle').text(btn.data('number'));
                $('#claimPaymentsSub').text(btn.data('employee') + ' · ₹' + btn.data('total') + ' paid · ' + lines.length + (lines.length === 1 ? ' payment' : ' payments'));
                const body = $('#claimPaymentsBody').empty();
                lines.forEach(function(l) {
                    const voided = l.status === 'voided';
                    const status = voided
                        ? $('<span class="badge bg-danger">').text('Voided').attr('title', l.void_reason || '')
                        : $('<span class="badge bg-success">').text('Completed');
                    const actions = voided ? $('<span class="text-muted">').text('—') : $('<div class="d-flex gap-2 justify-content-center">').append(
                        $('<button type="button" class="action-btn" title="Edit details"><i class="feather-edit-3"></i></button>')
                            .on('click', () => { $('#claimPaymentsModal').modal('hide'); editPayment(l.id); }),
                        $('<button type="button" class="action-btn muted" title="Void payment"><i class="feather-slash"></i></button>')
                            .on('click', () => { $('#claimPaymentsModal').modal('hide'); deletePayment(l.id); }));
                    body.append($('<tr>').toggleClass('text-decoration-line-through text-muted', voided).append(
                        $('<td>').text(l.expense_number), $('<td>').text(l.type || '-'), $('<td class="text-nowrap">').text(l.date),
                        $('<td class="text-end text-nowrap">').text('₹' + l.amount), $('<td>').text(l.mode),
                        $('<td>').text(l.reference || '-'), $('<td>').text(l.voucher || '-'),
                        $('<td>').append(status), $('<td class="text-center">').append(actions)));
                });
                $('#claimPaymentsModal').modal('show');
            });

            // A closed modal ends the "same payment" session — next open gets a fresh key.
            $('#paymentModal').on('hidden.bs.modal', function() {
                window._expensePayKey = null;
            });

            // Direct user selection
            $('#direct_user_id').on('change', function() {
                let selected = $(this).find(':selected');
                if (selected.val()) {
                    let employeeName = selected.data('name');
                    $('#paid_to').val(employeeName);
                }
            });

            // Payment form submission
            // Payment form submission
            $('#paymentForm').on('submit', function(e) {
                e.preventDefault();

                let paymentId = $('#payment_id').val();
                let url = paymentId ?
                    "{{ route('expense.payments.update', '') }}/" + paymentId :
                    "{{ route('expense.payments.store') }}";
                let method = paymentId ? 'PUT' : 'POST';

                // Build form data manually to ensure correct expense_id is sent
                let formData = new FormData(this);

                // Add payment type
                formData.append('payment_type', currentPaymentType);

                // Idempotency key for NEW payments: the same key is re-sent on a
                // double-click / retry of this modal session, so the server records
                // the payment once. Cleared on success and when the modal closes.
                if (!paymentId) {
                    if (!window._expensePayKey) {
                        window._expensePayKey = (window.crypto && crypto.randomUUID) ?
                            crypto.randomUUID() :
                            (Date.now().toString(36) + Math.random().toString(36).slice(2));
                    }
                    formData.append('idempotency_key', window._expensePayKey);
                }

                // Add the correct expense_id based on payment type (a claim is sent as expense_group_id)
                if (currentPaymentType === 'direct' || !$('#expense_group_id').val()) {
                    formData.delete('expense_group_id');
                }
                if ($('#expense_group_id').val() && currentPaymentType !== 'direct') {
                    // the whole claim: nothing else to add
                } else if (currentPaymentType === 'advance') {
                    let advanceExpenseId = $('#advance_expense_id').val();
                    if (advanceExpenseId) {
                        formData.append('expense_id', advanceExpenseId);
                    }
                } else if (currentPaymentType === 'reimbursement') {
                    let reimbursementExpenseId = $('#reimbursement_expense_id').val();
                    if (reimbursementExpenseId) {
                        formData.append('expense_id', reimbursementExpenseId);
                    }
                }

                let btn = $('#paymentSubmitBtn');
                let originalText = btn.html();
                btn.prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-2"></span>Saving...');

                $.ajax({
                    url: url,
                    type: "POST",
                    data: formData,
                    processData: false, // Important for FormData
                    contentType: false, // Important for FormData
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            window._expensePayKey = null;
                            toastr.success(response.message);
                            $('#paymentModal').modal('hide');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            toastr.error(response.message || 'Something went wrong');
                        }
                        btn.prop('disabled', false).html(originalText);
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).html(originalText);
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            let errors = xhr.responseJSON.errors;
                            $.each(errors, (key, value) => toastr.error(value[0]));
                        } else if (xhr.status === 400) {
                            toastr.error(xhr.responseJSON?.message || 'Insufficient balance');
                        } else {
                            toastr.error(xhr.responseJSON?.message || 'Something went wrong');
                        }
                    }
                });
            });
            // Edit payment form submission
            $('#editPaymentForm').on('submit', function(e) {
                e.preventDefault();

                let paymentId = $('#edit_payment_id').val();
                let url = "{{ route('expense.payments.update', '') }}/" + paymentId;

                let btn = $('#editPaymentSubmitBtn');
                let originalText = btn.html();
                btn.prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm me-2"></span>Updating...');

                $.ajax({
                    url: url,
                    type: "POST",
                    data: $(this).serialize() + '&_method=PUT',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            toastr.success(response.message);
                            $('#editPaymentModal').modal('hide');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            toastr.error(response.message || 'Something went wrong');
                        }
                        btn.prop('disabled', false).html(originalText);
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).html(originalText);
                        if (xhr.status === 422) {
                            let errors = xhr.responseJSON.errors;
                            $.each(errors, (key, value) => toastr.error(value[0]));
                        } else {
                            toastr.error(xhr.responseJSON?.message || 'Something went wrong');
                        }
                    }
                });
            });

            // Confirm delete
            $('#confirmDelete').on('click', function() {
                if (!currentPaymentId) return;

                let reason = ($('#voidReason').val() || '').trim();
                if (reason.length < 3) {
                    toastr.error('Please give a reason (at least 3 characters).');
                    return;
                }

                $.ajax({
                    url: "{{ route('expense.payments.destroy', '') }}/" + currentPaymentId,
                    type: "DELETE",
                    data: {
                        reason: reason
                    },
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            toastr.success(response.message);
                            $('#deleteModal').modal('hide');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            toastr.error(response.message);
                            $('#deleteModal').modal('hide');
                        }
                    },
                    error: function(xhr) {
                        toastr.error(xhr.responseJSON?.message || 'Failed to delete payment');
                        $('#deleteModal').modal('hide');
                    }
                });
            });
        });

        function openAddPaymentModal() {
            $('#paymentModalTitle').text('Add Payment');
            $('#paymentForm')[0].reset();
            $('#payment_id').val('');
            $('#advanceInfoCard, #reimbursementInfoCard').hide();
            $('#payment_amount').removeAttr('max');

            let today = new Date();
            let todayFormatted = today.toISOString().split('T')[0];
            $('#payment_date').val(todayFormatted);

            selectPaymentType('direct');
            $('#paymentModal').modal('show');
        }

        function editPayment(id) {
            toastr.info('Fetching payment details...');

            $.ajax({
                url: "{{ route('expense.payments.show', '') }}/" + id,
                type: "GET",
                success: function(response) {
                    if (response.success) {
                        let p = response.data;
                        $('#edit_payment_id').val(p.id);

                        if (p.payment_date) {
                            let date = new Date(p.payment_date);
                            if (!isNaN(date.getTime())) {
                                let year = date.getFullYear();
                                let month = String(date.getMonth() + 1).padStart(2, '0');
                                let day = String(date.getDate()).padStart(2, '0');
                                $('#edit_payment_date').val(year + '-' + month + '-' + day);
                            }
                        }

                        // A posted payment's amount is fixed: to change it, void the payment and record a new one.
                        $('#edit_payment_amount').val(p.amount).prop('readonly', true)
                            .attr('title', 'Void this payment and record a new one to change the amount');
                        $('#edit_payment_mode').val(p.payment_mode);
                        $('#edit_reference_number').val(p.reference_number || '');
                        $('#edit_bank_name').val(p.bank_name || '');
                        $('#edit_paid_to').val(p.paid_to || '');
                        $('#edit_payment_remarks').val(p.remarks || '');

                        if (p.expense_id && p.expense) {
                            if (p.expense.requirement_type === 'advance') {
                                $('#edit_payment_type_display').text('Advance Payment - ' + (p.expense
                                    .expense_number || 'N/A'));
                            } else if (p.expense.requirement_type === 'reimbursement') {
                                $('#edit_payment_type_display').text('Reimbursement Payment - ' + (p.expense
                                    .expense_number || 'N/A'));
                            } else {
                                $('#edit_payment_type_display').text('Expense Payment - ' + (p.expense
                                    .expense_number || 'N/A'));
                            }

                            $('#editExpenseNumber').text('Expense: ' + (p.expense.expense_number || 'N/A'));
                            $('#editExpenseDetails').text('Employee: ' + (p.expense.user?.name || 'N/A'));
                            $('#editExpenseAmount').text('Amount: ₹' + parseFloat(p.expense.amount || 0)
                                .toFixed(2));

                            let paid = parseFloat(p.amount);
                            let total = parseFloat(p.expense.amount || 0);
                            let remaining = total - paid;
                            $('#editExpenseRemaining').text('Remaining: ₹' + remaining.toFixed(2));

                            $('#editExpenseInfoCard').show();
                            $('#editDirectPaymentInfo').hide();
                            $('#edit_payment_amount').attr('max', total);
                        } else {
                            $('#edit_payment_type_display').text('Direct Payment');
                            $('#editEmployeeName').text(p.employee_name || 'N/A');
                            $('#editDirectPaymentInfo').show();
                            $('#editExpenseInfoCard').hide();
                            $('#edit_payment_amount').removeAttr('max');
                        }

                        handleEditPaymentModeChange();
                        $('#editPaymentModal').modal('show');
                        toastr.clear();
                    } else {
                        toastr.error(response.message || 'Failed to load payment details');
                    }
                },
                error: function(xhr) {
                    if (xhr.status === 404) {
                        toastr.error('Payment not found');
                    } else if (xhr.status === 403) {
                        toastr.error('You are not authorized to view this payment');
                    } else {
                        toastr.error('Failed to fetch payment details. Please try again.');
                    }
                }
            });
        }

        function deletePayment(id) {
            currentPaymentId = id;
            $('#voidReason').val('');
            $('#deleteModal').modal('show');
        }

        $('#paymentModal').on('hidden.bs.modal', function() {
            $('#paymentForm')[0].reset();
            $('#payment_id').val('');
            $('#advanceInfoCard, #reimbursementInfoCard').hide();
            $('.is-invalid').removeClass('is-invalid');
            selectPaymentType('direct');
        });

        $('#editPaymentModal').on('hidden.bs.modal', function() {
            $('#editPaymentForm')[0].reset();
            $('.is-invalid').removeClass('is-invalid');
        });

        $('#deleteModal').on('hidden.bs.modal', function() {
            currentPaymentId = null;
        });
    </script>
@endsection
