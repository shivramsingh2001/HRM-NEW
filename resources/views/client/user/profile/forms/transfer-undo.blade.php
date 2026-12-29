{{-- Employee 360 — take back the last company transfer (group-company.undo-transfer) --}}
<x-p360.form :action="route('group-company.undo-transfer', ['userId' => $user->id, 'transfer' => (int) request('transfer')])" reload="page" submit="Undo transfer" submitClass="btn-danger">
    <p class="mb-0">{{ $user->name }} moves back to the previous company and this transfer is removed from the history. Payslips already made do not change.</p>
</x-p360.form>
