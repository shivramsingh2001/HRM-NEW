{{-- Date and reason of a move to another group company. $prefix = unique id prefix, $class = classes of each of the two boxes. --}}
<div class="{{ $class ?? 'mt-3' }}">
    <label class="form-label" for="{{ $prefix }}Date">Transfer date</label>
    <input type="date" class="form-control" id="{{ $prefix }}Date" name="transfer_date" value="{{ old('transfer_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}">
    @error('transfer_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>
<div class="{{ $class ?? 'mt-3' }}">
    <label class="form-label" for="{{ $prefix }}Reason">Reason for transfer</label>
    <input type="text" class="form-control" id="{{ $prefix }}Reason" name="transfer_reason" value="{{ old('transfer_reason') }}" maxlength="{{ \App\Services\Company\CompanyTransfers::REASON_MAX }}" placeholder="Optional">
    @error('transfer_reason')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>
