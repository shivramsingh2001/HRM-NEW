{{-- "First hire date" of the employee forms (Group Companies feature, admin + HR). $stored = saved date, $class = extra class. Saved by EmployeeFormHelpers::groupCompanyInput(). --}}
@if (app(\App\Services\Company\EmployeeCompany::class)->enabled() && in_array(auth()->user()->role, ['admin', 'hr'], true))
    <div class="{{ $class ?? 'form-group' }}">
        <label class="form-label" title="First day in any company of the group. Leave empty when it is the joining date.">First Hire Date</label>
        <input type="date" class="form-control" name="first_hire_date" max="{{ today()->toDateString() }}" value="{{ old('first_hire_date', substr((string) ($stored ?? ''), 0, 10)) }}">
        <small class="text-muted" style="font-size:10.5px;">Only if hired earlier in another group company</small>
        @error('first_hire_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
@endif
