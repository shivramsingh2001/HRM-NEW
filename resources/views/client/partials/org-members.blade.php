{{--
    "Add Employees" popup and "Remove" confirmation of the department / designation / branch / group company detail pages.
    $field ('department' | 'designation' | 'branch' | 'company'), $group (the record), $candidates; admin / HR only.
    Company also needs $mainCompany (name): removing moves back to it. Branch and company also have "Choose quickly": everyone, or everyone of one department.
    Add = employee.bulk-update, remove = employee.remove-from-group; script: public/assets/js/org-members.js
--}}
@include('client.partials.people-select-style')
@if ($group->status)
    <x-ui.modal id="orgAddModal" title="Add Employees to {{ $group->name }}" size="md">
        <form id="orgAddForm" data-url="{{ route('employee.bulk-update') }}" data-field="{{ $field }}" data-group="{{ $group->id }}">
            @if (in_array($field, ['branch', 'company'], true))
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
                    @php $now = $field === 'company' ? $person->company_now : $person->jobDetails?->{$field === 'branch' ? 'branch' : ucfirst($field)}?->name; @endphp
                    <x-ui.person-option :person="$person" :note="$now ? 'Now in: '.$now : 'No '.$field.' yet'" :warn="$now && $now !== ($mainCompany ?? null)" data-department="{{ $person->jobDetails?->Department?->id }}" />
                @endforeach
            </select></div>
            @includeWhen($field === 'company', 'client.user.partials.transfer-fields', ['prefix' => 'orgAdd'])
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
        <p class="fs-12 mb-0"><b id="orgRemoveName"></b> will {{ $field === 'company' ? 'move back to '.$mainCompany : 'have no '.$field.' until a new one is chosen' }}. The employee's account and records are not deleted.</p>
        @includeWhen($field === 'company', 'client.user.partials.transfer-fields', ['prefix' => 'orgRemove'])
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-danger btn-sm">Remove</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
</x-ui.modal>
