@extends('client.layout.master')

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Department Management" current="Department Details" :crumbs="[['label' => 'Department', 'url' => route('department.index')]]">
        <x-slot:actions>
            <x-ui.status-badge :status="$department->status ? 'active' : 'inactive'" />
        </x-slot:actions>
    </x-ui.page-header>

    @include('client.partials.org-detail', ['field' => 'department', 'group' => $department, 'cards' => [
        ['grid', 'Department', $department->name],
        ['user-check', 'Department Head', $department->head->name ?? 'Not assigned'],
        ['users', 'Active Employees', $users->count()],
        ['calendar', 'Created', $department->created_at?->format('d M Y') ?? '—'],
    ]])
@endsection

@section('create-modal')
    @if ($canManage)
        @include('client.partials.org-members', ['field' => 'department', 'group' => $department])
    @endif
@endsection

@section('script-area')
    @if ($canManage)
        <script src="{{ asset('assets/js/org-members.js') }}?v={{ filemtime(public_path('assets/js/org-members.js')) }}"></script>
    @endif
@endsection
