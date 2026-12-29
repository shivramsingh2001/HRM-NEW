{{--
    Employee page → download. The form keeps the page's filters; public/assets/js/employee-bulk-edit.js
    adds the ticked employees. Server: EmployeeExportController. Needs $users (the paginated list).
--}}
<form id="employeeExportForm" method="POST" action="{{ route('employee.export') }}" class="d-none">
    @csrf
    <input type="hidden" name="format" value="list">
    <input type="hidden" name="private" value="0">
    <input type="hidden" name="user_ids" value="">
    @foreach (\App\Services\User\EmployeeListQuery::FILTERS as $filter)
        <input type="hidden" name="{{ $filter }}" value="{{ is_string(request($filter)) ? request($filter) : '' }}">
    @endforeach
</form>

@if (in_array(auth()->user()->role, ['admin', 'hr'], true))
    <x-ui.modal id="employeeExportModal" title="Download Full Details" size="md">
        <p class="fs-13 mb-2"><strong class="js-export-who" data-total="{{ $users->total() }}"></strong> in one Excel file: contact, job,
            reporting head, locations, leave types, personal details and address. Salary is not included.</p>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="employeeExportPrivate">
            <label class="form-check-label fs-13" for="employeeExportPrivate">Also include bank account, Aadhaar, PAN, passport, UAN, PF and ESI numbers</label>
        </div>
        <p class="fs-12 text-muted mb-3">Every download is recorded in the Audit Log.</p>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm" id="employeeExportFull">Download Excel</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </x-ui.modal>
@endif
