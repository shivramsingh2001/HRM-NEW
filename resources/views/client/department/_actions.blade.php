{{-- View / edit icons of one department ($department, $role), on the card and in the table row --}}
@if (in_array($role, ['admin', 'hr'], true))
    <!-- View Icon -->
    <a href="{{ route('department.detail', ['id' => encrypt($department->id)]) }}"
        class="action-btn" title="View Details">
        <i class="bi bi-eye-fill"></i>
    </a>

    <!-- Edit Icon -->
    <a href="javascript:void(0)" class="action-btn edit-department" title="Edit Department"
        data-update-url="{{ route('department.update', ['id' => encrypt($department->id)]) }}"
        data-name="{{ $department->name }}"
        data-head="{{ $department->department_head }}"
        data-description="{{ $department->description }}"
        data-status="{{ $department->status }}">
        <i class="bi bi-pencil-square"></i>
    </a>
@endif
