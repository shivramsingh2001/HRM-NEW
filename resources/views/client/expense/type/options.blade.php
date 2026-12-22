{{--
    <option>s for every expense-type dropdown: each parent, then its sub-types indented
    ("— Taxi"). Pass the list from ExpenseType::forPicker() (it sets depth / full_name / children_count).

    @include('client.expense.type.options', ['types' => $expenseTypes, 'selected' => request('expense_type')])

    data-full-name carries "Travel › Taxi"; data-mode / data-unit / data-rate describe how a claim
    of that type is priced (per_unit = quantity × rate). With 'claimable' => true (claim forms, not
    filters) a type that has active sub-types is disabled — it must be claimed through a sub-type.
--}}
@foreach ($types as $type)
    @php($isSub = ($type->depth ?? 0) > 0)
    @php($locked = ! empty($claimable) && ! $isSub && ($type->children_count ?? 0) > 0)
    <option value="{{ $type->id }}" data-full-name="{{ $type->full_name ?? $type->name }}"
        data-mode="{{ $type->isPerUnit() ? 'per_unit' : 'amount' }}"
        @if ($type->isPerUnit()) data-unit="{{ $type->unit() }}" data-rate="{{ $type->rate_per_unit }}" @endif
        @if ($isSub) data-parent-id="{{ $type->parent_id }}" @endif
        @disabled($locked)
        @selected(isset($selected) && (string) $selected !== '' && (string) $selected === (string) $type->id)>{!! $isSub ? '&nbsp;&nbsp;&nbsp;— ' : '' !!}{{ $type->name }}{{ $locked ? ' (choose a sub type)' : '' }}</option>
@endforeach
