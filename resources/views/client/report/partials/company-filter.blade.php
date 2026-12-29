{{--
    Group Companies: the "All Companies" dropdown (?company=) of a report's filter row; prints
    nothing when the feature is off or there is only one company. Controllers read it with
    App\Services\Company\EmployeeCompany::picked() / onlyPicked(). Already part of
    partials/employee-filters.

    @include('client.report.partials.company-filter', [
        'selectClass' => 'form-control-sm-custom',   // the page's own input class
        'wrapClass'   => 'filter-item',              // '' = no wrapper
        'style'       => 'width:auto;',              // optional
        'title'       => 'Company of the employee',  // optional
    ])
--}}
@php
    $cfNames = app(\App\Services\Company\EmployeeCompany::class)->filterNames();
    $cfWrap = $wrapClass ?? 'filter-item';
@endphp
@if ($cfNames->isNotEmpty())
    @if ($cfWrap !== '')<div class="{{ $cfWrap }}">@endif
        <select name="company" class="{{ $selectClass ?? 'form-control-sm-custom' }}" @isset($style) style="{{ $style }}" @endisset
            @isset($title) title="{{ $title }}" @endisset onchange="this.form.submit()" aria-label="Company">
            <option value="">-- All Companies --</option>
            @foreach ($cfNames as $cfId => $cfName)
                <option value="{{ $cfId }}" @selected((int) request()->query('company') === $cfId)>{{ $cfName }}</option>
            @endforeach
        </select>
    @if ($cfWrap !== '')</div>@endif
@endif
