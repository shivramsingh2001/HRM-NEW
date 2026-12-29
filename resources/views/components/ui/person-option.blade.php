{{--
    One person in a searchable select (public/assets/js/people-select.js): name (ID), email, optional note.
    $code replaces a missing employee ID; $warn shows the note in amber. Other attributes go on the option.
--}}
@props(['person', 'selected' => false, 'code' => null, 'note' => null, 'warn' => false])
@php $personCode = $person->employee_id ?: $code; @endphp
<option value="{{ $person->id }}" {{ $attributes }} data-name="{{ $person->name }}" data-empid="{{ $personCode }}" data-email="{{ $person->email }}" @if ($note) data-note="{{ $note }}" @endif @if ($warn) data-warn="1" @endif @selected($selected)>{{ $person->name }}{{ $personCode ? ' ('.$personCode.')' : '' }} {{ $person->email }}</option>
