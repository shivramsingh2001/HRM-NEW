{{-- Group Companies → HR Access (admin): the companies each HR user works with. Needs $hrUsers, $hrAccess, $companies; script: group-companies.js, rules: CompanyAccess. --}}
<x-ui.modal id="gcAccessModal" title="HR Access" size="md">
    <form id="gcAccessForm" data-url="{{ route('group-company.access') }}">
        <p class="fs-12 mb-2">Choose the companies an HR user works with. Leave empty for all companies.</p>
        @forelse ($hrUsers as $hr)
            <div class="mb-3">
                <input type="hidden" name="users[]" value="{{ $hr->id }}">
                <label class="fw-semibold" for="gcAccess{{ $hr->id }}">{{ $hr->name }} <span class="gc-sub fw-normal">{{ $hr->employee_id }}</span></label>
                <select class="form-control js-gc-access" id="gcAccess{{ $hr->id }}" name="access[{{ $hr->id }}][]" multiple data-placeholder="All companies">
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected($hrAccess->get($hr->id)?->contains($company->id))>{{ $company->name }}{{ $company->status ? '' : ' (inactive)' }}</option>
                    @endforeach
                </select>
            </div>
        @empty
            <p class="fs-12 text-muted">There is no active HR user yet.</p>
        @endforelse
        <p class="fs-11 text-muted mb-0">With chosen companies, HR sees only their employees, attendance, leave, payroll, expenses and reports, and cannot change settings of the whole company. Tasks, projects, meetings and announcements stay common.</p>
        <div class="d-flex gap-2 mt-3">
            @if ($hrUsers->isNotEmpty())<button type="submit" class="btn btn-primary btn-sm">Save</button>@endif
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
</x-ui.modal>
