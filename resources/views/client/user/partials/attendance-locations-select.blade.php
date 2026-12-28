{{--
    Attendance Location multiselect, shared by every employee form and the recruitment hire form.
      $locations  AttendanceLocation collection to choose from
      $selected   ids already assigned, primary first (optional)
    Posts branch[]; the first one is saved as the primary. "All Locations" posts 0 (or
    nothing) = any location of the company; it is selected when none is assigned.
    Behaviour: public/assets/js/attendance-locations.js (loaded in layout/foot).
--}}
@php
    $alSelected = array_values(array_map('intval', $selected ?? []));
    $alOptions = $locations->sortBy(fn ($l) => ($i = array_search((int) $l->id, $alSelected, true)) === false ? PHP_INT_MAX : $i);
@endphp
<select name="branch[]" class="form-control js-attendance-locations" multiple data-placeholder="All Locations">
    <option value="0" @selected(! $alSelected)>All Locations</option>
    @foreach ($alOptions as $alLocation)
        <option value="{{ $alLocation->id }}" data-geofence="{{ $alLocation->geofence_enabled ? 1 : 0 }}" @selected(in_array((int) $alLocation->id, $alSelected, true))>{{ $alLocation->name }}{{ $alLocation->status ? '' : ' (inactive)' }}</option>
    @endforeach
</select>
<small class="form-text text-muted js-attendance-locations-hint"></small>
