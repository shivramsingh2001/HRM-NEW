{{-- Selection bar over a check list. $prefix = route prefix ("finance.salary." / "finance.expense."), $canAssign, $assignees --}}
<div class="fin-bar">
    <span class="fin-count"><span class="js-fin-count">0</span> selected · <span class="js-fin-total">₹0.00</span></span>
    @if ($canAssign)
        <select class="form-control form-control-sm" id="finAssignee" style="width:auto;" aria-label="Give the selected records to">
            <option value="">Not assigned</option>
            @foreach ($assignees as $a)
                <option value="{{ $a->id }}">{{ $a->name }}</option>
            @endforeach
        </select>
        <button type="button" class="btn btn-light btn-sm js-fin-needs-rows"
            onclick="financePost('{{ route($prefix.'assign') }}', { ids: financeSelected(), user_id: document.getElementById('finAssignee').value }, this)">Assign</button>
    @endif
    <button type="button" class="btn btn-light btn-sm js-fin-needs-rows" onclick="financeReason('Put on hold', '{{ route($prefix.'hold') }}', { ids: financeSelected() })">Hold</button>
    <button type="button" class="btn btn-light btn-sm js-fin-needs-rows" onclick="financePost('{{ route($prefix.'release') }}', { ids: financeSelected() }, this)">Remove Hold</button>
    <button type="button" class="btn btn-primary btn-sm js-fin-needs-rows" onclick="financePost('{{ route($prefix.'verify') }}', { ids: financeSelected() }, this)"><i class="feather-check me-1"></i> Verify</button>
</div>
