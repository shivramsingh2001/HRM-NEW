{{--
    "Assign Reportees" popup of a manager's row on the employee list (admin / HR).
    People: employee.assignable-reportees; save: employee.bulk-update (reporting_head);
    script: public/assets/js/assign-reportees.js
--}}
@include('client.partials.people-select-style')
<style>
    #reporteesModal .be-mode { display: flex; flex-direction: column; gap: 4px; margin-top: 10px; font-size: 12px; }
    #reporteesModal .be-mode label { display: inline-flex; align-items: center; gap: 6px; margin: 0; cursor: pointer; }
    #reporteesNow { max-height: 60px; overflow-y: auto; }
</style>
<x-ui.modal id="reporteesModal" title="Assign Reportees" size="md">
    <form id="reporteesForm" data-url="{{ route('employee.bulk-update') }}">
        <p class="fs-11 text-muted mb-2" id="reporteesNow"></p>
        <label class="fw-semibold" for="reporteesSelect">Employees who will report to <span class="js-manager"></span> *</label>
        <div class="people-select"><select id="reporteesSelect" class="form-control" multiple></select></div>
        <div class="be-mode" role="radiogroup" aria-label="Heads they already have">
            <label><input type="radio" name="mode" value="add" checked> Keep their current reporting heads and add this one</label>
            <label><input type="radio" name="mode" value="replace"> Replace their current reporting heads with this one</label>
        </div>
        <p class="fs-11 mt-2 mb-0 d-none" id="reporteesNote" style="color:#b45309;"></p>
        <ul class="fs-11 text-danger mt-2 mb-0 ps-3 d-none" id="reporteesFailed"></ul>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-sm" disabled>Assign</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
</x-ui.modal>
