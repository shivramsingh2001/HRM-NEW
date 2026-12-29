@extends('client.layout.master')

@section('content-area')
    <x-ui.page-header class="content-area-header sticky-top" title="Branch Management" current="Branch Details" :crumbs="[['label' => 'Branch', 'url' => route('branch.index')]]">
        <x-slot:actions>
            <x-ui.status-badge :status="$branch->status ? 'active' : 'inactive'" />
        </x-slot:actions>
    </x-ui.page-header>

    @include('client.partials.org-detail', ['field' => 'branch', 'group' => $branch, 'cards' => [
        ['home', 'Branch', $branch->name],
        ['user-check', 'Branch Manager', $branch->branchHead->name ?? 'Not assigned'],
        ['users', 'Active Employees', $users->count()],
        ['calendar', 'Created', $branch->created_at?->format('d M Y') ?? '—'],
        ['globe', 'City / State / Country', collect([$branch->city, $branch->state, $branch->country])->filter()->implode(', ') ?: '—'],
        ['hash', 'Postal Code', $branch->postal_code ?: '—'],
        ['phone', 'Phone', $branch->phone ?: '—'],
        ['mail', 'Email', $branch->email ?: '—'],
    ], 'notes' => [['map-pin', 'Address', $branch->address]]])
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
