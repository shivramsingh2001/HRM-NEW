{{-- View / edit icons of one designation ($designation, $role), on the card and in the table row --}}
@if(in_array($role,['admin','hr']))
    <!-- View Icon -->
    <a href="{{ route('designation.detail', ['id' => encrypt($designation->id)]) }}"
        class="action-btn" title="View Details">
        <i class="bi bi-eye-fill"></i>
    </a>
@endif

@if(in_array($role,['admin','manager']))
    <!-- Edit Icon -->
    <a href="javascript:void(0)" class="action-btn edit-designation" title="Edit Designation"
        data-update-url="{{ route('designation.update', ['id' => encrypt($designation->id)]) }}"
        data-name="{{ $designation->name }}"
        data-description="{{ $designation->description }}"
        data-status="{{ $designation->status }}">
        <i class="bi bi-pencil-square"></i>
    </a>
@endif
