{{--
    Team Expenses (view-all): ONE ordinary table row for a whole multi-line claim (GRP-…), in the
    same columns as a single expense. The claim's lines are not listed — the eye icon opens the
    details drawer with every line (App\Support\ExpenseDetails::forClaim).

    @include('client.expense.expense.partials.team-claim-row', [
        'group' => $expense->group,   // group.expenses (+ their relations), group.user, group.project loaded
        'rowNo' => $rowNo,
        'canBulk' => $canBulk,
    ])

    Bulk select: the checkbox value is every PENDING line id, comma separated (the page's ids()
    splits it). Approve all / Reject all → openClaimModal() → expense.group.decide.
--}}
@php
    $lines = $group->expenses;
    $status = $group->status();
    $pendingIds = \App\Support\ExpenseDetails::pendingIds($group);
    $typeLabels = $lines->map(fn ($l) => $l->typeLabel())->unique()->values();
    $receipts = $lines->sum(fn ($l) => count((array) ($l->receipt_list ?? [])) ?: ((int) (bool) $l->file + $l->attachments->count()));
    $details = \App\Support\ExpenseDetails::forClaim($group);
    $total = $lines->sum(fn ($l) => (float) $l->amount);
@endphp
<tr class="team-claim" data-claim="{{ $group->id }}">
    @if ($canBulk ?? false)
        <td>
            @if ($pendingIds)
                <input type="checkbox" class="bulk-row" value="{{ implode(',', $pendingIds) }}"
                    title="Selects the {{ count($pendingIds) }} pending {{ count($pendingIds) === 1 ? 'expense' : 'expenses' }} of this claim">
            @endif
        </td>
    @endif
    <td>{{ $rowNo }}</td>
    <td class="text-bold">
        {{ $group->group_number }}
        <x-on-behalf.badge :by="$group->created_by" :owner="$group->user_id" />
        <div><span class="badge bg-soft-primary text-primary" style="font-size:10px"
                title="One claim with {{ $lines->count() }} expenses — open the eye icon to see each">
                <i class="feather-layers me-1"></i>{{ $lines->count() }} {{ $lines->count() === 1 ? 'expense' : 'expenses' }}</span></div>
        @if ($lines->contains(fn ($l) => $l->possible_duplicate_of))
            <div><span class="badge bg-warning text-dark" style="font-size:10px" title="At least one expense of this claim looks like an earlier one">
                    <i class="feather-copy"></i> Possible duplicate</span></div>
        @endif
    </td>
    <td>
        @if ($group->requirement_type == 'advance')
            <span class="badge bg-primary">Advance</span>
        @elseif ($group->requirement_type == 'reimbursement')
            <span class="badge bg-info">Reimbursement</span>
        @else
            <span class="badge bg-warning">Settlement</span>
        @endif
    </td>
    <td>
        <div class="employee-info">
            <div class="employee-avatar">{{ $details['employee']['initials'] }}</div>
            <div class="employee-details">
                <div class="employee-name">{{ $details['employee']['name'] }}
                    <small class="text-muted fs-11">({{ $details['employee']['code'] ?? 'N/A' }})</small>
                </div>
                <div class="employee-email">{{ $details['employee']['email'] ?? '' }}</div>
            </div>
        </div>
    </td>
    <td>{{ $details['date'] ?? '—' }}</td>
    <td>
        @foreach ($typeLabels->take(2) as $label)
            <span class="badge bg-primary mb-1">{{ $label }}</span>
        @endforeach
        @if ($typeLabels->count() > 2)
            <span class="badge bg-light text-dark" title="{{ $typeLabels->implode(', ') }}">+{{ $typeLabels->count() - 2 }} more</span>
        @endif
    </td>
    <td>{{ $group->project->name ?? 'NA' }}</td>
    <td><span class="fw-bold">₹{{ number_format($total, 2) }}</span></td>
    <td style="max-width: 100px;">
        <div style="white-space: normal;">{{ Str::limit($group->description ?? 'No description', 10) }}</div>
    </td>
    <td>
        @if ($receipts > 0)
            <span class="file-attachment" style="color:#475569" title="Open the eye icon to see every receipt">
                <i class="feather-paperclip"></i> {{ $receipts }}</span>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td>
        <span class="badge {{ \App\Support\ExpenseDetails::CLAIM_BADGE[$status] ?? 'bg-secondary' }}">
            {{ \App\Models\ExpenseGroup::STATUS_LABELS[$status] ?? ucfirst($status) }}</span>
    </td>
    <td class="text-center">
        <div class="d-flex gap-1 justify-content-center">
            <button type="button" class="action-btn view-expense-details" title="View details"
                data-details="{{ json_encode($details) }}">
                <i class="feather-eye"></i>
            </button>
            @if ($pendingIds)
                <button type="button" class="action-btn approve" title="Approve all pending expenses of this claim"
                    onclick="openClaimModal({{ $group->id }}, 'approved', @js($group->group_number), {{ count($pendingIds) }})">
                    <i class="feather-check"></i>
                </button>
                <button type="button" class="action-btn reject" title="Reject all pending expenses of this claim"
                    onclick="openClaimModal({{ $group->id }}, 'cancelled', @js($group->group_number), {{ count($pendingIds) }})">
                    <i class="feather-x"></i>
                </button>
            @endif
        </div>
    </td>
</tr>
