{{-- Employee 360 — weekly off days of this employee (employee.profile.weekoffs) --}}
@php
    $weekOptions = ['1' => '1st', '2' => '2nd', '3' => '3rd', '4' => '4th', '5' => '5th', 'last' => 'Last'];
@endphp
<x-p360.form :action="route('employee.profile.weekoffs', $encId)" reload="shift" submit="Save week-offs">
    <p class="p360-note">Tick the days {{ $user->name }} is off. For a day off only in some weeks (e.g. 2nd &amp; 4th Saturday) also tick those weeks; tick no week for every week. This replaces their weekly offs from tomorrow; single week-off dates are not changed.</p>
    <div class="d-flex flex-column gap-2">
        @foreach ($weekdays as $day)
            @php $dayWeeks = array_map('strval', (array) ($current[$day] ?? [])); @endphp
            <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1">
                <label class="fw-semibold" style="min-width: 110px;">
                    <input type="checkbox" name="days[]" value="{{ $day }}" @checked(array_key_exists($day, $current))> {{ $day }}
                </label>
                <span class="small text-muted">Weeks:</span>
                @foreach ($weekOptions as $value => $text)
                    <label class="small mb-0">
                        <input type="checkbox" name="weeks[{{ $day }}][]" value="{{ $value }}" @checked(in_array((string) $value, $dayWeeks, true))> {{ $text }}
                    </label>
                @endforeach
            </div>
        @endforeach
    </div>
</x-p360.form>
