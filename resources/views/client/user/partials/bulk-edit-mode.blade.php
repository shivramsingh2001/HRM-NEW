{{-- Replace / Add choice of a bulk edit list field: $name, $replace, $add (labels) --}}
<div class="be-mode" role="radiogroup" aria-label="How to apply">
    <label><input type="radio" name="{{ $name }}" value="replace" checked> {{ $replace }}</label>
    <label><input type="radio" name="{{ $name }}" value="add"> {{ $add }}</label>
</div>
