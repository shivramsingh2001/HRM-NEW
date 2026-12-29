{{--
    Bulk edit popup of the Employee page: one dialog, one set of fields per button of the
    selection bar (view-user.blade.php). Admin + HR only. Behaviour: public/assets/js/employee-bulk-edit.js,
    server rules: App\Services\User\EmployeeBulkUpdater. Needs $reportingHeads, $departments,
    $designations, $branches (attendance locations), $companyBranches, $leave_types.
--}}
@php
    $beMethods = array_filter(\App\Services\Attendance\AttendanceMethods::LABELS, fn ($m) => app(\App\Services\Attendance\AttendanceMethods::class)->inPlan($m), ARRAY_FILTER_USE_KEY);
    $beCompanies = app(\App\Services\Company\EmployeeCompany::class)->choices();
    $beSingles = array_filter([
        'department' => ['Department', $departments->pluck('name', 'id')],
        'designation' => ['Designation', $designations->pluck('name', 'id')],
        'employment_type' => ['Employment Type', collect(['full-time' => 'Full-Time', 'part-time' => 'Part-Time', 'contract' => 'Contract'])],
        'branch' => app(\App\Services\FeatureService::class)->enabledForCurrentTenant('branches') ? ['Branch', $companyBranches->pluck('name', 'id')] : null,
        'company' => $beCompanies->isNotEmpty() ? ['Company', $beCompanies] : null,
        'attendance_type' => $beMethods ? ['Attendance Type', collect($beMethods)] : null,
    ]);
@endphp
<div class="modal fade" id="bulkEditModal" tabindex="-1" aria-labelledby="bulkEditTitle" aria-hidden="true"
    data-update-url="{{ route('employee.bulk-update') }}" data-values-url="{{ route('employee.bulk-values') }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" novalidate>
            <div class="modal-header">
                <h2 class="fs-14 fw-semibold mb-0" id="bulkEditTitle">Update</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="js-be-form">
                    <div data-be="reporting_head">
                        <label class="form-label" for="beHeads">Reporting Head(s) <span class="text-danger">*</span></label>
                        <select id="beHeads" class="form-control js-be-multi" name="heads" multiple data-placeholder="Search by name, ID or email">
                            @foreach ($reportingHeads as $head)<x-ui.person-option :person="$head" :code="ucfirst($head->role)" />@endforeach
                        </select>
                        <small class="be-hint">The first one chosen is the main head.</small>
                        @include('client.user.partials.bulk-edit-mode', ['name' => 'heads_mode', 'replace' => 'Replace current heads', 'add' => 'Add to current heads'])
                    </div>

                    @foreach ($beSingles as $action => [$label, $options])
                        <div data-be="{{ $action }}">
                            <label class="form-label" for="be_{{ $action }}">{{ $label }} <span class="text-danger">*</span></label>
                            <select id="be_{{ $action }}" class="form-control js-be-single" name="{{ $action }}">
                                <option value="">Choose {{ strtolower($label) }}</option>
                                @if ($action === 'branch')<option value="none">None (remove branch)</option>@endif
                                @foreach ($options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                            </select>
                            @includeWhen($action === 'company', 'client.user.partials.transfer-fields', ['prefix' => 'beTransfer'])
                        </div>
                    @endforeach

                    <div data-be="work_location">
                        <label class="form-label" for="beWorkType">Work Type</label>
                        <select id="beWorkType" class="form-control" name="type">
                            <option value="">No change</option>
                            <option value="office">Office</option>
                            <option value="field">Field</option>
                        </select>
                        <label class="form-label mt-3" for="beLocationMode">Attendance Location</label>
                        <select id="beLocationMode" class="form-control" name="location_mode">
                            <option value="keep">No change</option>
                            <option value="replace">Replace with…</option>
                            <option value="add">Add to current locations…</option>
                            <option value="all">All Locations</option>
                        </select>
                        <div class="mt-2 js-be-locations d-none">
                            <label class="form-label" for="beLocations">Choose locations <span class="text-danger">*</span></label>
                            <select id="beLocations" class="form-control js-be-multi" name="locations" multiple data-placeholder="Choose locations">
                                @foreach ($branches as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach
                            </select>
                            <small class="be-hint js-be-add-hint">Employees who already have All Locations stay as they are.</small>
                        </div>
                    </div>

                    <div data-be="leave_types">
                        <label class="form-label" for="beLeaveTypes">Leave Types <span class="text-danger">*</span></label>
                        <select id="beLeaveTypes" class="form-control js-be-multi" name="leave_types" multiple data-placeholder="Choose leave types">
                            @foreach ($leave_types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
                        </select>
                        <small class="be-hint">Decides which leaves are credited from now on. Current balances do not change.</small>
                        @include('client.user.partials.bulk-edit-mode', ['name' => 'leave_mode', 'replace' => 'Replace current types', 'add' => 'Add to current types'])
                    </div>

                    <div data-be="joining_date">
                        <label class="form-label" for="beJoining">Same date for everyone</label>
                        <input type="date" id="beJoining" class="form-control" name="joining_date">
                        <small class="be-hint">Or set each date below. Leave credits and shifts use this date from now on; past leave credits are not recalculated.</small>
                    </div>

                    <div class="be-current">
                        <div class="be-current-title">Current values</div>
                        <div class="be-current-list js-be-current"></div>
                        <small class="be-hint js-be-more"></small>
                    </div>
                </div>
                <div class="js-be-result d-none" role="status"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-modal-cancel btn-sm js-be-close" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm js-be-save">Update</button>
            </div>
        </form>
    </div>
</div>
<style>
    #ltBulkBar .btn-outline-primary { color: #0D6EFD; border-color: #0D6EFD; background: #fff; }
    #ltBulkBar .btn-outline-primary:hover, #ltBulkBar .btn-outline-primary:focus-visible, #ltBulkBar .btn-outline-primary.show { color: #fff; background: #0D6EFD; }
    #ltBulkBar .be-sep { width: 1px; height: 20px; background: #bfdbfe; }
    #ltBulkBar .dropdown-menu { font-size: 13px; }
    #bulkEditModal .be-hint { display: block; font-size: 11px; color: #64748b; margin-top: 4px; }
    #bulkEditModal .be-mode { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 10px; font-size: 13px; }
    #bulkEditModal .be-mode label { display: inline-flex; align-items: center; gap: 6px; margin: 0; cursor: pointer; }
    #bulkEditModal .be-current { margin-top: 16px; }
    #bulkEditModal .be-current-title { font-size: 12px; font-weight: 600; color: #0f172a; margin-bottom: 6px; }
    #bulkEditModal .be-current-list { max-height: 220px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 8px; }
    #bulkEditModal .be-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 7px 12px; font-size: 12px; border-bottom: 1px solid #f1f5f9; }
    #bulkEditModal .be-row:last-child { border-bottom: 0; }
    #bulkEditModal .be-row b { color: #0f172a; font-weight: 600; }
    #bulkEditModal .be-row > :last-child { color: #475569; text-align: right; overflow-wrap: anywhere; }
    #bulkEditModal .be-row input[type="date"] { width: 150px; flex: none; font-size: 12px; padding: 5px 8px; }
    #bulkEditModal .select2-container { width: 100% !important; }
</style>
