@extends('client.layout.master')

@section('style')
    <style>
        /* ==================== STEP WIZARD STYLES ==================== */
        .step-wizard {
            background: #f8fafc;
            padding: 20px 0;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .step-indicator {
            display: flex;
            justify-content: center;
            gap: 40px;
            position: relative;
            max-width: 900px;
            margin: 0 auto;
        }

        .step-indicator::before {
            content: '';
            position: absolute;
            top: 20px;
            left: 60px;
            right: 60px;
            height: 2px;
            background: #e2e8f0;
            z-index: 1;
        }

        .step-item {
            position: relative;
            z-index: 2;
            text-align: center;
            flex: 1;
        }

        .step-number {
            width: 40px;
            height: 40px;
            background: #fff;
            border: 2px solid #cbd5e0;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 8px;
            font-weight: 600;
            color: #64748b;
            transition: all 0.2s;
        }

        .step-item.active .step-number {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .step-item.completed .step-number {
            background: #10b981;
            border-color: #10b981;
            color: #fff;
        }

        .step-label {
            font-size: 13px;
            font-weight: 500;
            color: #64748b;
            letter-spacing: 0.3px;
        }

        .step-item.active .step-label {
            color: #0d6efd;
            font-weight: 600;
        }

        .step-item.completed .step-label {
            color: #10b981;
        }

        /* ==================== FORM SECTIONS ==================== */
        .form-section {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f5f9;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-title i {
            color: var(--icon-color, #0D6EFD);
            font-size: 18px;
        }

        /* ==================== FORM CONTROLS ==================== */
        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            margin-bottom: 6px;
            display: block;
        }

        .form-label .required {
            color: #ef4444;
            margin-left: 3px;
        }

        .form-control {
            width: 100%;
            padding: 8px 12px;
            font-size: 13px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: #4f46e5;
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

        .form-control.is-invalid {
            border-color: #ef4444;
        }

        .invalid-feedback {
            color: #ef4444;
            font-size: 11px;
            margin-top: 4px;
        }

        .input-group {
            display: flex;
            align-items: center;
        }

        .input-group-text {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-right: none;
            border-radius: 8px 0 0 8px;
            padding: 8px 12px;
            color: #64748b;
        }

        .input-group .form-control {
            border-left: none;
            border-radius: 0 8px 8px 0;
        }

        .input-group .form-control:focus {
            border-left: none;
        }

        /* ==================== PROFILE IMAGE ==================== */
        .profile-upload {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .profile-image-container {
            position: relative;
            width: 100px;
            height: 100px;
        }

        .profile-image-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #fff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .profile-image-overlay {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 32px;
            height: 32px;
            background: #4f46e5;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            cursor: pointer;
            border: 2px solid #fff;
            transition: all 0.2s;
        }

        .profile-image-overlay:hover {
            background: #4338ca;
            transform: scale(1.1);
        }

        .profile-image-overlay i {
            font-size: 16px;
        }

        .profile-help-text {
            font-size: 12px;
            color: #64748b;
        }

        /* ==================== FILE PREVIEW ==================== */
        .file-preview {
            margin-top: 10px;
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
            font-size: 12px;
            border: 1px solid #e2e8f0;
        }

        .existing-file {
            color: #4f46e5;
            text-decoration: none;
            margin-left: 5px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .existing-file:hover {
            color: #4338ca;
            text-decoration: underline;
        }

        /* ==================== BADGES ==================== */
        .badge {
            padding: 4px 10px;
            font-weight: 500;
            font-size: 11px;
            border-radius: 20px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .badge.bg-success {
            background: #d1fae5 !important;
            color: #065f46;
        }

        .badge.bg-info {
            background: #e0f2fe !important;
            color: #0369a1;
        }

        /* ==================== EMPLOYEE ID BADGE ==================== */
        .employee-id-badge {
            background: #f1f5f9;
            color: #475569;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            font-family: monospace;
            display: inline-block;
            border: 1px solid #e2e8f0;
        }

        .employee-id-badge i {
            color: var(--icon-color, #0D6EFD);
            margin-right: 6px;
        }

        /* ==================== READONLY FIELD ==================== */
        .form-control[readonly] {
            background-color: #f8fafc;
            cursor: not-allowed;
        }

        /* ==================== NAVIGATION BUTTONS ==================== */
        .form-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }

        .nav-buttons {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 24px;
            font-size: 14px;
            font-weight: 500;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: #4f46e5;
            color: #fff;
        }

        .btn-primary:hover:not(:disabled) {
            background: #4338ca;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(79, 70, 229, 0.2);
        }

        .btn-secondary {
            background: #fff;
            color: #334155;
            border: 1px solid #e2e8f0;
        }

        .btn-secondary:hover:not(:disabled) {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .btn-success {
            background: #10b981;
            color: #fff;
        }

        .btn-success:hover {
            background: #059669;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(16, 185, 129, 0.2);
        }

        .btn-light-brand {
            background: #fff;
            color: #4f46e5;
            border: 1px solid #e2e8f0;
        }

        .btn-light-brand:hover {
            background: #f8fafc;
            border-color: #4f46e5;
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* ==================== STEP CONTENT ==================== */
        .step-content {
            display: none;
        }

        .step-content.active {
            display: block;
        }

        /* ==================== FORM ROW ==================== */
        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .step-indicator {
                gap: 10px;
            }

            .step-label {
                font-size: 10px;
            }
        }

        /* ==================== ALERTS ==================== */
        .alert-info {
            background: #e6f3ff;
            border: 1px solid #b8daff;
            color: #004085;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ==================== PAYROLL STYLES ==================== */
        .salary-breakdown {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .salary-breakdown table {
            margin-bottom: 0;
        }

        .salary-breakdown td {
            padding: 8px 12px;
            font-size: 13px;
        }

        .salary-breakdown .table-primary {
            background: #e0f2fe !important;
        }

        .salary-breakdown .table-success {
            background: #d1fae5 !important;
        }

        .salary-breakdown .table-danger {
            background: #fee2e2 !important;
        }

        .salary-breakdown .table-warning {
            background: #fef3c7 !important;
        }

        .salary-breakdown .table-info {
            background: #e0f2fe !important;
        }

        .salary-breakdown .table-secondary {
            background: #f1f5f9 !important;
        }

        .btn-group .btn-outline-primary {
            border-color: #e2e8f0;
            color: #64748b;
        }

        .btn-group .btn-outline-primary.active {
            background: #4f46e5;
            color: #fff;
            border-color: #4f46e5;
        }
    </style>
    @if ($salaryForm['enabled'] ?? false)
        @include('client.payroll.employee-structures.partials.assign-styles')
    @endif
@endsection

@section('content-area')
    <x-ui.page-header title="Edit Employee" :crumbs="[['label' => 'Employees', 'url' => route('employee.index')]]" />

    <div class="main-content" style="padding: 20px !important;">
        <!-- Main Form -->
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form action="{{ route('employee.complete.update', ['id' => encrypt($user->id)]) }}" method="post"
                    enctype="multipart/form-data" id="employeeForm" novalidate>
                    @csrf
                    <input type="hidden" name="current_step" id="current_step" value="1">
                    <input type="hidden" name="form_step" id="form_step" value="1">
                    <input type="hidden" name="employee_id" id="employee_id" value="{{ $user->employee_id }}">
                    <input type="hidden" name="user_id" id="user_id" value="{{ $user->id }}">

                    <!-- Step Wizard (7 steps now) -->
                    <div class="step-wizard">
                        <div class="step-indicator">
                            <div class="step-item active" data-step="1">
                                <div class="step-number">1</div>
                                <div class="step-label">Login Details</div>
                            </div>
                            <div class="step-item" data-step="2">
                                <div class="step-number">2</div>
                                <div class="step-label">Personal Info</div>
                            </div>
                            <div class="step-item" data-step="3">
                                <div class="step-number">3</div>
                                <div class="step-label">Job Details</div>
                            </div>
                            <div class="step-item" data-step="4">
                                <div class="step-number">4</div>
                                <div class="step-label">Location</div>
                            </div>
                            <div class="step-item" data-step="5">
                                <div class="step-number">5</div>
                                <div class="step-label">Bank Details</div>
                            </div>
                            <div class="step-item" data-step="6">
                                <div class="step-number">6</div>
                                <div class="step-label">Salary</div>
                            </div>
                            <div class="step-item" data-step="7">
                                <div class="step-number">7</div>
                                <div class="step-label">Documents</div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 1: Login Details -->
                    <div class="step-content active" id="step1">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-log-in"></i>
                                Login Details
                            </h5>

                            <!-- Profile Photo -->
                            <div class="profile-upload mb-4">
                                <div class="profile-image-container">
                                    @if ($user->basicDetails && $user->basicDetails->profile_image)
                                        <img src="{{ file_url($user->basicDetails->profile_image, 'profile_photo') }}"
                                            class="profile-image-preview" id="profileImagePreview" alt="Profile Image">
                                    @else
                                        <img src="{{ asset('assets/images/avatar/1.png') }}" class="profile-image-preview"
                                            id="profileImagePreview" alt="Profile Image">
                                    @endif
                                    <div class="profile-image-overlay" id="profileUploadBtn">
                                        <i class="feather-camera"></i>
                                    </div>
                                    <input type="file" name="profile_photo" id="profilePhotoInput" class="d-none"
                                        accept="image/*">
                                </div>
                                <div class="profile-help-text">
                                    <p class="mb-1"><i class="feather-info me-1"></i> Click to upload new photo</p>
                                    <small>Max size: 2MB (JPG, PNG)</small>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Full Name <span class="required">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-user"></i></span>
                                        <input type="text" class="form-control" name="name"
                                            value="{{ old('name', $user->name) }}" required>
                                    </div>
                                    @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Employee ID </label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-hash"></i></span>
                                        <input type="text" class="form-control" value="{{ $user->employee_id }}"
                                            readonly>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Official Email <span class="required">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-mail"></i></span>
                                        <input type="email" class="form-control" name="email"
                                            value="{{ old('email', $user->email) }}" required>
                                    </div>
                                    @error('email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Phone Number <span class="required">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-phone"></i></span>
                                        <input type="tel" class="form-control" name="contact"
                                            value="{{ old('contact', $user->contact) }}" required>
                                    </div>
                                    @error('contact')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-control">
                                    <option value="employee" {{ $user->role == 'employee' ? 'selected' : '' }}>Employee
                                    </option>
                                    <option value="manager" {{ $user->role == 'manager' ? 'selected' : '' }}>Manager
                                    </option>
                                    <option value="hr" {{ $user->role == 'hr' ? 'selected' : '' }}>HR</option>
                                </select>
                                @error('role')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Personal Information (with Aadhaar, PAN, Passport) -->
                    <div class="step-content" id="step2">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-user"></i>
                                Personal Information
                            </h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Personal Email</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-mail"></i></span>
                                        <input type="email" class="form-control" name="personal_email"
                                            value="{{ old('personal_email', $user->basicDetails->personal_email ?? '') }}">
                                    </div>
                                    @error('personal_email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Alternate Phone</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-phone"></i></span>
                                        <input type="tel" class="form-control" name="alternate_phone"
                                            value="{{ old('alternate_phone', $user->basicDetails->alternate_phone ?? '') }}">
                                    </div>
                                    @error('alternate_phone')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Gender</label>
                                    <select name="gender" class="form-control">
                                        <option value="">Select Gender</option>
                                        <option value="m"
                                            {{ old('gender', $user->basicDetails->gender ?? '') == 'm' ? 'selected' : '' }}>
                                            Male</option>
                                        <option value="f"
                                            {{ old('gender', $user->basicDetails->gender ?? '') == 'f' ? 'selected' : '' }}>
                                            Female</option>
                                        <option value="o"
                                            {{ old('gender', $user->basicDetails->gender ?? '') == 'o' ? 'selected' : '' }}>
                                            Other</option>
                                    </select>
                                    @error('gender')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Date of Birth</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-calendar"></i></span>
                                        <input type="date" class="form-control" name="dob"
                                            value="{{ old('dob', $user->basicDetails->dob ?? '') }}">
                                    </div>
                                    @error('dob')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Blood Group</label>
                                    <input type="text" class="form-control" name="blood_group"
                                        value="{{ old('blood_group', $user->basicDetails->blood_group ?? '') }}">
                                    @error('blood_group')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Marital Status</label>
                                    <select name="marital_status" class="form-control">
                                        <option value="">Select Status</option>
                                        <option value="single"
                                            {{ old('marital_status', $user->basicDetails->marital_status ?? '') == 'single' ? 'selected' : '' }}>
                                            Single</option>
                                        <option value="married"
                                            {{ old('marital_status', $user->basicDetails->marital_status ?? '') == 'married' ? 'selected' : '' }}>
                                            Married</option>
                                        <option value="divorced"
                                            {{ old('marital_status', $user->basicDetails->marital_status ?? '') == 'divorced' ? 'selected' : '' }}>
                                            Divorced</option>
                                    </select>
                                    @error('marital_status')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Father's Name</label>
                                    <input type="text" class="form-control" name="father_name"
                                        value="{{ old('father_name', $user->basicDetails->father_name ?? '') }}">
                                    @error('father_name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Mother's Name</label>
                                    <input type="text" class="form-control" name="mother_name"
                                        value="{{ old('mother_name', $user->basicDetails->mother_name ?? '') }}">
                                    @error('mother_name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <!-- MOVED FIELDS FROM STEP 5 -->
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Aadhaar Number</label>
                                    <input type="text" class="form-control" name="aadhaar_no"
                                        value="{{ old('aadhaar_no', $user->basicDetails->aadhaar_no ?? '') }}">
                                    @error('aadhaar_no')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">PAN Number</label>
                                    <input type="text" class="form-control" name="pan_no"
                                        value="{{ old('pan_no', $user->basicDetails->pan_no ?? '') }}">
                                    @error('pan_no')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Passport Number</label>
                                    <input type="text" class="form-control" name="passport_number"
                                        value="{{ old('passport_number', $user->basicDetails->passport_number ?? '') }}">
                                    @error('passport_number')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nationality</label>
                                    <select class="form-control" name="nationality">
                                        <option value="Indian"
                                            {{ old('nationality', $user->basicDetails->nationality ?? '') == 'Indian' ? 'selected' : '' }}>
                                            Indian</option>
                                    </select>
                                    @error('nationality')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                            </div>
                            <div class="form-group">
                                <label class="form-label">Languages</label>
                                <select class="form-control select2" name="language[]" multiple>
                                    @php
                                        $selectedLanguages = [];
                                        if ($user->basicDetails && $user->basicDetails->language) {
                                            $selectedLanguages = json_decode($user->basicDetails->language, true);
                                        }
                                    @endphp
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->id }}"
                                            {{ in_array($language->id, old('language', $selectedLanguages ?? [])) ? 'selected' : '' }}>
                                            {{ $language->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('language')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>


                            <div class="form-group">
                                <label class="form-label">About</label>
                                <textarea class="form-control" name="about" rows="3">{{ old('about', $user->basicDetails->about ?? '') }}</textarea>
                                @error('about')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Job Details -->
                    <div class="step-content" id="step3">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-briefcase"></i>
                                Job Details
                            </h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Department</label>
                                    <select name="department" class="form-control">
                                        <option value="">Select Department</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->id }}"
                                                {{ old('department', $user->jobDetails->department ?? '') == $department->id ? 'selected' : '' }}>
                                                {{ $department->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('department')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Designation</label>
                                    <select name="designation" class="form-control">
                                        <option value="">Select Designation</option>
                                        @foreach ($designations as $designation)
                                            <option value="{{ $designation->id }}"
                                                {{ old('designation', $user->jobDetails->designation ?? '') == $designation->id ? 'selected' : '' }}>
                                                {{ $designation->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('designation')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Reporting Head(s)</label>
                                    @php
                                        $selectedReportingHeadIds = old('reporting_head', $user->reportingHeads->pluck('id')->all());
                                    @endphp
                                    <select name="reporting_head[]" class="form-control select2" multiple>
                                        @foreach ($employees as $employee)
                                            @if ($employee->id != $user->id)
                                                <option value="{{ $employee->id }}"
                                                    {{ in_array($employee->id, $selectedReportingHeadIds) ? 'selected' : '' }}>
                                                    {{ $employee->name }}
                                                </option>
                                            @endif
                                        @endforeach
                                    </select>
                                    @error('reporting_head')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Employment Type</label>
                                    <select name="employment_type" class="form-control">
                                        <option value="full-time"
                                            {{ old('employment_type', $user->jobDetails->employment_type ?? '') == 'full-time' ? 'selected' : '' }}>
                                            Full-Time</option>
                                        <option value="part-time"
                                            {{ old('employment_type', $user->jobDetails->employment_type ?? '') == 'part-time' ? 'selected' : '' }}>
                                            Part-Time</option>
                                        <option value="contract"
                                            {{ old('employment_type', $user->jobDetails->employment_type ?? '') == 'contract' ? 'selected' : '' }}>
                                            Contract</option>
                                    </select>
                                    @error('employment_type')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Work Type</label>
                                    <select name="type" class="form-control">
                                        <option value="office"
                                            {{ old('type', $user->jobDetails->type ?? '') == 'office' ? 'selected' : '' }}>
                                            Office</option>
                                        <option value="field"
                                            {{ old('type', $user->jobDetails->type ?? '') == 'field' ? 'selected' : '' }}>
                                            Field</option>
                                    </select>
                                    @error('type')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Attendance Location</label>
                                    <select name="branch" class="form-control">
                                        <option value="">{{ $branches->count() > 1 ? 'All Locations' : '-- None --' }}</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}"
                                                {{ old('branch', $user->jobDetails->office_branch ?? '') == $branch->id ? 'selected' : '' }}>
                                                {{ $branch->name }}
                                            </option>
                                        @endforeach

                                    </select>
                                    @error('branch')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Branch</label>
                                    <select name="company_branch" class="form-control">
                                        <option value="">-- None --</option>
                                        @foreach ($companyBranches ?? [] as $companyBranch)
                                            <option value="{{ $companyBranch->id }}"
                                                {{ old('company_branch', $user->jobDetails->branch_id ?? '') == $companyBranch->id ? 'selected' : '' }}>
                                                {{ $companyBranch->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('company_branch')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Date of Joining</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-calendar"></i></span>
                                        <input type="date" class="form-control" name="joining_date"
                                            value="{{ old('joining_date', $user->jobDetails->joining_date ?? '') }}">
                                    </div>
                                    @error('joining_date')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Leave Types Assigned </label>
                                    <select name="leave_type_assigned[]" class="form-control select2" multiple>
                                        <option value="">Select Leave Types</option>
                                        @foreach ($leave_types as $leave_type)
                                            @php
                                                $selectedLeaveTypes = old(
                                                    'leave_type_assigned',
                                                    json_decode($user->jobDetails->leave_assigned ?? '[]', true),
                                                );
                                                $isSelected =
                                                    is_array($selectedLeaveTypes) &&
                                                    in_array($leave_type->id, $selectedLeaveTypes);
                                            @endphp
                                            <option value="{{ $leave_type->id }}" {{ $isSelected ? 'selected' : '' }}>
                                                {{ $leave_type->name }} ({{ ucfirst($leave_type->credit_type) }}:
                                                {{ $leave_type->credit_value }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('leave_type_assigned')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                {{-- <div class="form-group">
                                    <label class="form-label">Status <span class="required">*</span></label>
                                    <select name="status" class="form-control" required>
                                        <option value="1"
                                            {{ old('status', $user->status) == '1' ? 'selected' : '' }}>Active</option>
                                        <option value="0"
                                            {{ old('status', $user->status) == '0' ? 'selected' : '' }}>Inactive</option>
                                    </select>
                                    @error('status')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div> --}}
                            </div>
                        </div>
                    </div>

                    <!-- Step 4: Location -->
                    <div class="step-content" id="step4">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-map-pin"></i>
                                Address Details
                            </h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Country</label>
                                    <select class="form-control" name="country" id="country">
                                        <option value="">Select Country</option>
                                        @foreach ($countries as $country)
                                            <option value="{{ $country->country_code }}"
                                                {{ old('country', $user->location->country ?? '') == $country->country_code ? 'selected' : '' }}>
                                                {{ $country->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('country')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">State</label>
                                    <select class="form-control" name="state" id="state">
                                        <option value="">Select State</option>
                                        @if ($user->location && $user->location->state)
                                            <option value="{{ $user->location->state }}" selected>
                                                {{ $user->location->state }}</option>
                                        @endif
                                    </select>
                                    @error('state')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">City</label>
                                    <select class="form-control" name="city" id="city">
                                        <option value="">Select City</option>
                                        @if ($user->location && $user->location->city)
                                            <option value="{{ $user->location->city }}" selected>
                                                {{ $user->location->city }}</option>
                                        @endif
                                    </select>
                                    @error('city')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Pin Code</label>
                                    <input type="text" class="form-control" name="pin_code"
                                        value="{{ old('pin_code', $user->location->pincode ?? '') }}">
                                    @error('pin_code')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Permanent Address</label>
                                <textarea class="form-control" name="permanent_address" rows="2">{{ old('permanent_address', $user->location->permanent_address ?? '') }}</textarea>
                                @error('permanent_address')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label">Current Address</label>
                                <textarea class="form-control" name="current_address" rows="2">{{ old('current_address', $user->location->address ?? '') }}</textarea>
                                @error('current_address')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <!-- Step 5: Bank Details (Now only Bank Info) -->
                    <div class="step-content" id="step5">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-credit-card"></i>
                                Bank Details
                            </h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" class="form-control" name="bank_name"
                                        value="{{ old('bank_name', $user->bankDetails->bank_name ?? '') }}">
                                    @error('bank_name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Account Number</label>
                                    <input type="text" class="form-control" name="account_number"
                                        value="{{ old('account_number', $user->bankDetails->account_number ?? '') }}">
                                    @error('account_number')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">IFSC Code</label>
                                    <input type="text" class="form-control" name="ifsc"
                                        value="{{ old('ifsc', $user->bankDetails->ifsc ?? '') }}">
                                    @error('ifsc')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Branch Name</label>
                                    <input type="text" class="form-control" name="branch_name"
                                        value="{{ old('branch_name', $user->bankDetails->branch_name ?? '') }}">
                                    @error('branch_name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">UAN Number</label>
                                    <input type="text" class="form-control" name="uan_no" placeholder="UAN Number"
                                        value="{{ old('uan_no', $user->bankDetails->uan_no ?? '') }}">
                                    @error('uan_no')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-group">
                                    <label class="form-label">PF Number</label>
                                    <input type="text" class="form-control" name="pf_no" placeholder="PF number"
                                        value="{{ old('pf_no', $user->bankDetails->pf_no ?? '') }}">
                                    @error('pf_no')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">ESIC Number</label>
                                    <input type="text" class="form-control" name="esic_no" placeholder="ESIC Number"
                                        value="{{ old('esic_no', $user->bankDetails->esic_no ?? '') }}">
                                    @error('esic_no')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            {{-- <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Salary</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="feather-dollar-sign"></i></span>
                                        <input type="number" step="0.01" class="form-control" name="salary"
                                            value="{{ old('salary', $user->jobDetails->salary ?? '') }}">
                                    </div>
                                    <small class="text-muted">Monthly gross salary (will be updated from payroll)</small>
                                    @error('salary')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div> --}}
                        </div>
                    </div>

                    <!-- Step 6: Salary Structure (same form as Payroll → Employee Payroll Structures) -->
                    <div class="step-content" id="step6">
                        <div class="form-section">
                            <h5 class="section-title">Salary Structure</h5>

                            @if ($salaryForm['enabled'] ?? false)
                                <div class="alert-info mb-3">
                                    <i class="feather-info"></i>
                                    <span>Same as Payroll → Employee Payroll Structures: pick a structure template (or components), enter the Annual CTC and save. Saving creates a new salary revision; leave "Keep the current salary" ticked to change nothing.</span>
                                </div>

                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="skip_salary_step">
                                    <label class="form-check-label fw-semibold" for="skip_salary_step">Keep the current salary (no change)</label>
                                </div>

                                <div id="wizardSalaryNotice" class="alert alert-info d-none" style="font-size:12px;"></div>

                                <div id="wizardSalaryForm">
                                    @include('client.payroll.employee-structures.partials.assign-fields', [
                                        'structures' => $salaryForm['structures'],
                                        'components' => $salaryForm['components'],
                                        'showEmployee' => false,
                                    ])
                                </div>
                            @else
                                <div class="alert-info">
                                    <i class="feather-info"></i>
                                    <span>The salary is set under Payroll → Employee Payroll Structures by someone with payroll access. Click Next to continue.</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Step 7: Documents -->
                    <div class="step-content" id="step7">
                        <div class="form-section">
                            <h5 class="section-title">
                                <i class="feather-file"></i>
                                Document Uploads
                            </h5>

                            <div class="form-group">
                                <label class="form-label">Experience Letter</label>
                                <input type="file" class="form-control" name="experience_letter">
                                @if ($user->basicDetails && $user->basicDetails->experience_letter)
                                    <div class="file-preview">
                                        <span>Current file:</span>
                                        <a href="{{ file_url($user->basicDetails->experience_letter, 'employee_document') }}" target="_blank"
                                            class="existing-file">
                                            <i class="feather-file-text"></i> View Document
                                        </a>
                                    </div>
                                @endif
                                @error('experience_letter')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label">10th Marksheet</label>
                                <input type="file" class="form-control" name="tenth_marksheet">
                                @if ($user->basicDetails && $user->basicDetails->tenth_marksheet)
                                    <div class="file-preview">
                                        <span>Current file:</span>
                                        <a href="{{ file_url($user->basicDetails->tenth_marksheet, 'employee_document') }}" target="_blank"
                                            class="existing-file">
                                            <i class="feather-file-text"></i> View Document
                                        </a>
                                    </div>
                                @endif
                                @error('tenth_marksheet')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label">12th Marksheet</label>
                                <input type="file" class="form-control" name="twelfth_marksheet">
                                @if ($user->basicDetails && $user->basicDetails->twelfth_marksheet)
                                    <div class="file-preview">
                                        <span>Current file:</span>
                                        <a href="{{ file_url($user->basicDetails->twelfth_marksheet, 'employee_document') }}" target="_blank"
                                            class="existing-file">
                                            <i class="feather-file-text"></i> View Document
                                        </a>
                                    </div>
                                @endif
                                @error('twelfth_marksheet')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="form-group">
                                <label class="form-label">Highest Qualification</label>
                                <input type="file" class="form-control" name="highest_qualification_certificate">
                                @if ($user->basicDetails && $user->basicDetails->highest_qualification_certificate)
                                    <div class="file-preview">
                                        <span>Current file:</span>
                                        <a href="{{ file_url($user->basicDetails->highest_qualification_certificate, 'employee_document') }}"
                                            target="_blank" class="existing-file">
                                            <i class="feather-file-text"></i> View Document
                                        </a>
                                    </div>
                                @endif
                                @error('highest_qualification_certificate')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="alert-info mt-4">
                                <i class="feather-info"></i>
                                <span>Upload new files only if you want to replace existing documents.</span>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Buttons -->
                    <div class="form-navigation">
                        <div class="nav-buttons">
                            <button type="button" class="btn btn-secondary" id="prevBtn" disabled>
                                <i class="feather-arrow-left"></i> Previous
                            </button>
                            <button type="button" class="btn btn-primary" id="nextBtn">
                                Next <i class="feather-arrow-right"></i>
                            </button>
                            <button type="submit" class="btn btn-success" id="submitBtn" style="display: none;">
                                <i class="feather-check"></i> Update Employee
                            </button>
                        </div>
                        <a href="{{ route('employee.index') }}" class="btn btn-light-brand">
                            <i class="feather-x"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script-area')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <script>
        // Configure toastr
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "3000",
            "extendedTimeOut": "1000",
            "showEasing": "swing",
            "hideEasing": "linear",
            "showMethod": "fadeIn",
            "hideMethod": "fadeOut"
        };

        let currentStep = 1;
        const totalSteps = 7;
        let employeeId = '{{ $user->employee_id }}';
        let userId = '{{ $user->id }}';

        $(document).ready(function() {
            // Initialize Select2
            // $('.select2').select2({
            //     placeholder: 'Select Languages',
            //     allowClear: true,
            //     width: '100%'
            // });

            // Profile image upload
            $('#profileUploadBtn, #profileImagePreview').click(function() {
                $('#profilePhotoInput').click();
            });

            $('#profilePhotoInput').change(function(e) {
                const file = e.target.files[0];
                if (file) {
                    if (file.size > 2 * 1024 * 1024) {
                        toastr.error('File size must be less than 2MB');
                        $(this).val('');
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = function(e) {
                        $('#profileImagePreview').attr('src', e.target.result);
                    }
                    reader.readAsDataURL(file);
                }
            });

            // Load states
            $('#country').change(function() {
                const countryCode = $(this).val();
                if (countryCode) {
                    $.ajax({
                        url: "{{ route('get.states') }}",
                        type: "GET",
                        data: {
                            country_code: countryCode
                        },
                        success: function(data) {
                            $('#state').html('<option value="">Select State</option>');
                            $.each(data, function(key, state) {
                                $('#state').append('<option value="' + state
                                    .state_code + '">' + state.name + '</option>');
                            });

                            @if ($user->location && $user->location->state)
                                $('#state').val('{{ $user->location->state }}');
                            @endif
                        }
                    });
                }
            });

            // Load cities
            $('#state').change(function() {
                const stateCode = $(this).val();
                if (stateCode) {
                    $.ajax({
                        url: "{{ route('get.cities') }}",
                        type: "GET",
                        data: {
                            state_code: stateCode
                        },
                        success: function(data) {
                            $('#city').html('<option value="">Select City</option>');
                            $.each(data, function(key, city) {
                                $('#city').append('<option value="' + city.city_code +
                                    '">' + city.name + '</option>');
                            });

                            @if ($user->location && $user->location->city)
                                $('#city').val('{{ $user->location->city }}');
                            @endif
                        }
                    });
                }
            });

            // Trigger country change if country exists
            @if ($user->location && $user->location->country)
                $('#country').trigger('change');
            @endif

            // ==================== STEP 6: SALARY STRUCTURE ====================
            // Same form + endpoint as Payroll → Employee Payroll Structures
            // (partials/assign-fields + assign-script, payroll-employee-structures.store).
            // "Keep the current salary" is ticked when a salary exists, so
            // walking through the wizard never changes it by accident.

            $('#skip_salary_step').on('change', function() {
                $('#wizardSalaryForm').toggle(!this.checked);
            });

            if (window.PayrollAssignForm && $('#payrollAssignFields').length) {
                PayrollAssignForm.load(userId, function(d) {
                    if (d.current) {
                        $('#wizardSalaryNotice').removeClass('d-none').html(
                            '<i class="feather-info me-1"></i> Current salary structure effective ' +
                            d.current.effective_from_display + ' (CTC ₹' + Number(d.current.ctc).toLocaleString('en-IN', {minimumFractionDigits: 2}) + '). ' +
                            'Untick "Keep the current salary" to revise it: the same date corrects it, a new date adds a new version.'
                        );
                        $('#skip_salary_step').prop('checked', true).trigger('change');
                    }
                });
            }


            // Show first step
            showStep(currentStep);

            // ==================== STEP NAVIGATION ====================

            // Next button click
            $('#nextBtn').click(function() {
                if (validateStep(currentStep)) {
                    saveStep(currentStep, function() {
                        if (currentStep < totalSteps) {
                            currentStep++;
                            showStep(currentStep);
                            window.scrollTo({
                                top: 0,
                                behavior: 'smooth'
                            });
                        }
                    });
                }
            });

            // Previous button click
            $('#prevBtn').click(function() {
                if (currentStep > 1) {
                    // Going back from the salary step never saves it.
                    if (currentStep === 6) {
                        currentStep--;
                        showStep(currentStep);
                        return;
                    }
                    // Save current step before going back
                    if (validateStep(currentStep)) {
                        saveStep(currentStep, function() {
                            currentStep--;
                            showStep(currentStep);
                            window.scrollTo({
                                top: 0,
                                behavior: 'smooth'
                            });
                        });
                    } else {
                        currentStep--;
                        showStep(currentStep);
                        window.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    }
                }
            });

            // Form submission - only on last step
            $('#employeeForm').submit(function(e) {
                e.preventDefault();

                if (currentStep === totalSteps) {
                    if (validateStep(currentStep)) {
                        saveStep(currentStep, function() {
                            submitForm();
                        });
                    }
                } else {
                    toastr.info('Please complete all steps before submitting');
                }
            });
        });

        // ==================== STEP DISPLAY FUNCTION ====================

        function showStep(step) {
            // Hide all steps
            $('.step-content').removeClass('active');
            $(`#step${step}`).addClass('active');

            // Update step indicators
            $('.step-item').removeClass('active completed');
            for (let i = 1; i <= totalSteps; i++) {
                if (i < step) {
                    $(`.step-item[data-step="${i}"]`).removeClass('active').addClass('completed');
                } else if (i === step) {
                    $(`.step-item[data-step="${i}"]`).addClass('active').removeClass('completed');
                }
            }

            // Update buttons
            $('#prevBtn').prop('disabled', step === 1);

            if (step === totalSteps) {
                $('#nextBtn').hide();
                $('#submitBtn').show();
            } else {
                $('#nextBtn').show();
                $('#submitBtn').hide();
            }

            $('#current_step').val(step);
        }

        // ==================== VALIDATION FUNCTIONS ====================

        function validateStep(step) {
            // Remove existing errors
            $(`#step${step} .is-invalid`).removeClass('is-invalid');
            $(`#step${step} .invalid-feedback`).remove();

            let isValid = true;
            const currentStepElement = $(`#step${step}`);

            if (step === 1) {
                // Validate Step 1
                const name = currentStepElement.find('input[name="name"]');
                if (!name.val().trim()) {
                    showError(name, 'Name is required');
                    isValid = false;
                }

                const email = currentStepElement.find('input[name="email"]');
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!email.val()) {
                    showError(email, 'Email is required');
                    isValid = false;
                } else if (!emailRegex.test(email.val())) {
                    showError(email, 'Please enter a valid email');
                    isValid = false;
                }

                const phone = currentStepElement.find('input[name="contact"]');
                const phoneRegex = /^\d{10}$/;
                if (!phone.val()) {
                    showError(phone, 'Phone number is required');
                    isValid = false;
                } else if (!phoneRegex.test(phone.val())) {
                    showError(phone, 'Phone must be 10 digits');
                    isValid = false;
                }
            }

            if (step === 2) {
                // Validate Step 2 (Personal Information is optional — only
                // validate the format of whatever was actually filled in)

                // Add Aadhaar validation
                const aadhaar = currentStepElement.find('input[name="aadhaar_no"]');
                if (aadhaar.val() && !/^\d{12}$/.test(aadhaar.val())) {
                    showError(aadhaar, 'Please enter a valid 12-digit Aadhaar number');
                    isValid = false;
                }

                // Add PAN validation
                const pan = currentStepElement.find('input[name="pan_no"]');
                if (pan.val() && !/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/.test(pan.val().toUpperCase())) {
                    showError(pan, 'Please enter a valid PAN number');
                    isValid = false;
                }
            }

            if (step === 3) {
                // Validate Step 3
            }

            if (step === 4) {
                // Validate Step 4
                const permanentAddress = currentStepElement.find('textarea[name="permanent_address"]');
                if (permanentAddress.val() && permanentAddress.val().trim().length > 0) {
                    // Optional validation if needed
                }
            }

            if (step === 5) {
                // Validate Step 5 (Bank Details) - only IFSC format check
                const ifsc = currentStepElement.find('input[name="ifsc"]');
                if (ifsc.val() && !/^[A-Z]{4}0[A-Z0-9]{6}$/.test(ifsc.val().toUpperCase())) {
                    showError(ifsc, 'Please enter a valid IFSC code');
                    isValid = false;
                }
            }

            if (!isValid) {
                const firstError = $(`#step${step} .is-invalid:first`);
                if (firstError.length) {
                    $('html, body').animate({
                        scrollTop: firstError.offset().top - 150
                    }, 400);
                }
            }

            return isValid;
        }

        function showError(element, message) {
            element.addClass('is-invalid');
            if (!element.next('.invalid-feedback').length) {
                element.after(`<div class="invalid-feedback">${message}</div>`);
            } else {
                element.next('.invalid-feedback').text(message);
            }
        }

        // ==================== AJAX FUNCTIONS ====================

        // Step 6 is saved through payroll-employee-structures.store, exactly
        // like the Assign / Revise drawer (approval workflow, arrears and
        // revision log included) — or skipped while "Keep the current salary"
        // is ticked.
        function saveSalaryStep(callback) {
            if (!window.PayrollAssignForm || !$('#payrollAssignFields').length || $('#skip_salary_step').is(':checked')) {
                if (callback) callback();
                return;
            }

            const btn = $('#nextBtn').is(':visible') ? $('#nextBtn') : $('#submitBtn');
            const originalText = btn.html();
            btn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled', true);

            PayrollAssignForm.save(userId, {
                success: function(response) {
                    btn.html(originalText).prop('disabled', false);
                    toastr.success(response.message || 'Salary structure saved');
                    if (callback) callback();
                },
                error: function() {
                    btn.html(originalText).prop('disabled', false);
                }
            });
        }

        function saveStep(step, callback) {
            if (step === 6) {
                saveSalaryStep(callback);
                return;
            }

            const nextBtn = $('#nextBtn');
            const submitBtn = $('#submitBtn');
            const originalText = nextBtn.is(':visible') ? nextBtn.html() : submitBtn.html();

            // Show loading state
            if (nextBtn.is(':visible')) {
                nextBtn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled', true);
            } else {
                submitBtn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled',
                    true);
            }

            const formData = new FormData($('#employeeForm')[0]);
            formData.append('step', step);
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('employee_id', employeeId);
            formData.append('user_id', userId);

            $.ajax({
                url: "{{ route('employee.update.step', ['id' => encrypt($user->id)]) }}",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    // Restore button state
                    if (nextBtn.is(':visible')) {
                        nextBtn.html(originalText).prop('disabled', false);
                    } else {
                        submitBtn.html(originalText).prop('disabled', false);
                    }

                    if (response.success) {
                        toastr.success(response.message || `Step ${step} saved successfully`);
                        if (callback) callback();
                    }
                },
                error: function(xhr) {
                    // Restore button state
                    if (nextBtn.is(':visible')) {
                        nextBtn.html(originalText).prop('disabled', false);
                    } else {
                        submitBtn.html(originalText).prop('disabled', false);
                    }

                    if (xhr.status === 422) {
                        const errors = xhr.responseJSON.errors;

                        // Clear previous errors
                        $('.is-invalid').removeClass('is-invalid');
                        $('.invalid-feedback').remove();

                        // Display new errors
                        $.each(errors, function(field, messages) {
                            const input = $(`[name="${field}"]`);
                            if (input.length) {
                                input.addClass('is-invalid');
                                if (!input.next('.invalid-feedback').length) {
                                    input.after(`<div class="invalid-feedback">${messages[0]}</div>`);
                                }
                            } else {
                                // Handle array fields like language[]
                                const arrayInput = $(`[name="${field}[]"]`);
                                if (arrayInput.length) {
                                    arrayInput.addClass('is-invalid');
                                    if (!arrayInput.next('.invalid-feedback').length) {
                                        arrayInput.after(
                                            `<div class="invalid-feedback">${messages[0]}</div>`);
                                    }
                                }
                            }
                        });

                        toastr.error('Please fix the errors and try again');

                        // Scroll to first error
                        const firstError = $('.is-invalid:first');
                        if (firstError.length) {
                            $('html, body').animate({
                                scrollTop: firstError.offset().top - 150
                            }, 400);
                        }
                    } else {
                        toastr.error(xhr.responseJSON?.message || 'An error occurred while saving');
                    }
                }
            });
        }

        function submitForm() {
            $('#submitBtn').html('<span class="spinner-border spinner-border-sm me-2"></span>Submitting...').prop(
                'disabled', true);

            const formData = new FormData($('#employeeForm')[0]);
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('employee_id', employeeId);
            formData.append('user_id', userId);

            $.ajax({
                url: "{{ route('employee.complete.update', ['id' => encrypt($user->id)]) }}",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        toastr.success('Employee updated successfully!');

                        setTimeout(function() {
                            window.location.href = "{{ route('employee.index') }}";
                        }, 1500);
                    } else {
                        $('#submitBtn').html('<i class="feather-check"></i> Update Employee').prop('disabled',
                            false);
                        toastr.error(response.message || 'Error updating employee');
                    }
                },
                error: function(xhr) {
                    $('#submitBtn').html('<i class="feather-check"></i> Update Employee').prop('disabled',
                        false);

                    if (xhr.status === 422) {
                        const errors = xhr.responseJSON.errors;
                        displayErrors(errors, currentStep);
                        toastr.error('Please fix the errors and try again');

                        const firstError = $(`.is-invalid:first`);
                        if (firstError.length) {
                            $('html, body').animate({
                                scrollTop: firstError.offset().top - 150
                            }, 400);
                        }
                    } else {
                        toastr.error('An error occurred while submitting the form');
                    }
                }
            });
        }

        function displayErrors(errors, step) {
            const stepElement = $(`#step${step}`);

            $.each(errors, function(field, messages) {
                const input = stepElement.find(`[name="${field}"]`);
                if (input.length) {
                    showError(input, messages[0]);
                } else {
                    const arrayInput = stepElement.find(`[name="${field}[]"]`);
                    if (arrayInput.length) {
                        showError(arrayInput, messages[0]);
                    }
                }
            });
        }
    </script>
    @if ($salaryForm['enabled'] ?? false)
        {{-- Step 6: shared salary form behaviour (window.PayrollAssignForm) --}}
        @include('client.payroll.employee-structures.partials.assign-script', ['structures' => $salaryForm['structures']])
    @endif
@endsection
