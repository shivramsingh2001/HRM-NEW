{{--
    Category cell of an expense row: "Travel › Car" badge, plus "120 km × ₹12.00" under it for a
    per-km claim. Eager-load expenseType.parent in the list to avoid one query per row.
    @include('client.expense.expense.partials.type-cell', ['expense' => $expense, 'badge' => 'bg-info'])
--}}
<span class="badge {{ $badge ?? 'bg-info' }}">{{ $expense->typeLabel() }}</span>
@if ($summary = $expense->unitSummary())
    <div class="small text-muted mt-1">{{ $summary }}</div>
@endif
