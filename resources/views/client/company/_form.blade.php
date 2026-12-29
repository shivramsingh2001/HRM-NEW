{{-- Add / Edit company drawer and the active / inactive question; script: public/assets/js/group-companies.js. Needs $states. --}}
@php
    $details = [
        // field, label, required, column, placeholder, max length
        ['name', 'Company Name', true, 'col-12', 'Name shown in lists', 255],
        ['legal_name', 'Legal Name', false, 'col-12', 'e.g. ABC Services Private Limited', 255],
        ['email', 'Email', false, 'col-md-6', '', 255],
        ['phone', 'Phone', false, 'col-md-6', '', 20],
    ];
    $numbers = [
        ['tan_number', 'TAN', 'ABCD12345E'], ['pf_number', 'PF Number', 'Establishment code'], ['esi_number', 'ESI Number', '17 digit code'],
        ['pt_number', 'PT Number', 'Registration number'], ['lin_number', 'LIN', 'Labour ID number'],
    ];
@endphp
<style>
    #gcDrawer label { font-size: 11.5px; font-weight: 600; }
    #gcDrawer .gc-heading { font-size: 12px; font-weight: 700; color: #0D6EFD; margin: 4px 0 8px; }
    #gcDrawer .gc-preview { max-width: 90px; max-height: 44px; object-fit: contain; }
</style>
<x-ui.drawer id="gcDrawer" title="Add Company" width="480px">
    <form id="gcForm" data-store="{{ route('group-company.store') }}" data-update="{{ route('group-company.update', '__ID__') }}" autocomplete="off" novalidate>
        <div class="js-gc-main alert alert-info py-2 d-none" style="font-size:11.5px;">This is your main company. Its name, logo, address, GST and PAN are managed by the Super Admin; here you can add its registration numbers.</div>
        <div class="js-gc-details">
            <div class="gc-heading">Company details</div>
            <div class="row">
                @foreach ($details as [$field, $label, $required, $column, $hint, $max])
                    <div class="{{ $column }} mb-3">
                        <label for="gc_{{ $field }}">{{ $label }} @if ($required)<span class="text-danger">*</span>@endif</label>
                        <input type="{{ $field === 'email' ? 'email' : 'text' }}" class="form-control" id="gc_{{ $field }}" name="{{ $field }}" maxlength="{{ $max }}" placeholder="{{ $hint }}">
                        <small class="text-danger error-text" data-error="{{ $field }}"></small>
                    </div>
                @endforeach
                <div class="col-12 mb-3">
                    <label for="gc_address">Address <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="gc_address" name="address" rows="2" maxlength="500" placeholder="Shown on the payslip"></textarea>
                    <small class="text-danger error-text" data-error="address"></small>
                </div>
                <div class="col-md-5 mb-3">
                    <label for="gc_state">State <span class="text-danger">*</span></label>
                    <select class="form-control" id="gc_state" name="state">
                        <option value="">Choose</option>
                        @foreach ($states as $state)<option value="{{ $state }}">{{ $state }}</option>@endforeach
                    </select>
                    <small class="text-danger error-text" data-error="state"></small>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="gc_city">City</label>
                    <input type="text" class="form-control" id="gc_city" name="city" maxlength="100">
                    <small class="text-danger error-text" data-error="city"></small>
                </div>
                <div class="col-md-3 mb-3">
                    <label for="gc_pincode">PIN Code</label>
                    <input type="text" class="form-control" id="gc_pincode" name="pincode" maxlength="6" inputmode="numeric">
                    <small class="text-danger error-text" data-error="pincode"></small>
                </div>
                <div class="col-12 mb-3">
                    <label for="gc_logo">Logo</label>
                    <div class="d-flex align-items-center gap-2">
                        <img src="" alt="Current logo" class="gc-preview js-gc-logo d-none">
                        <input type="file" class="form-control" id="gc_logo" name="logo" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                    <small class="text-muted" style="font-size:10.5px;">{{ file_storage()->allowedExtensionsLabel('tenant_logo') }}, up to 2 MB.</small>
                    <small class="text-danger error-text d-block" data-error="logo"></small>
                </div>
            </div>
        </div>
        <div class="gc-heading">Registration numbers</div>
        <div class="row">
            @foreach ([['gstnumber', 'GST Number', '09ABCDE1234F1Z5'], ['pannumber', 'PAN', 'ABCDE1234F'], ...$numbers] as [$field, $label, $hint])
                <div class="col-md-6 mb-3 {{ in_array($field, ['gstnumber', 'pannumber'], true) ? 'js-gc-details' : '' }}">
                    <label for="gc_{{ $field }}">{{ $label }}</label>
                    <input type="text" class="form-control" id="gc_{{ $field }}" name="{{ $field }}" maxlength="50" placeholder="{{ $hint }}">
                    <small class="text-danger error-text" data-error="{{ $field }}"></small>
                </div>
            @endforeach
        </div>
        <div class="d-flex gap-2 mt-2">
            <button type="submit" class="btn btn-primary btn-sm">Save</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
        </div>
    </form>
</x-ui.drawer>

<x-ui.modal id="gcStatusModal" title="Change status">
    <form id="gcStatusForm">
        <p class="fs-12 mb-0" id="gcStatusText"></p>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-sm">Yes</button>
            <button type="button" class="btn btn-modal-cancel btn-sm" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
</x-ui.modal>
