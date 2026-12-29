@extends('client.layout.master')

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Group Companies" current="Company Details" :crumbs="[['label' => 'Group Companies', 'url' => route('group-company.index')]]">
        <x-slot:actions>
            <x-ui.status-badge :status="$company->status ? 'active' : 'inactive'" />
        </x-slot:actions>
    </x-ui.page-header>

    @php
        // The four main facts always, the registration numbers only when entered.
        $cards = [
            ['briefcase', $company->isdefault ? 'Main Company' : 'Company', $company->name],
            ['file-text', 'Legal Name', $company->legal_name ?: $company->name],
            ['users', 'Active Employees', $users->count()],
            ['globe', 'City / State', collect([$company->city, $company->state])->filter()->implode(', ') ?: '—'],
        ];
        foreach (['gstnumber' => 'GST Number', 'pannumber' => 'PAN', 'tan_number' => 'TAN', 'pf_number' => 'PF Number', 'esi_number' => 'ESI Number', 'pt_number' => 'PT Number', 'lin_number' => 'LIN'] as $column => $label) {
            if ($company->$column) {
                $cards[] = ['hash', $label, $company->$column];
            }
        }
    @endphp
    @include('client.partials.org-detail', ['field' => 'company', 'group' => $company, 'canManage' => true, 'canRemove' => $canRemove,
        'cards' => $cards, 'notes' => [['map-pin', 'Address', $company->address]]])
@endsection

@section('create-modal')
    @include('client.partials.org-members', ['field' => 'company', 'group' => $company])
@endsection

@section('script-area')
    <script src="{{ asset('assets/js/org-members.js') }}?v={{ filemtime(public_path('assets/js/org-members.js')) }}"></script>
@endsection
