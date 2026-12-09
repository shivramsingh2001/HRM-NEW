@extends('client.layout.master')

{{-- Attendance → Penalty Review (half-day plan Phase 5): days that lost pay, decided by HR / approvers. PenaltyReviewController. --}}

@section('style')
    <style>
        .pr-table th, .pr-table td { font-size: 12px; padding: 8px 10px; vertical-align: middle; }
        .pr-table .sub { font-size: 11px; color: #64748b; }
        .pr-chip { display: inline-block; font-size: 10.5px; font-weight: 600; padding: 2px 8px; border-radius: 10px; white-space: nowrap; }
        .pr-half { background: #fef9c3; color: #a16207; }
        .pr-absent { background: #fee2e2; color: #b91c1c; }
        .pr-waiver { background: #dcfce7; color: #15803d; }
        .pr-leave_debit { background: #EFF6FF; color: #0D6EFD; }
        .pr-keep { background: #f1f5f9; color: #475569; }
        .pr-bal { font-size: 11px; color: #475569; }
        .pr-bulk { position: sticky; bottom: 0; background: #fff; border-top: 1px solid #e2e8f0; padding: 10px 12px; z-index: 5; }
    </style>
@endsection

@section('content-area')
    @php
        $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
        $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y');
        $typeLabel = ['waiver' => 'Waived', 'leave_debit' => 'From leave', 'keep' => 'Deduction kept'];
        $sourceLabel = ['hr' => 'HR', 'auto' => 'Policy', 'request' => 'Request'];
    @endphp
    <x-ui.page-header class="content-area-header sticky-top" title="Penalty Review" :crumbs="[['label' => 'Attendance']]">
        <x-slot:actions>
            @unless ($locked)
                <form method="POST" action="{{ route('penalty-review.finalize', request()->query()) }}" class="m-0"
                      onsubmit="return confirm('Take this month\'s penalty days from leave now, per the Penalty-from-leave policy?');">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="feather-check-square me-1"></i> Finalize month</button>
                </form>
            @endunless
        </x-slot:actions>
    </x-ui.page-header>

    <div class="content-area-body" style="padding: 20px !important;">
        <div class="row g-2 mb-2">
            <div class="col-6 col-md-3"><x-ui.stat-card icon="alert-circle" label="Days to review" value="{{ count($pending) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="minus-circle" label="Unpaid days at stake" value="{{ $num(collect($pending)->sum('lost')) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="check-circle" label="Decided this month" value="{{ count($decided) }}" /></div>
            <div class="col-6 col-md-3"><x-ui.stat-card icon="inbox" label="Requests waiting" value="{{ $requests->count() }}" /></div>
        </div>

        @if (session('success'))
            <div class="alert alert-success py-2" style="font-size:12px;">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger py-2" style="font-size:12px;">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger py-2" style="font-size:12px;">{{ $errors->first() }}</div>
        @endif
        @if ($locked)
            <div class="alert alert-warning py-2" style="font-size:12px;">{{ $monthLabel }} is locked for payroll — reopen it to change its days.</div>
        @endif

        <x-ui.filter-card title="Filter" :clear-url="request()->query() ? route('penalty-review.index') : null">
            <form action="{{ route('penalty-review.index') }}" method="GET" id="prFilter">
                <div class="filter-row">
                    <div class="filter-item">
                        <input type="month" name="month" value="{{ $month }}" max="{{ now()->format('Y-m') }}" class="form-control-sm-custom pr-auto" aria-label="Month">
                    </div>
                    <div class="filter-item">
                        <select name="user_id" class="form-control-sm-custom pr-auto" aria-label="Employee">
                            <option value="">All employees</option>
                            @foreach ($employeeOptions as $e)
                                <option value="{{ $e->id }}" @selected((string) request('user_id') === (string) $e->id)>{{ $e->name }}{{ $e->employee_id ? " ({$e->employee_id})" : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('client.report.partials.employee-filters', ['selectClass' => 'form-control-sm-custom pr-auto', 'except' => ['location']])
                </div>
            </form>
        </x-ui.filter-card>

        <div class="card stretch stretch-full">
            <div class="card-header p-0">
                <ul class="nav nav-tabs card-header-tabs m-0 px-2" role="tablist">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#prPending" role="tab"><i class="feather-alert-circle me-1"></i>To review ({{ count($pending) }})</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#prDecided" role="tab"><i class="feather-check-circle me-1"></i>Decided ({{ count($decided) }})</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#prRequests" role="tab"><i class="feather-inbox me-1"></i>Waiver &amp; short leave requests ({{ $requests->count() }})</a></li>
                </ul>
            </div>
            <div class="tab-content">
                {{-- Days that lost pay --}}
                <div class="tab-pane fade show active" id="prPending" role="tabpanel">
                    @if (count($pending) === 0)
                        <x-ui.empty-state icon="check-circle" title="Nothing to review" subtitle="No half days or absences without a decision in {{ $monthLabel }}." />
                    @else
                        <form method="POST" action="{{ route('penalty-review.act') }}" id="prBulkForm">
                            @csrf
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 pr-table">
                                    <thead>
                                        <tr>
                                            <th style="width:30px;">@unless ($locked)<input type="checkbox" class="form-check-input" id="prAll" aria-label="Tick all">@endunless</th>
                                            <th>Employee</th>
                                            <th>Date</th>
                                            <th>Day</th>
                                            <th>Why</th>
                                            <th>Unpaid</th>
                                            <th>Leave balance</th>
                                            <th class="text-end">Decide</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($pending as $row)
                                            @php $key = $row['user_id'].'|'.$row['date']; @endphp
                                            <tr>
                                                <td>@unless ($locked)<input type="checkbox" class="form-check-input pr-tick" name="days[]" value="{{ $key }}" aria-label="Tick">@endunless</td>
                                                <td>{{ $row['name'] }}<div class="sub">{{ $row['employee_id'] }}</div></td>
                                                <td>{{ \Carbon\Carbon::parse($row['date'])->format('d M, D') }}</td>
                                                <td><span class="pr-chip {{ $row['status'] === 'half_day' ? 'pr-half' : 'pr-absent' }}">{{ $row['status'] === 'half_day' ? 'Half day' : 'Absent' }}</span></td>
                                                <td>{{ $row['reason'] }}</td>
                                                <td>{{ $num($row['lost']) }} day</td>
                                                <td class="pr-bal">
                                                    @forelse ($row['balances'] as $typeId => $bal)
                                                        @if (isset($leaveTypes[$typeId])){{ $leaveTypes[$typeId] }} {{ $num($bal) }}@if (! $loop->last), @endif @endif
                                                    @empty
                                                        <span class="text-muted">No leave left</span>
                                                    @endforelse
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    @unless ($locked)
                                                        <button type="button" class="btn btn-sm btn-light-brand pr-one" data-day="{{ $key }}" data-action="waive" title="Pay this day in full">Waive</button>
                                                        <button type="button" class="btn btn-sm btn-light-brand pr-one" data-day="{{ $key }}" data-action="leave" title="Take it from a leave balance">From leave</button>
                                                        <button type="button" class="btn btn-sm btn-light pr-one" data-day="{{ $key }}" data-action="keep" title="Keep the salary cut; never taken from leave">Keep</button>
                                                    @endunless
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @unless ($locked)
                                <div class="pr-bulk d-flex align-items-center flex-wrap gap-2">
                                    <span style="font-size:12px;"><strong id="prCount">0</strong> ticked</span>
                                    <select name="action" class="form-control-sm-custom" id="prAction" aria-label="Action" style="max-width:180px;">
                                        <option value="waive">Waive (pay in full)</option>
                                        <option value="leave">Take from leave</option>
                                        <option value="keep">Keep deduction</option>
                                    </select>
                                    <select name="leave_type_id" class="form-control-sm-custom" id="prLeaveType" aria-label="Leave type" style="max-width:180px;">
                                        <option value="">Leave type…</option>
                                        @foreach ($leaveTypes as $typeId => $typeName)
                                            <option value="{{ $typeId }}">{{ $typeName }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="reason" maxlength="300" class="form-control-sm-custom" placeholder="Reason (optional)" style="max-width:260px;">
                                    <button type="submit" class="btn btn-sm btn-primary" id="prApply" disabled>Apply to ticked</button>
                                </div>
                            @endunless
                        </form>
                    @endif
                </div>

                {{-- Already decided this month --}}
                <div class="tab-pane fade" id="prDecided" role="tabpanel">
                    @if (count($decided) === 0)
                        <x-ui.empty-state icon="inbox" title="No decisions yet" subtitle="Waived, from-leave and kept days of {{ $monthLabel }} show here." />
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 pr-table">
                                <thead><tr><th>Employee</th><th>Date</th><th>Decision</th><th>Days</th><th>By</th><th>Note</th><th class="text-end"></th></tr></thead>
                                <tbody>
                                    @foreach ($decided as $a)
                                        <tr>
                                            <td>{{ $a['name'] }}<div class="sub">{{ $a['employee_id'] }}</div></td>
                                            <td>{{ \Carbon\Carbon::parse($a['date'])->format('d M, D') }}</td>
                                            <td><span class="pr-chip pr-{{ $a['type'] }}">{{ $typeLabel[$a['type']] ?? $a['type'] }}{{ $a['leave_type'] ? ' · '.$a['leave_type'] : '' }}</span></td>
                                            <td>{{ $num($a['fraction']) }}</td>
                                            <td>{{ $sourceLabel[$a['source']] ?? $a['source'] }}</td>
                                            <td class="sub" style="max-width:320px;white-space:normal;">{{ $a['reason'] }}</td>
                                            <td class="text-end">
                                                @unless ($locked)
                                                    <form method="POST" action="{{ route('penalty-review.undo', $a['id']) }}" class="m-0" onsubmit="return confirm('Undo this decision?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-light">Undo</button>
                                                    </form>
                                                @endunless
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                {{-- Late waiver / short leave requests --}}
                <div class="tab-pane fade" id="prRequests" role="tabpanel">
                    @if ($requests->isEmpty())
                        <x-ui.empty-state icon="inbox" title="No requests waiting" subtitle="Employees ask for late waivers and short leave from the mobile app." />
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 pr-table">
                                <thead><tr><th>Employee</th><th>Request</th><th>Date</th><th>Details</th><th>Reason</th><th class="text-end">Decide</th></tr></thead>
                                <tbody>
                                    @foreach ($requests as $r)
                                        <tr>
                                            <td>{{ $r->user?->name }}<div class="sub">{{ $r->user?->employee_id }}</div></td>
                                            <td>{{ \App\Models\AttendanceDayRequest::KINDS[$r->kind] ?? $r->kind }}</td>
                                            <td>{{ $r->date->format('d M, D') }}</td>
                                            <td>{{ $r->kind === 'short_leave' ? ($r->side === 'late' ? 'Arrive' : 'Leave').' '.$r->minutes.' min '.($r->side === 'late' ? 'late' : 'early') : '—' }}</td>
                                            <td class="sub" style="max-width:280px;white-space:normal;">{{ $r->reason }}</td>
                                            <td class="text-end text-nowrap">
                                                @foreach (['approved' => ['Approve', 'btn-primary'], 'rejected' => ['Reject', 'btn-light']] as $act => [$label, $cls])
                                                    <form method="POST" action="{{ route('penalty-review.decide', $r->id) }}" class="d-inline m-0">
                                                        @csrf
                                                        <input type="hidden" name="action" value="{{ $act }}">
                                                        <button type="submit" class="btn btn-sm {{ $cls }}">{{ $label }}</button>
                                                    </form>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <script>
        (function () {
            document.querySelectorAll('.pr-auto').forEach(el => el.addEventListener('change', () => document.getElementById('prFilter').submit()));
            const form = document.getElementById('prBulkForm');
            if (!form) return;
            const ticks = () => form.querySelectorAll('.pr-tick:checked').length;
            const sync = () => {
                const n = ticks();
                const count = document.getElementById('prCount');
                const apply = document.getElementById('prApply');
                if (count) count.textContent = n;
                if (apply) apply.disabled = n === 0;
                const lt = document.getElementById('prLeaveType');
                const action = document.getElementById('prAction');
                if (lt && action) lt.style.display = action.value === 'leave' ? '' : 'none';
            };
            form.addEventListener('change', sync);
            const all = document.getElementById('prAll');
            if (all) all.addEventListener('change', () => { form.querySelectorAll('.pr-tick').forEach(cb => cb.checked = all.checked); sync(); });
            // A row button decides just that day with the bottom bar's leave type / reason.
            form.querySelectorAll('.pr-one').forEach(btn => btn.addEventListener('click', () => {
                const lt = document.getElementById('prLeaveType');
                if (btn.dataset.action === 'leave' && lt && !lt.value) {
                    document.getElementById('prAction').value = 'leave';
                    sync();
                    lt.focus();
                    if (window.toastr) toastr.info('Choose the leave type at the bottom, then press "From leave" again.');
                    return;
                }
                form.querySelectorAll('.pr-tick').forEach(cb => cb.checked = cb.value === btn.dataset.day);
                document.getElementById('prAction').value = btn.dataset.action;
                form.submit();
            }));
            sync();
        })();
    </script>
@endsection
