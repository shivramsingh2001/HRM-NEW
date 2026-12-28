@extends('client.layout.master')

@section('style')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <style>
        .fin-table th, .fin-table td { font-size: 12px; padding: 8px 10px; vertical-align: middle; }
        .fin-table .fin-name { font-weight: 600; color: #0f172a; }
        .fin-sub { font-size: 11px; color: #64748b; }
        .fin-access .badge { font-weight: 500; }
        .fin-actions { display: inline-flex; gap: 4px; }
        .fin-actions .action-btn { width: 28px; height: 28px; }
    </style>
@endsection

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Finance Team">
        <x-slot:actions>
            <button type="button" class="btn btn-primary btn-sm" onclick="openFinanceMember()"><i class="feather-plus me-1"></i> Add Member</button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="card stretch stretch-full">
            <div class="card-body p-0">
                <x-ui.data-table class="fin-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Finance Level</th>
                            <th>Reports To</th>
                            <th>Can Do</th>
                            <th>Status</th>
                            <th class="text-center" style="width:1%;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($members as $member)
                            @php
                                $isManager = $member->level === \App\Models\FinanceMember::MANAGER;
                                $isActive = $member->status === 'active';
                                $blocked = ! $member->user || (string) $member->user->status !== '1'
                                    ? 'This employee is inactive, so the finance access does not work.'
                                    : (in_array($member->user->role, \App\Services\Finance\FinanceAccess::ELIGIBLE_ROLES, true) ? null
                                        : 'The role is now '.strtoupper($member->user->role).', so the finance access does not apply.');
                                $memberJson = $member->only(['id', 'level', 'finance_manager_id', 'can_view_salary', 'can_settle', 'can_export'])
                                    + ['name' => $member->user->name ?? '—'];
                            @endphp
                            <tr>
                                <td>
                                    <div class="fin-name">{{ $member->user->name ?? '—' }}</div>
                                    <div class="fin-sub">{{ $member->user->employee_id ?? '' }}</div>
                                </td>
                                <td>{{ \App\Models\FinanceMember::LEVELS[$member->level] ?? $member->level }}</td>
                                <td>{{ $isManager ? '—' : ($member->financeManager->name ?? 'All Finance Managers') }}</td>
                                <td class="fin-access">
                                    <span class="badge bg-light text-dark">Expenses</span>
                                    @if ($member->can_view_salary)<span class="badge bg-light text-dark">Salaries</span>@endif
                                    @if ($member->can_settle)<span class="badge bg-light text-dark">Settle payments</span>@endif
                                    @if ($member->can_export)<span class="badge bg-light text-dark">Reports</span>@endif
                                    @if ($isManager)<span class="badge bg-light text-dark">Manage team</span>@endif
                                </td>
                                <td>
                                    <x-ui.status-badge :status="$member->status" />
                                    @if ($blocked && $isActive)
                                        <div class="fin-sub text-danger">{{ $blocked }}</div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if ($canManageManagers || ! $isManager)
                                        <div class="fin-actions">
                                            <button type="button" class="action-btn" title="Edit" data-member="{{ json_encode($memberJson) }}"
                                                onclick="openFinanceMember(JSON.parse(this.dataset.member))"><i class="feather-edit-2"></i></button>
                                            <button type="button" class="action-btn {{ $isActive ? 'warning' : 'success' }}"
                                                title="{{ $isActive ? 'Switch off access' : 'Switch on access' }}"
                                                onclick="setFinanceStatus({{ $member->id }}, '{{ $isActive ? 'inactive' : 'active' }}')">
                                                <i class="feather-{{ $isActive ? 'pause-circle' : 'play-circle' }}"></i></button>
                                        </div>
                                    @else
                                        <span class="fin-sub">Admin only</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state icon="briefcase" title="No finance team yet"
                                        :subtitle="$canManageManagers ? 'Start by adding a Finance Manager.' : 'Add a Finance Employee to get started.'" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </x-ui.data-table>
            </div>
        </div>

        @if ($canEditSettings)
            <div class="card stretch stretch-full mt-3">
                <div class="card-body">
                    <h6 class="mb-3">Finance Settings</h6>
                    <form method="POST" action="{{ route('finance.settings.update') }}">
                        @csrf
                        @method('PUT')
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="fw-semibold" style="font-size:11.5px;" for="financeStart">Start Month</label>
                                <input type="month" class="form-control" id="financeStart" name="start_month" placeholder="YYYY-MM"
                                    value="{{ old('start_month', $settings['start_month']) }}">
                                <small class="fin-sub">Salaries and expenses from this month go through Finance. Older ones keep the current flow. Leave empty if Finance has not started.</small>
                            </div>
                            <div class="col-md-8 mb-3">
                                <input type="hidden" name="allow_same_person" value="0">
                                <div class="form-check mt-md-4">
                                    <input type="checkbox" class="form-check-input" id="financeSame" name="allow_same_person" value="1" @checked(old('allow_same_person', $settings['allow_same_person']))>
                                    <label class="form-check-label" style="font-size:12px;" for="financeSame">Allow the same person to verify and settle a payment</label>
                                </div>
                                <small class="fin-sub">For small teams only. When off, a second person must settle what the first one verified.</small>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Save Settings</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection

@section('create-modal')
    @include('client.finance.partials.member-drawer')
@endsection

@section('script-area')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    @stack('finance-scripts')
@endsection
