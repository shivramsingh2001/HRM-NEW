@extends('client.layout.master')

@section('style')
    <style>
        /* Classic Design */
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

        /* Form Sections */
        .form-section {
            background: #fff;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f5f9;
            letter-spacing: 0.5px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            font-size: 14px;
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
            font-size: 14px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: #0d6efd;
            outline: none;
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.1);
        }

        .form-control.is-invalid {
            border-color: #ef4444;
        }

        .invalid-feedback {
            color: #ef4444;
            font-size: 12px;
            margin-top: 4px;
        }

        /* Profile Image */
        .profile-upload {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 15px;
            background: #f8fafc;
            border-radius: 8px;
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
            background: #0d6efd;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            cursor: pointer;
            border: 2px solid #fff;
        }

        .profile-image-overlay i {
            font-size: 16px;
        }

        .profile-help-text {
            font-size: 12px;
            color: #64748b;
        }

        /* Navigation Buttons */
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
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: #0d6efd;
            color: #fff;
        }

        .btn-primary:hover:not(:disabled) {
            background: #0b5ed7;
        }

        .btn-secondary {
            background: #fff;
            color: #334155;
            border: 1px solid #e2e8f0;
        }

        .btn-secondary:hover:not(:disabled) {
            background: #f8fafc;
            border-color: #cbd5e0;
        }

        .btn-success {
            background: #10b981;
            color: #fff;
        }

        .btn-success:hover {
            background: #0d9488;
        }

        .btn-light {
            background: #fff;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }

        .btn-light:hover {
            background: #f8fafc;
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Step Content */
        .step-content {
            display: none;
        }

        .step-content.active {
            display: block;
        }

        /* Form Layout */
        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        /* Document Upload */
        .file-input {
            padding: 8px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            width: 100%;
        }

        .file-input::-webkit-file-upload-button {
            background: #f1f5f9;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            color: #334155;
            font-weight: 500;
            margin-right: 10px;
            cursor: pointer;
        }

        /* Alert */
        .alert-info {
            background: #e6f3ff;
            border: 1px solid #b8daff;
            color: #004085;
            padding: 12px 16px;
            border-radius: 6px;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
    </style>
    @if ($salaryForm['enabled'] ?? false)
        @include('client.payroll.employee-structures.partials.assign-styles')
    @endif
@endsection

@section('content-area')
    <!-- Page Header -->

    <x-ui.page-header title="Add Employee" :crumbs="[['label' => 'Employees', 'url' => route('employee.index')]]" />

    <div class="main-content" style="padding: 20px !important;">
        {{-- <div class="container-fluid"> --}}
        <!-- Main Form -->
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form action="{{ route('employee.store.step') }}" method="post" enctype="multipart/form-data"
                    id="employeeForm" novalidate>
                    @csrf
                    <input type="hidden" name="current_step" id="current_step" value="1">
                    <input type="hidden" name="form_step" id="form_step" value="1">
                    <input type="hidden" name="employee_id" id="employee_id" value="{{ session('employee_id') }}">

                    <!-- Step Indicator -->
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
                            <h5 class="section-title">Login Credentials</h5>

                            <div class="profile-upload mb-4">
                                <div class="profile-image-container">
                                    <img src="{{ asset('assets/images/avatar/1.png') }}" class="profile-image-preview"
                                        id="profileImagePreview" alt="Profile">
                                    <div class="profile-image-overlay" id="profileUploadBtn">
                                        <i class="feather-camera"></i>
                                    </div>
                                    <input type="file" name="profile_photo" id="profilePhotoInput" class="d-none"
                                        accept="image/*">
                                </div>
                                <div class="profile-help-text">
                                    <p class="mb-1"><i class="feather-info me-1"></i> Upload profile picture</p>
                                    <small>Max size: 2MB (JPG, PNG)</small>
                                </div>
                            </div>

                            @php $empIdManual = \App\Services\User\EmployeeIdService::isManual((int) auth()->user()->tenant_id); @endphp
                            {{-- Employee ID (manual employee ID plan, phase 2): blank = auto in auto mode --}}
                            <div class="form-group">
                                <label class="form-label">Employee ID @if ($empIdManual)<span class="required">*</span>@endif</label>
                                <input type="text" class="form-control js-employee-id-input" name="custom_employee_id"
                                    maxlength="20" autocomplete="off" value="{{ old('custom_employee_id') }}"
                                    data-required="{{ $empIdManual ? '1' : '0' }}"
                                    data-check-url="{{ route('employee.id-check') }}"
                                    placeholder="{{ $empIdManual ? 'e.g. EMP-101' : 'Leave blank to create one automatically' }}">
                                <small class="form-text js-employee-id-status text-muted">Letters, numbers, - _ or /, up to 20. Employees log in to the app with this ID.</small>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Full Name <span class="required">*</span></label>
                                <input type="text" class="form-control" name="name" placeholder="Enter full name"
                                    value="{{ old('name') }}" required>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Official Email <span class="required">*</span></label>
                                    <input type="email" class="form-control" name="email"
                                        placeholder="official@company.com" value="{{ old('email') }}" required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Phone Number <span class="required">*</span></label>
                                    <input type="tel" class="form-control" name="contact"
                                        placeholder="10 digit mobile" value="{{ old('contact') }}" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Password <span class="required">*</span></label>
                                    <input type="password" class="form-control" name="password"
                                        placeholder="6-10 characters" required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Confirm Password <span class="required">*</span></label>
                                    <input type="password" class="form-control" name="password_confirmation"
                                        placeholder="Re-enter password" required>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-control">
                                    <option value="employee">Employee</option>
                                    <option value="manager">Manager</option>
                                    <option value="hr">HR</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Personal Information -->
                    <div class="step-content" id="step2">
                        <div class="form-section">
                            <h5 class="section-title">Personal Details</h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Personal Email</label>
                                    <input type="email" class="form-control" name="personal_email"
                                        placeholder="personal@email.com">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Alternate Phone</label>
                                    <input type="tel" class="form-control" name="alternate_phone"
                                        placeholder="Alternate number">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Gender</label>
                                    <select name="gender" class="form-control">
                                        <option value="">Select Gender</option>
                                        <option value="m">Male</option>
                                        <option value="f">Female</option>
                                        <option value="o">Other</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" name="dob">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Blood Group</label>
                                    <input type="text" class="form-control" name="blood_group"
                                        placeholder="e.g., O+">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Marital Status</label>
                                    <select name="marital_status" class="form-control">
                                        <option value="">Select Status</option>
                                        <option value="single">Single</option>
                                        <option value="married">Married</option>
                                        <option value="divorced">Divorced</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Father's Name</label>
                                    <input type="text" class="form-control" name="father_name"
                                        placeholder="Father's name">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Mother's Name</label>
                                    <input type="text" class="form-control" name="mother_name"
                                        placeholder="Mother's name">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Aadhaar Number</label>
                                    <input type="text" class="form-control" name="aadhaar_no"
                                        placeholder="12 digit Aadhaar">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">PAN Number</label>
                                    <input type="text" class="form-control" name="pan_no" placeholder="PAN number">
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="form-group">
                                    <label class="form-label">Passport Number</label>
                                    <input type="text" class="form-control" name="passport_number"
                                        placeholder="Passport number">
                                </div>
                                <label class="form-label">Languages</label>
                                <select class="form-control select2" name="language[]" multiple>
                                    @foreach ($languages as $language)
                                        <option value="{{ $language->id }}">{{ $language->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label">About</label>
                                <textarea class="form-control" name="about" rows="3" placeholder="Brief description"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Job Details -->
                    <div class="step-content" id="step3">
                        <div class="form-section">
                            <h5 class="section-title">Employment Details</h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Department <span class="required">*</span></label>
                                    <select name="department" class="form-control" required>
                                        <option value="">Select Department</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Designation <span class="required">*</span></label>
                                    <select name="designation" class="form-control" required>
                                        <option value="">Select Designation</option>
                                        @foreach ($designations as $designation)
                                            <option value="{{ $designation->id }}">{{ $designation->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Reporting Head(s)</label>
                                    <select name="reporting_head[]" class="form-control select2" multiple>
                                        @foreach ($employees as $employee)
                                            <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Employment Type</label>
                                    <select name="employment_type" class="form-control">
                                        <option value="full-time">Full-Time</option>
                                        <option value="part-time">Part-Time</option>
                                        <option value="contract">Contract</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Work Type</label>
                                    <select name="type" class="form-control">
                                        <option value="office">Office</option>
                                        <option value="field" selected>Field</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Attendance Location</label>
                                    @include('client.user.partials.attendance-locations-select', ['locations' => $branches])
                                </div>

                                @include('client.user.partials.group-company-select')
                                <div class="form-group">
                                    <label class="form-label">Branch</label>
                                    <select name="company_branch" class="form-control">
                                        <option value="">-- None --</option>
                                        @foreach ($companyBranches ?? [] as $companyBranch)
                                            <option value="{{ $companyBranch->id }}">{{ $companyBranch->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Date of Joining</label>
                                    <input type="date" class="form-control" name="joining_date">
                                </div>
                                @include('client.user.partials.first-hire-date')
                                <div class="form-group">
                                    <label class="form-label">Leave Types Assigned <span class="required">*</span></label>
                                    <select name="leave_type_assigned[]" class="form-control select2" multiple required>
                                        <option value="">Select Leave Types</option>
                                        @foreach ($leave_types as $leave_type)
                                            <option value="{{ $leave_type->id }}" 
                                                {{ old('leave_type_assigned') && in_array($leave_type->id, old('leave_type_assigned')) ? 'selected' : '' }}>
                                                {{ $leave_type->name }} ({{ ucfirst($leave_type->credit_type) }}: {{ $leave_type->credit_value }})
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
                                        <option value="1">Active</option>
                                        <option value="0">Inactive</option>
                                    </select>
                                </div> --}}
                            </div>
                        </div>
                    </div>

                    <!-- Step 4: Location -->
                    <div class="step-content" id="step4">
                        <div class="form-section">
                            <h5 class="section-title">Address Information</h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Country</label>
                                    <select class="form-control" name="country" id="country">
                                        <option value="">Select Country</option>
                                        @foreach ($countries as $country)
                                            <option value="{{ $country->country_code }}">{{ $country->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">State</label>
                                    <select class="form-control" name="state" id="state">
                                        <option value="">Select State</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">City</label>
                                    <select class="form-control" name="city" id="city">
                                        <option value="">Select City</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Pin Code</label>
                                    <input type="text" class="form-control" name="pin_code"
                                        placeholder="6 digit pin code">
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Permanent Address</label>
                                <textarea class="form-control" name="permanent_address" rows="2" placeholder="Full permanent address"></textarea>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Current Address</label>
                                <textarea class="form-control" name="current_address" rows="2" placeholder="Full current address"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Step 5: Bank Details -->
                    <div class="step-content" id="step5">
                        <div class="form-section">
                            <h5 class="section-title">Bank Information</h5>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Bank Name</label>
                                    <input type="text" class="form-control" name="bank_name" placeholder="Bank name">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Account Number</label>
                                    <input type="text" class="form-control" name="account_number"
                                        placeholder="Account number">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">IFSC Code</label>
                                    <input type="text" class="form-control" name="ifsc" placeholder="IFSC code">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Branch Name</label>
                                    <input type="text" class="form-control" name="branch_name"
                                        placeholder="Branch name">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">UAN Number</label>
                                    <input type="text" class="form-control" name="uan_no" placeholder="UAN Number" value="{{ old('uan_no') }}">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">PF Number</label>
                                    <input type="text" class="form-control" name="pf_no"
                                        placeholder="PF number" value="{{ old('pf_no') }}">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">ESIC Number</label>
                                    <input type="text" class="form-control" name="esic_no" placeholder="ESIC Number" value="{{ old('esic_no') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 6: Salary Structure (same form as Payroll → Employee Payroll Structures) -->
                    <div class="step-content" id="step6">
                        <div class="form-section">
                            <h5 class="section-title">Salary Structure</h5>

                            @if ($salaryForm['enabled'] ?? false)
                                <div class="alert-info mb-3">
                                    <i class="feather-info"></i>
                                    <span>Same as Payroll → Employee Payroll Structures: pick a structure template (or components), enter the Annual CTC and save. You can also skip this and set the salary later.</span>
                                </div>

                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="skip_salary_step">
                                    <label class="form-check-label fw-semibold" for="skip_salary_step">Skip — set salary later</label>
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
                    <!-- Step 6: Documents -->
                    <div class="step-content" id="step7">
                        <div class="form-section">
                            <h5 class="section-title">Document Uploads</h5>

                            <div class="form-group">
                                <label class="form-label">Experience Letter</label>
                                <input type="file" class="file-input" name="experience_letter">
                            </div>

                            <div class="form-group">
                                <label class="form-label">10th Marksheet</label>
                                <input type="file" class="file-input" name="tenth_marksheet">
                            </div>

                            <div class="form-group">
                                <label class="form-label">12th Marksheet</label>
                                <input type="file" class="file-input" name="twelfth_marksheet">
                            </div>

                            <div class="form-group">
                                <label class="form-label">Highest Qualification</label>
                                <input type="file" class="file-input" name="highest_qualification_certificate">
                            </div>

                            <div class="alert-info mt-4">
                                <i class="feather-info"></i>
                                <span>Please review all information before final submission.</span>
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
                                <i class="feather-check"></i> Submit
                            </button>
                        </div>
                        <a href="{{ route('employee.index') }}" class="btn btn-light">
                            <i class="feather-x"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
        {{-- </div> --}}
    </div>
@endsection

@section('script-area')
    <!-- Toastr CSS and JS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <!-- Select2 CSS and JS (if not already loaded) -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        // Configure toastr
        toastr.options = {
            "closeButton": true,
            "debug": false,
            "newestOnTop": false,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "preventDuplicates": false,
            "onclick": null,
            "showDuration": "300",
            "hideDuration": "1000",
            "timeOut": "5000",
            "extendedTimeOut": "1000",
            "showEasing": "swing",
            "hideEasing": "linear",
            "showMethod": "fadeIn",
            "hideMethod": "fadeOut"
        };

        let currentStep = 1;
        const totalSteps = 7;
        let employeeId = '{{ session('employee_id') }}';
        let userId = null; // numeric id, from the step-save / load responses (step 6 needs it)
        let salaryLoadedFor = null;
        let isManualEdit = false;

        @include('client.user.partials.employee-id-check-js')
        EmployeeIdField.bind(() => userId);

        $(document).ready(function() {
            // Initialize Select2
            if ($.fn.select2) {
                $('.select2').select2({
                    placeholder: 'Select Languages',
                    allowClear: true,
                    width: '100%'
                });
            }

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

                    const fileType = file.type;
                    if (!fileType.match('image.*')) {
                        toastr.error('Only image files are allowed');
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
                        },
                        error: function() {
                            toastr.error('Error loading states');
                        }
                    });
                } else {
                    $('#state').html('<option value="">Select State</option>');
                    $('#city').html('<option value="">Select City</option>');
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
                        },
                        error: function() {
                            toastr.error('Error loading cities');
                        }
                    });
                } else {
                    $('#city').html('<option value="">Select City</option>');
                }
            });
            // ==================== STEP 6: SALARY STRUCTURE ====================
            // Same form + endpoint as Payroll → Employee Payroll Structures
            // (partials/assign-fields + assign-script, payroll-employee-structures.store).

            $('#skip_salary_step').on('change', function() {
                $('#wizardSalaryForm').toggle(!this.checked);
            });

            // ==================== STEP NAVIGATION ====================

            $('#nextBtn').click(function() {
                if (validateStep(currentStep)) {
                    saveStep(currentStep, function() {
                        if (currentStep < totalSteps) {
                            currentStep++;
                            showStep(currentStep);

                            if (currentStep === 6) {
                                prepareSalaryStep();
                            }
                        }
                    });
                }
            });

            $('#prevBtn').click(function() {
                if (currentStep > 1) {
                    // Going back from the salary step never saves it.
                    if (currentStep === 6) {
                        currentStep--;
                        showStep(currentStep);
                        return;
                    }
                    if (validateStep(currentStep)) {
                        saveStep(currentStep, function() {
                            currentStep--;
                            showStep(currentStep);
                        });
                    } else {
                        currentStep--;
                        showStep(currentStep);
                    }
                }
            });

            $('#employeeForm').submit(function(e) {
                e.preventDefault();

                if (currentStep === totalSteps) {
                    if (validateStep(currentStep)) {
                        saveStep(currentStep, function() {
                            submitForm();
                        });
                    }
                } else {
                    if (validateStep(currentStep)) {
                        saveStep(currentStep, function() {
                            toastr.info('Please complete all steps to submit the form');
                        });
                    }
                }
            });

            showStep(currentStep);

            if (employeeId) {
                loadSavedData(employeeId);
            }
        });

        // ==================== STEP DISPLAY FUNCTION ====================

        function showStep(step) {
            $('.step-content').removeClass('active');
            $(`#step${step}`).addClass('active');

            $('.step-item').removeClass('active completed');
            for (let i = 1; i <= totalSteps; i++) {
                if (i < step) {
                    $(`.step-item[data-step="${i}"]`).removeClass('active').addClass('completed');
                } else if (i === step) {
                    $(`.step-item[data-step="${i}"]`).addClass('active').removeClass('completed');
                }
            }

            $('#prevBtn').prop('disabled', step === 1);

            if (step === totalSteps) {
                $('#nextBtn').hide();
                $('#submitBtn').show();
            } else {
                $('#nextBtn').show();
                $('#submitBtn').hide();
            }

            $('#form_step').val(step);

            $('html, body').animate({
                scrollTop: $('.step-wizard').offset().top - 50
            }, 300);
        }

        // ==================== VALIDATION FUNCTIONS ====================

        function validateStep(step) {
            $(`#step${step} .is-invalid`).removeClass('is-invalid');
            $(`#step${step} .invalid-feedback`).remove();

            let isValid = true;
            const currentStepElement = $(`#step${step}`);

            // Step 1 validation
            if (step === 1) {
                // Name validation
                const name = currentStepElement.find('input[name="name"]');
                if (!name.val().trim()) {
                    showError(name, 'Name is required');
                    isValid = false;
                } else if (name.val().trim().length < 2) {
                    showError(name, 'Name must be at least 2 characters');
                    isValid = false;
                }

                // Email validation
                const email = currentStepElement.find('input[name="email"]');
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!email.val()) {
                    showError(email, 'Email is required');
                    isValid = false;
                } else if (!emailRegex.test(email.val())) {
                    showError(email, 'Please enter a valid email address');
                    isValid = false;
                }

                // Phone validation
                const phone = currentStepElement.find('input[name="contact"]');
                const phoneRegex = /^\d{10}$/;
                if (!phone.val()) {
                    showError(phone, 'Phone number is required');
                    isValid = false;
                } else if (!phoneRegex.test(phone.val())) {
                    showError(phone, 'Please enter a valid 10-digit phone number');
                    isValid = false;
                }

                // Password validation
                const password = currentStepElement.find('input[name="password"]');
                if (!password.val()) {
                    showError(password, 'Password is required');
                    isValid = false;
                } else if (password.val().length < 6) {
                    showError(password, 'Password must be at least 6 characters');
                    isValid = false;
                } else if (password.val().length > 10) {
                    showError(password, 'Password must not exceed 10 characters');
                    isValid = false;
                }

                // Confirm password validation
                const confirmPass = currentStepElement.find('input[name="password_confirmation"]');
                if (password.val() !== confirmPass.val()) {
                    showError(confirmPass, 'Passwords do not match');
                    isValid = false;
                }

                const empId = currentStepElement.find('.js-employee-id-input');
                const empIdProblem = EmployeeIdField.validate(empId);
                if (empIdProblem) {
                    showError(empId, empIdProblem);
                    isValid = false;
                }
            }

            // Step 2 validation (Personal Information is optional — only
            // validate the format of whatever was actually filled in)
            if (step === 2) {
                const dob = currentStepElement.find('input[name="dob"]');
                if (dob.val()) {
                    const selectedDate = new Date(dob.val());
                    const today = new Date();
                    if (selectedDate > today) {
                        showError(dob, 'Date of birth cannot be in the future');
                        isValid = false;
                    }
                }
            }

            // Step 3 validation
            if (step === 3) {

                // const status = currentStepElement.find('select[name="status"]');
                // if (!status.val() && status.val() !== '0') {
                //     showError(status, 'Please select status');
                //     isValid = false;
                // }
            }

            // Step 4 validation
            if (step === 4) {
                const permanentAddress = currentStepElement.find('textarea[name="permanent_address"]');
                if (!permanentAddress.val().trim()) {
                    showError(permanentAddress, 'Permanent address is required');
                    isValid = false;
                }
            }

            // Step 5 validation (optional - bank details can be partial)
            if (step === 5) {
                // Bank details are optional, but validate format if provided
                const ifsc = currentStepElement.find('input[name="ifsc"]');
                if (ifsc.val() && !/^[A-Z]{4}0[A-Z0-9]{6}$/.test(ifsc.val().toUpperCase())) {
                    showError(ifsc, 'Please enter a valid IFSC code');
                    isValid = false;
                }

                const aadhaar = currentStepElement.find('input[name="aadhaar_no"]');
                if (aadhaar.val() && !/^\d{12}$/.test(aadhaar.val())) {
                    showError(aadhaar, 'Please enter a valid 12-digit Aadhaar number');
                    isValid = false;
                }

                const pan = currentStepElement.find('input[name="pan_no"]');
                if (pan.val() && !/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/.test(pan.val().toUpperCase())) {
                    showError(pan, 'Please enter a valid PAN number');
                    isValid = false;
                }
            }


            // Show error summary if validation fails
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

        // ==================== STEP 6: SALARY STRUCTURE ====================

        // Arriving on step 6: if this employee already has a salary (wizard
        // resumed), show it the way Payroll → Employee Payroll Structures does.
        function prepareSalaryStep() {
            if (!window.PayrollAssignForm || !$('#payrollAssignFields').length || !userId || salaryLoadedFor === userId) {
                return;
            }
            salaryLoadedFor = userId;
            PayrollAssignForm.load(userId, function(d) {
                if (d.current) {
                    $('#wizardSalaryNotice').removeClass('d-none').html(
                        '<i class="feather-info me-1"></i> This employee already has a salary structure effective ' +
                        d.current.effective_from_display + ' (CTC ₹' + Number(d.current.ctc).toLocaleString('en-IN', {minimumFractionDigits: 2}) + '). ' +
                        'Saving again replaces it for that date, or adds a new version for a new date.'
                    );
                }
            });
        }

        // Saved through payroll-employee-structures.store, exactly like the
        // Assign drawer (approval workflow, arrears and revision log included).
        function saveSalaryStep(callback) {
            if (!window.PayrollAssignForm || !$('#payrollAssignFields').length || $('#skip_salary_step').is(':checked')) {
                if (callback) callback();
                return;
            }
            if (!userId) {
                toastr.error('Save the earlier steps first.');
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

            if (nextBtn.is(':visible')) {
                nextBtn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled', true);
            } else {
                submitBtn.html('<span class="spinner-border spinner-border-sm me-2"></span>Saving...').prop('disabled',
                    true);
            }

            const formData = new FormData($('#employeeForm')[0]);
            formData.append('step', step);
            formData.append('_token', '{{ csrf_token() }}');

            if (employeeId) {
                formData.append('employee_id', employeeId);
            }

            $.ajax({
                url: "{{ route('employee.save.step') }}",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (nextBtn.is(':visible')) {
                        nextBtn.html(originalText).prop('disabled', false);
                    } else {
                        submitBtn.html(originalText).prop('disabled', false);
                    }

                    if (response.success) {
                        if (response.employee_id) {
                            employeeId = response.employee_id;
                            $('#employee_id').val(employeeId);
                            EmployeeIdField.setSaved($('.js-employee-id-input'), employeeId);
                        }
                        if (response.user_id) {
                            userId = response.user_id;
                        }

                        toastr.success(response.message || `Step ${step} saved successfully`);

                        if (callback) callback();
                    }
                },
                error: function(xhr) {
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
                        let errorMessage = '';
                        $.each(errors, function(field, messages) {
                            errorMessage += messages[0] + '\n';

                            // Find the input field and show error
                            const input = $(`[name="${field}"]`);
                            if (input.length) {
                                input.addClass('is-invalid');
                                if (!input.next('.invalid-feedback').length) {
                                    input.after(`<div class="invalid-feedback">${messages[0]}</div>`);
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

        function loadSavedData(employeeId) {
            $.ajax({
                url: "{{ route('employee.load.data') }}",
                type: "GET",
                data: {
                    employee_id: employeeId
                },
                success: function(response) {
                    if (response.data) {
                        populateFormData(response.data);

                        if (response.last_step) {
                            currentStep = response.last_step;
                            showStep(currentStep);
                        }
                        if (currentStep === 6) {
                            prepareSalaryStep();
                        }

                        toastr.info('Loaded previously saved data');
                    }
                },
                error: function() {
                    console.log('No saved data found');
                }
            });
        }

        function populateFormData(data) {
            // Populate step 1
            if (data.user) {
                $('input[name="name"]').val(data.user.name);
                $('input[name="email"]').val(data.user.email);
                $('input[name="contact"]').val(data.user.contact);
                $('select[name="role"]').val(data.user.role);
                EmployeeIdField.setSaved($('.js-employee-id-input'), data.user.employee_id); // resumed draft
            }

            // Populate step 2
            if (data.basic) {
                $('input[name="personal_email"]').val(data.basic.personal_email);
                $('input[name="alternate_phone"]').val(data.basic.alternate_phone);
                $('select[name="gender"]').val(data.basic.gender);
                $('input[name="dob"]').val(data.basic.dob);
                $('input[name="blood_group"]').val(data.basic.blood_group);
                $('select[name="marital_status"]').val(data.basic.marital_status);
                $('input[name="father_name"]').val(data.basic.father_name);
                $('input[name="mother_name"]').val(data.basic.mother_name);

                if (data.basic.language) {
                    try {
                        const languages = JSON.parse(data.basic.language);
                        $('select[name="language[]"]').val(languages).trigger('change');
                    } catch (e) {
                        console.log('Error parsing languages');
                    }
                }

                $('textarea[name="about"]').val(data.basic.about);

                if (data.basic.profile_image) {
                    $('#profileImagePreview').attr('src', data.profile_image_url || ('/' + data.basic.profile_image));
                }
            }

            // Populate step 3
            if (data.job) {
                $('select[name="department"]').val(data.job.department);
                $('select[name="designation"]').val(data.job.designation);
                $('select[name="reporting_head[]"]').val(data.job.reporting_head_ids || []).trigger('change');
                $('select[name="employment_type"]').val(data.job.employment_type);
                $('select[name="type"]').val(data.job.type);
                AttendanceLocationsField.set($('.js-attendance-locations'), data.job.attendance_locations);
                $('select[name="company_branch"]').val(data.job.branch_id || '');
                if (data.job.group_company) $('select[name="group_company"]').val(data.job.group_company);
                $('input[name="joining_date"]').val(data.job.joining_date);
                $('input[name="first_hire_date"]').val(data.job.first_hire_date);
                // $('select[name="status"]').val(data.job.status);
            }

            // Populate step 4
            if (data.location) {
                $('select[name="country"]').val(data.location.country);

                if (data.location.country) {
                    $.ajax({
                        url: "{{ route('get.states') }}",
                        type: "GET",
                        data: {
                            country_code: data.location.country
                        },
                        async: false,
                        success: function(states) {
                            $('#state').html('<option value="">Select State</option>');
                            $.each(states, function(key, state) {
                                $('#state').append('<option value="' + state.state_code + '">' + state
                                    .name + '</option>');
                            });
                            $('#state').val(data.location.state);

                            if (data.location.state) {
                                $.ajax({
                                    url: "{{ route('get.cities') }}",
                                    type: "GET",
                                    data: {
                                        state_code: data.location.state
                                    },
                                    async: false,
                                    success: function(cities) {
                                        $('#city').html('<option value="">Select City</option>');
                                        $.each(cities, function(key, city) {
                                            $('#city').append('<option value="' + city
                                                .city_code + '">' + city.name +
                                                '</option>');
                                        });
                                        $('#city').val(data.location.city);
                                    }
                                });
                            }
                        }
                    });
                }

                $('textarea[name="permanent_address"]').val(data.location.permanent_address);
                $('textarea[name="current_address"]').val(data.location.address || data.location.current_address);
                $('input[name="pin_code"]').val(data.location.pincode || data.location.pin_code);
            }

            // Populate step 5
            if (data.bank) {
                $('input[name="bank_name"]').val(data.bank.bank_name);
                $('input[name="account_number"]').val(data.bank.account_number);
                $('input[name="ifsc"]').val(data.bank.ifsc);
                $('input[name="branch_name"]').val(data.bank.branch_name);
            }

            // Step 6 (salary) saves by the numeric user id.
            if (data.user_id) {
                userId = data.user_id;
            }
        }

        function submitForm() {
            $('#submitBtn').html('<span class="spinner-border spinner-border-sm me-2"></span>Submitting...').prop(
                'disabled', true);

            const formData = new FormData($('#employeeForm')[0]);
            formData.append('_token', '{{ csrf_token() }}');

            $.ajax({
                url: "{{ route('employee.complete.store') }}",
                type: "POST",
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        toastr.success('Employee created successfully!');

                        setTimeout(function() {
                            window.location.href = "{{ route('employee.index') }}";
                        }, 1500);
                    } else {
                        $('#submitBtn').html('<i class="feather-check"></i> Submit').prop('disabled', false);
                        toastr.error(response.message || 'Error completing registration');
                    }
                },
                error: function(xhr) {
                    $('#submitBtn').html('<i class="feather-check"></i> Submit').prop('disabled', false);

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
    </script>
    @if ($salaryForm['enabled'] ?? false)
        {{-- Step 6: shared salary form behaviour (window.PayrollAssignForm) --}}
        @include('client.payroll.employee-structures.partials.assign-script', ['structures' => $salaryForm['structures']])
    @endif
@endsection
