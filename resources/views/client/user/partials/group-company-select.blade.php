{{--
    "Company" field of the employee forms (Group Companies feature, admin + HR). $stored = the employee's
    user_job_details.company_id, $existing = false in the add form, $class = extra class. Saved by EmployeeFormHelpers::groupCompanyInput().
    For an existing employee another company is a transfer: its date and reason show when the company is changed. The drawer of
    the Employee page fills the form with GroupCompanyField.set(form, company, isEdit).
--}}
@php
    $gcService = app(\App\Services\Company\EmployeeCompany::class);
    $gcOptions = in_array(auth()->user()->role, ['admin', 'hr'], true) ? $gcService->choices() : collect();
    if ($gcOptions->isNotEmpty()) {
        $gcNow = $gcService->idOf($stored ?? null);
        $gcOptions = $gcOptions->has($gcNow) ? $gcOptions : $gcOptions->put($gcNow, $gcService->nameOf($gcNow).' (inactive)');
    }
@endphp
@if ($gcOptions->isNotEmpty())
    <div class="{{ $class ?? 'form-group' }}">
        <label class="form-label">Company</label>
        <select name="group_company" class="form-control" @if ($existing ?? false) data-now="{{ $gcNow }}" @endif>
            @foreach ($gcOptions as $gcId => $gcName)
                <option value="{{ $gcId }}" @selected((int) old('group_company', $gcNow) === $gcId)>{{ $gcName }}</option>
            @endforeach
        </select>
        @error('group_company')
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    </div>
    <div class="js-gc-transfer {{ $class ?? 'form-group' }}" hidden>
        @include('client.user.partials.transfer-fields', ['prefix' => 'gcTransfer', 'class' => 'mb-2'])
    </div>
    <script>
        window.GroupCompanyField = {
            // Transfer fields: only for an existing employee whose company is being changed; else they are not sent.
            refresh(select) {
                const box = select.closest('.js-gc-group, form, .modal-body').querySelector('.js-gc-transfer');
                box.hidden = !select.dataset.now || !select.value || select.value === select.dataset.now;
                box.querySelectorAll('input').forEach(input => { input.disabled = box.hidden; });
            },
            set(form, company, existing) {
                const select = form.querySelector('select[name="group_company"]');
                if (!select) return;
                if (company) select.value = company;
                if (existing && company) select.dataset.now = company; else delete select.dataset.now;
                this.refresh(select);
            },
        };
        if (!window.groupCompanyBound) {
            window.groupCompanyBound = true;
            document.addEventListener('change', event => { if (event.target.matches('select[name="group_company"]')) GroupCompanyField.refresh(event.target); });
        }
        document.querySelectorAll('select[name="group_company"]').forEach(select => GroupCompanyField.refresh(select));
    </script>
@endif
