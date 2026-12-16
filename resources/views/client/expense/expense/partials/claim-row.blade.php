{{--
    The claim row printed above the lines of a multi-line claim (GRP-…) in the expense lists.
    Rows are ordered by App\Support\ExpenseClaimRows::order(); print this when $expense->claim_first.

    @include('client.expense.expense.partials.claim-row', [
        'group' => $expense->group,      // with ->expenses (id, status) loaded
        'colspan' => 12,
        'showEmployee' => false,         // View All: true
        'canDecide' => false,            // View All approvers: Approve all / Reject all
    ])

    The lines are rows with class "claim-line" and data-claim="{group id}"; the chevron hides /
    shows them. Approve all / Reject all call openClaimModal(id, status, number, pending) on the page.
--}}
@php
    $status = $group->status();
    $pending = $group->expenses->where('status', \App\Models\Expense::STATUS_PENDING)->count();
    $badge = [
        'pending' => 'bg-warning',
        'approved' => 'bg-info',
        'rejected' => 'bg-danger',
        'partly_approved' => 'bg-primary',
        'partly_rejected' => 'bg-secondary',
    ][$status] ?? 'bg-secondary';
    $types = ['advance' => 'Advance', 'settlement' => 'Settlement', 'reimbursement' => 'Reimbursement'];
@endphp
<tr class="claim-row" data-claim-row="{{ $group->id }}">
    <td colspan="{{ $colspan }}">
        <div class="claim-row-inner">
            <button type="button" class="claim-toggle" data-claim-toggle="{{ $group->id }}" aria-expanded="true"
                title="Show / hide the expenses of this claim">
                <i class="feather-chevron-down"></i>
            </button>
            <span class="claim-no"><i class="feather-layers me-1"></i>{{ $group->group_number }}</span>
            @if ($showEmployee && $group->user)
                <span class="claim-emp">{{ $group->user->name }}@if ($group->user->employee_id) <span class="text-muted">({{ $group->user->employee_id }})</span>@endif</span>
            @endif
            <span class="claim-meta">{{ $types[$group->requirement_type] ?? ucfirst($group->requirement_type) }}
                · {{ $group->items_count }} {{ $group->items_count === 1 ? 'expense' : 'expenses' }}
                · <strong>₹{{ number_format((float) $group->total_amount, 2) }}</strong></span>
            @if ($group->description)
                <span class="claim-desc" title="{{ $group->description }}">{{ \Illuminate\Support\Str::limit($group->description, 60) }}</span>
            @endif
            <span class="badge {{ $badge }} claim-status">{{ \App\Models\ExpenseGroup::STATUS_LABELS[$status] ?? ucfirst($status) }}</span>
            @if ($group->created_by && (int) $group->created_by !== (int) $group->user_id)
                <span class="badge bg-light text-dark claim-status" title="Raised by admin / HR for the employee">On behalf</span>
            @endif

            @if ($canDecide && $pending > 0)
                <span class="claim-actions">
                    <button type="button" class="btn btn-sm claim-btn-approve"
                        onclick="openClaimModal({{ $group->id }}, 'approved', @js($group->group_number), {{ $pending }})">
                        <i class="feather-check me-1"></i>Approve all
                    </button>
                    <button type="button" class="btn btn-sm claim-btn-reject"
                        onclick="openClaimModal({{ $group->id }}, 'cancelled', @js($group->group_number), {{ $pending }})">
                        <i class="feather-x me-1"></i>Reject all
                    </button>
                </span>
            @endif
        </div>
    </td>
</tr>

@once
    <style>
        tr.claim-row > td { background: #EFF6FF !important; border-top: 2px solid #0D6EFD !important; padding: 6px 10px !important; }
        .claim-row-inner { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12px; color: #334155; }
        .claim-toggle { border: 0; background: #fff; color: #0D6EFD; width: 22px; height: 22px; border-radius: 4px; padding: 0; line-height: 1; }
        .claim-toggle i { transition: transform .15s; display: inline-block; }
        .claim-toggle[aria-expanded="false"] i { transform: rotate(-90deg); }
        .claim-no { font-weight: 700; color: #0D6EFD; }
        .claim-emp { font-weight: 600; }
        .claim-desc { color: #64748b; font-style: italic; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .claim-status { font-size: 10px; }
        .claim-actions { margin-left: auto; display: inline-flex; gap: 6px; }
        .claim-btn-approve { background: #10b981; color: #fff; font-size: 11px; padding: 3px 10px; }
        .claim-btn-approve:hover { background: #059669; color: #fff; }
        .claim-btn-reject { background: #fff; color: #dc2626; border: 1px solid #fca5a5; font-size: 11px; padding: 3px 10px; }
        .claim-btn-reject:hover { background: #fef2f2; color: #b91c1c; }
        tr.claim-line > td:first-child { box-shadow: inset 3px 0 0 #93C5FD; }
        tr.claim-line.claim-hidden { display: none; }
        .claim-pos { font-size: 10px; color: #0D6EFD; font-weight: 600; }
    </style>
    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-claim-toggle]');
            if (!btn) return;
            var open = btn.getAttribute('aria-expanded') !== 'false';
            btn.setAttribute('aria-expanded', open ? 'false' : 'true');
            document.querySelectorAll('tr.claim-line[data-claim="' + btn.dataset.claimToggle + '"]').forEach(function (tr) {
                tr.classList.toggle('claim-hidden', open);
            });
        });
    </script>
@endonce
