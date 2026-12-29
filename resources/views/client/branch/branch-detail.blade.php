@extends('client.layout.master')

@section('style')
    <style>
        .employee-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0D6EFD, #0D6EFD);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
            flex-shrink: 0;
        }

        .br-detail-badge {
            padding: 3px 10px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .2px;
        }

        .badge-active { background: #3b82f6; color: #fff; }
        .badge-inactive { background: #0D6EFD; color: #fff; }

        .personal-info .input-group-text {
            background: #EFF6FF;
            color: #0D6EFD;
            border-color: #dfe5f0;
        }

        .personal-info .form-control[readonly] {
            background: #f8fafc;
            border-color: #dfe5f0;
            color: #1a2236;
        }

        .customers-nav-tabs .nav-link.active {
            color: #0D6EFD;
            border-color: #dfe5f0 #dfe5f0 #fff;
        }

        .customers-nav-tabs .nav-link { color: #6b7385; }

        #membersTable .badge.bg-success { background-color: #3b82f6 !important; }
        #membersTable .badge.bg-danger { background-color: #0D6EFD !important; }

        .compact-modal .modal-header .fs-18 { font-size: 13px !important; }
        .compact-modal .form-group { margin-bottom: 0; }
        .compact-modal .form-control,
        .compact-modal .form-check-label { font-size: 11.5px; }
    </style>
@endsection

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Branch Management" current="Branch Details" :crumbs="[['label' => 'Branch', 'url' => route('branch.index')]]">
        <x-slot:actions>
            <span class="br-detail-badge {{ $branch->status ? 'badge-active' : 'badge-inactive' }}">
                {{ $branch->status ? 'Active' : 'Inactive' }}
            </span>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="main-content" style="padding: 20px !important;">
        <div class="row">
            <div class="col-lg-12">
                <div class="card border-top-0">
                    <div class="card-header p-0">
                        <ul class="nav nav-tabs flex-wrap w-100 text-center customers-nav-tabs" id="myTab" role="tablist">
                            <li class="nav-item flex-fill border-top" role="presentation">
                                <a href="javascript:void(0);" class="nav-link active" data-bs-toggle="tab"
                                    data-bs-target="#profileTab" role="tab">Branch Information</a>
                            </li>
                        </ul>
                    </div>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="profileTab" role="tabpanel">
                            <div class="card-body personal-info">
                                <div class="mb-4 d-flex align-items-center justify-content-between">
                                    <h5 class="fw-bold mb-0 me-4">
                                        <span class="d-block mb-2">Branch Information:</span>
                                        <span class="fs-12 fw-normal text-muted text-truncate-1-line">Read-only
                                            overview — use the edit icon on the Branch card to update these
                                            details.</span>
                                    </h5>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Branch Name: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-home"></i></div>
                                            <input type="text" value="{{ $branch->name }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Branch Manager: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-user"></i></div>
                                            <input type="text" value="{{ $branch->branchHead->name ?? 'N/A' }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Address: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-map-pin"></i></div>
                                            <textarea class="form-control" readonly rows="2">{{ $branch->address }}</textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">City / State / Country: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-globe"></i></div>
                                            <input type="text" value="{{ collect([$branch->city, $branch->state, $branch->country])->filter()->implode(', ') ?: 'N/A' }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Postal Code: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-hash"></i></div>
                                            <input type="text" value="{{ $branch->postal_code ?? 'N/A' }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Phone: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-phone"></i></div>
                                            <input type="text" value="{{ $branch->phone ?? 'N/A' }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Email: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-mail"></i></div>
                                            <input type="text" value="{{ $branch->email ?? 'N/A' }}" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-lg-3">
                                        <label class="fw-semibold">Description: </label>
                                    </div>
                                    <div class="col-lg-9">
                                        <div class="input-group">
                                            <div class="input-group-text"><i class="feather-file-text"></i></div>
                                            <textarea class="form-control" readonly rows="3">{{ $branch->description }}</textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card-body personal-info">
                                <div class="mb-4 d-flex align-items-center justify-content-between">
                                    <h5 class="fw-bold mb-0 me-4">
                                        <span class="d-block mb-2">Branch Members:</span>
                                        <span class="fs-12 fw-normal text-muted text-truncate-1-line">
                                            Total Members: {{ $users->count() }}
                                        </span>
                                    </h5>
                                    @if ($canManage && $branch->status)
                                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#orgAddModal">
                                            <i class="feather-plus me-2"></i>Add Employees
                                        </button>
                                    @endif
                                </div>

                                <div class="row mb-4 align-items-center">
                                    <div class="col-12">
                                        <div class="table-responsive">
                                            <table class="table table-hover" id="membersTable">
                                                <thead>
                                                    <tr>
                                                        <th>Sr. No.</th>
                                                        <th class="text-start">Employee</th>
                                                        <th class="text-center">Designation</th>
                                                        <th class="text-center">Reporting Head</th>
                                                        <th class="text-center">Joining Date</th>
                                                        <th class="text-center">Status</th>
                                                        @if ($canManage)
                                                            <th class="text-center">Action</th>
                                                        @endif
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse($users as $employee)
                                                        <tr>
                                                            <td>{{ $loop->iteration }}</td>
                                                            <td>
                                                                <div class="d-flex align-items-center gap-2">
                                                                    <div class="avatar-image" style="width: 32px; height: 32px;">
                                                                        <div class="employee-avatar">
                                                                            {{ strtoupper(substr($employee->name, 0, 2)) }}
                                                                        </div>
                                                                    </div>
                                                                    <div>
                                                                        <span class="d-block fw-medium">{{ $employee->name }}
                                                                            <small>({{ $employee->employee_id }})</small></span>
                                                                        <span class="fs-11 text-muted">{{ $employee->email }}</span>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td class="text-center">
                                                                {{ $employee->jobDetails->designation->name ?? ($employee->jobDetails->Designation->name ?? 'N/A') }}
                                                            </td>
                                                            <td class="text-center">
                                                                {{ $employee->head_names }}
                                                            </td>
                                                            <td class="text-center">
                                                                @if ($employee->jobDetails && $employee->jobDetails->joining_date)
                                                                    <span class="fw-medium">{{ \Carbon\Carbon::parse($employee->jobDetails->joining_date)->format('d M Y') }}</span>
                                                                    <span class="fs-11 text-muted d-block">{{ \Carbon\Carbon::parse($employee->jobDetails->joining_date)->diffForHumans() }}</span>
                                                                @else
                                                                    N/A
                                                                @endif
                                                            </td>
                                                            <td class="text-center">
                                                                @if ($employee->status == 1)
                                                                    <span class="badge bg-success">Active</span>
                                                                @else
                                                                    <span class="badge bg-danger">Inactive</span>
                                                                @endif
                                                            </td>
                                                            @if ($canManage)
                                                                <td class="text-center">
                                                                    @if ($employee->role !== 'admin')
                                                                        <button type="button" class="action-btn danger js-org-remove" title="Remove" aria-label="Remove {{ $employee->name }}"
                                                                            data-user="{{ $employee->id }}" data-name="{{ $employee->name }}"><i class="feather-user-minus"></i></button>
                                                                    @endif
                                                                </td>
                                                            @endif
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="7" class="text-center text-muted py-4">
                                                                <i class="feather-users fs-1 d-block mb-2"></i>
                                                                No members found in this branch.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('create-modal')
    @if ($canManage)
        @include('client.partials.org-members', ['field' => 'branch', 'group' => $branch])
    @endif
@endsection

@section('script-area')
    @if ($canManage)
        <script src="{{ asset('assets/js/org-members.js') }}?v={{ filemtime(public_path('assets/js/org-members.js')) }}"></script>
    @endif
@endsection
