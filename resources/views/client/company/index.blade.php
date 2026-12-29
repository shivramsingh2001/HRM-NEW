@extends('client.layout.master')

@section('style')
    <style>
        .gc-company { display: flex; align-items: center; gap: 8px; }
        .gc-logo { width: 32px; height: 32px; flex: none; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; object-fit: contain;
            display: inline-flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; color: #0D6EFD; }
        .gc-sub { font-size: 10.5px; color: #64748b; }
        #orgList .gc-place { max-width: 190px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gc-main { background: #EFF6FF; color: #0D6EFD; border-radius: 10px; padding: 1px 7px; font-size: 9.5px; font-weight: 600; margin-left: 4px; }
    </style>
@endsection

@php
    // What org-list.js searches, filters and sorts by (escaped here: the attribute bag does not).
    $itemData = fn ($company) => new \Illuminate\View\ComponentAttributeBag(collect([
        'name' => mb_strtolower($company->name),
        'search' => mb_strtolower(implode(' ', [$company->name, $company->legal_name, $company->city, $company->state, $company->gstnumber, $company->pannumber])),
        'status' => $company->status ? 1 : 0,
        'employees' => (int) $company->employees_count,
    ])->mapWithKeys(fn ($value, $key) => ['data-'.$key => e((string) $value)])->all());
    // What the edit form is filled with (group-companies.js).
    $formData = fn ($company) => $company->only(['id', 'name', 'legal_name', 'email', 'phone', 'address', 'city', 'state', 'pincode', 'gstnumber',
        'pannumber', ...\App\Services\Company\GroupCompanies::NUMBERS]) + ['main' => $company->isdefault, 'logo_url' => file_url($company->logo, 'tenant_logo')];
@endphp

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Group Companies" current="Group Companies">
        <x-slot:actions>
            @if ($canEdit)
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#gcAccessModal"><i class="feather-lock me-2"></i>HR Access</button>
                <button type="button" class="btn btn-primary btn-sm" id="gcAdd"><i class="feather-plus me-2"></i>Add Company</button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>
    <div class="content-area-body pb-0 h-100">
        @include('client.partials.org-list-toolbar', ['label' => 'Companies', 'total' => $companies->count(), 'withHead' => false, 'withCards' => false,
            'searchHint' => 'Search by name, city, state, GST, PAN...'])
        <div id="orgList">
            <div class="card mb-3" data-org-pane="table">
                <x-ui.data-table class="mb-0">
                    <thead>
                        <tr>
                            <th width="50">#</th>
                            <th data-org-sort="name" aria-sort="ascending"><button type="button">Company</button></th>
                            <th>City / State</th>
                            <th>GST / PAN</th>
                            <th data-org-sort="employees" aria-sort="none"><button type="button">Employees</button></th>
                            <th data-org-sort="status" aria-sort="none"><button type="button">Status</button></th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="js-org-items">
                        @foreach ($companies as $company)
                            @php $logo = file_url($company->logo, 'tenant_logo'); @endphp
                            <tr class="js-org-item" {{ $itemData($company) }}>
                                <td class="js-org-number">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="gc-company">
                                        @if ($logo)
                                            <img src="{{ $logo }}" alt="" class="gc-logo">
                                        @else
                                            <span class="gc-logo">{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</span>
                                        @endif
                                        <div>
                                            <a href="{{ route('group-company.show', $company->id) }}" class="org-name">{{ $company->name }}</a>@if ($company->isdefault)<span class="gc-main">Main</span>@endif
                                            @if ($company->legal_name && $company->legal_name !== $company->name)<div class="gc-sub">{{ $company->legal_name }}</div>@endif
                                        </div>
                                    </div>
                                </td>
                                <td class="gc-place">{{ implode(', ', array_filter([$company->city, $company->state])) ?: '—' }}</td>
                                <td>{{ $company->gstnumber ?: '—' }}@if ($company->pannumber)<div class="gc-sub">PAN {{ $company->pannumber }}</div>@endif</td>
                                <td>{{ $company->employees_count }}</td>
                                <td><x-ui.status-badge :status="$company->status ? 'active' : 'inactive'" /></td>
                                <td class="text-center">
                                    <span class="org-actions">
                                        <a href="{{ route('group-company.show', $company->id) }}" class="action-btn" title="View Employees" aria-label="View employees of {{ $company->name }}"><i class="bi bi-eye"></i></a>
                                        @if ($canEdit)
                                        <button type="button" class="action-btn js-gc-edit" title="Edit Company" aria-label="Edit {{ $company->name }}"
                                            data-company="{{ json_encode($formData($company)) }}"><i class="bi bi-pencil-square"></i></button>
                                        @unless ($company->isdefault)
                                            <button type="button" class="action-btn js-gc-status" data-url="{{ route('group-company.status', $company->id) }}"
                                                data-name="{{ $company->name }}" data-status="{{ $company->status ? 0 : 1 }}"
                                                title="{{ $company->status ? 'Make Inactive' : 'Make Active' }}" aria-label="{{ $company->status ? 'Make inactive' : 'Make active' }}: {{ $company->name }}"><i class="bi bi-{{ $company->status ? 'slash-circle' : 'check-circle' }}"></i></button>
                                        @endunless
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.data-table>
            </div>
            <div id="orgNone" class="d-none"><x-ui.empty-state icon="search" title="No matching companies" subtitle="Change the search or reset the filters." /></div>
        </div>
    </div>
@endsection

@section('create-modal')
    @includeWhen($canEdit, 'client.company._form')
    @includeWhen($canEdit, 'client.company._hr-access')
@endsection

@section('script-area')
    <script src="{{ asset('assets/js/org-list.js') }}?v={{ filemtime(public_path('assets/js/org-list.js')) }}"></script>
    <script src="{{ asset('assets/js/group-companies.js') }}?v={{ filemtime(public_path('assets/js/group-companies.js')) }}"></script>
@endsection
