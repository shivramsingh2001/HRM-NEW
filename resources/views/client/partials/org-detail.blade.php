{{--
    Body of the department / designation / branch / group company detail pages: small information cards and the members table.
    $field ('department' | 'designation' | 'branch' | 'company'), $group (the record), $users, $canManage, $canRemove (default: $canManage),
    $cards: list of [icon, label, value], $notes: the same for longer texts (full width, shown only when filled). Add / Remove popups: client/partials/org-members
--}}
@php $other = $field === 'designation' ? 'Department' : 'Designation'; $canRemove ??= $canManage; @endphp
<style>
    .org-detail { padding: 12px !important; }
    .org-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; margin-bottom: 8px; }
    @media (min-width: 1200px) { .org-cards.is-many { grid-template-columns: repeat(4, 1fr); } }
    .org-card { display: flex; align-items: center; gap: 8px; min-width: 0; padding: 8px 10px; background: #fff; border: 1px solid #eaeef5; border-radius: 8px; }
    .org-card-icon { flex: none; width: 28px; height: 28px; border-radius: 7px; background: #EFF6FF; color: #0D6EFD; font-size: 13px; display: flex; align-items: center; justify-content: center; }
    .org-card-label { font-size: 10px; line-height: 1.3; color: #64748b; }
    .org-card-value { font-size: 12.5px; line-height: 1.35; font-weight: 600; color: #0f172a; overflow-wrap: anywhere; }
    .org-card-text { font-size: 11.5px; font-weight: 400; color: #475569; white-space: pre-line; }
    .org-members-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px; border-bottom: 1px solid #eaeef5; }
    .org-members-head h2 { font-size: 13px; font-weight: 600; margin: 0; color: #0f172a; }
    #membersTable th, #membersTable td { padding: 6px 12px !important; font-size: 11.5px; vertical-align: middle; }
    #membersTable th { font-size: 10px; }
    #membersTable .org-email { font-size: 10.5px; color: #64748b; }
    .org-avatar { flex: none; width: 28px; height: 28px; border-radius: 50%; background: #0D6EFD; color: #fff; font-size: 10.5px; font-weight: 600; display: flex; align-items: center; justify-content: center; }
</style>
<div class="main-content org-detail">
    <div class="org-cards {{ count($cards) > 4 ? 'is-many' : '' }}">
        @foreach ($cards as [$icon, $label, $value])
            <div class="org-card">
                <span class="org-card-icon"><i class="feather-{{ $icon }}"></i></span>
                <div class="min-w-0">
                    <div class="org-card-label">{{ $label }}</div>
                    <div class="org-card-value">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </div>
    @foreach ([...($notes ?? []), ['file-text', 'Description', $group->description]] as [$icon, $label, $text])
        @if (filled($text))
            <div class="org-card mb-2">
                <span class="org-card-icon"><i class="feather-{{ $icon }}"></i></span>
                <div class="min-w-0">
                    <div class="org-card-label">{{ $label }}</div>
                    <div class="org-card-value org-card-text">{{ $text }}</div>
                </div>
            </div>
        @endif
    @endforeach

    <div class="card mb-2">
        <div class="org-members-head">
            <div>
                <h2>{{ ucfirst($field) }} Members</h2>
                <span class="org-card-label">Total Members: {{ $users->count() }}</span>
            </div>
            @if ($canManage && $group->status)
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#orgAddModal">
                    <i class="feather-plus me-1"></i>Add Employees
                </button>
            @endif
        </div>
        <x-ui.data-table class="mb-0" id="membersTable">
            <thead>
                <tr>
                    <th>Sr. No.</th>
                    <th>Employee</th>
                    <th>{{ $other }}</th>
                    <th>Reporting Head</th>
                    <th>Joining Date</th>
                    <th>Status</th>
                    @if ($canRemove)
                        <th class="text-center">Action</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $employee)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="org-avatar">{{ mb_strtoupper(mb_substr($employee->name, 0, 2)) }}</span>
                                <div>
                                    <div class="fw-semibold">{{ $employee->name }}@if ($employee->employee_id) <small class="fw-medium">( {{ $employee->employee_id }} )</small>@endif</div>
                                    <div class="org-email">{{ $employee->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td>{{ $employee->jobDetails?->{$other}?->name ?? '—' }}</td>
                        <td>{{ $employee->head_names }}</td>
                        <td class="text-nowrap">{{ $employee->jobDetails?->joining_date ? \Carbon\Carbon::parse($employee->jobDetails->joining_date)->format('d M Y') : '—' }}</td>
                        <td><x-ui.status-badge :status="$employee->status ? 'active' : 'inactive'" /></td>
                        @if ($canRemove)
                            <td class="text-center">
                                @if ($employee->role !== 'admin')
                                    <button type="button" class="action-btn danger js-org-remove" title="Remove" aria-label="Remove {{ $employee->name }}"
                                        data-user="{{ $employee->id }}" data-name="{{ $employee->name }}"><i class="feather-user-minus"></i></button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="users" title="No members in this {{ $field }}" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.data-table>
    </div>
</div>
