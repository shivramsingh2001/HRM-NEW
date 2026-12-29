@extends('client.layout.master')

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Designation Management" current="Details" :crumbs="[['label' => 'Designations', 'url' => route('designation.index')]]">
        <x-slot:actions>
            <x-ui.status-badge :status="$designation->status ? 'active' : 'inactive'" />
        </x-slot:actions>
    </x-ui.page-header>

    @include('client.partials.org-detail', ['field' => 'designation', 'group' => $designation, 'cards' => [
        ['award', 'Designation', $designation->name],
        ['users', 'Active Employees', $users->count()],
        ['calendar', 'Created', $designation->created_at?->format('d M Y') ?? '—'],
    ]])
@endsection

@section('create-modal')
    @if ($canManage)
        @include('client.partials.org-members', ['field' => 'designation', 'group' => $designation])
    @endif
@endsection

@section('script-area')
    @if ($canManage)
        <script src="{{ asset('assets/js/org-members.js') }}?v={{ filemtime(public_path('assets/js/org-members.js')) }}"></script>
    @endif
@endsection
