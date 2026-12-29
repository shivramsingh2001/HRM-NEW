{{--
    "Add Employees" popup and "Remove" confirmation of the department / designation / branch detail pages.
    $field ('department' | 'designation' | 'branch'), $group (the record), $candidates; admin / HR only.
    Branch also has "Choose quickly": everyone, or everyone of one department.
    Add = employee.bulk-update, remove = employee.remove-from-group; script: public/assets/js/org-members.js
--}}
@include('client.partials.people-select-style')
<style>
    .org-remove-btn { font-size: 11px; padding: 4px 10px; white-space: nowrap; }
</style>
@if ($group->status)
    <x-ui.modal id="orgAddModal" title="Add Employees to {{ $group->name }}" size="md">
        <form id="orgAddForm" data-url="{{ route('employee.bulk-update') }}" data-field="{{ $field }}" data-group="{{ $group->id }}">
            @if ($field === 'branch')
                <label class="fw-semibold" for="orgQuick">Choose quickly</label>
                <select id="orgQuick" class="form-control mb-2">
                    <option value="">-- Optional --</option>
                    <option value="all">Everyone ({{ $candidates->count() }})</option>
                    <optgroup label="Everyone in department">
                    @foreach ($candidates->groupBy(fn ($person) => $person->jobDetails?->Department?->name ?? '')->forget('')->sortKeys() as $name => $people)
                        <option value="{{ $people->first()->jobDetails->Department->id }}">{{ $name }} ({{ $people->count() }})</option>
                    @endforeach
                    </optgroup>
                </select>
            @endif
            <label class="fw-semibold" for="orgAddEmployees">Employees *</label>
            <div class="people-select"><select id="orgAddEmployees" class="form-control" multiple>
                @foreach ($candidates as $person)
                    @php $now = $person->jobDetails?->{$field === 'branch' ? 'branch' : ucfirst($field)}?->name; @endphp
                    <option value="{{ $person->id }}" data-name="{{ $person->name }}" data-empid="{{ $person->employee_id }}" data-now="{{ $now }}" data-department="{{ $person->jobDetails?->Department?->id }}">{{ $person->name }} {{ $person->employee_id }} {{ $person->email }}</option>
                @endforeach
            </select></div>
            <p class="fs-11 text-muted mt-2 mb-0">Choose one or more. An employee has only one {{ $field }}.</p>
            <p class="fs-11 mt-1 mb-0 d-none" id="orgMoveNote" style="color:#b45309;"></p>
            <ul class="fs-11 text-danger mt-2 mb-0 ps-3 d-none" id="orgAddFailed"></ul>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-primary btn-sm" disabled>Add</button>
                <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    </x-ui.modal>
@endif
<x-ui.modal id="orgRemoveModal" title="Remove from {{ $group->name }}?">
    <form id="orgRemoveForm" data-url="{{ route('employee.remove-from-group') }}" data-field="{{ $field }}" data-group="{{ $group->id }}">
        <p class="fs-12 mb-0"><b id="orgRemoveName"></b> will have no {{ $field }} until a new one is chosen. The employee's account and records are not deleted.</p>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-danger btn-sm">Remove</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
</x-ui.modal>
