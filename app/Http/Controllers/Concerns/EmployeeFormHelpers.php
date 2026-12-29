<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\User\BulkUpdateEmployeesRequest;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Models\UserBasicDetail;
use App\Services\Attendance\EmployeeAttendanceLocations;
use App\Services\Company\CompanyTransfers;
use App\Services\Company\EmployeeCompany;
use App\Services\Payroll\PayrollStructureAssignmentService;
use App\Services\User\EmployeeReportingHeads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shared by the Add / Edit Employee wizards: file uploads, job location input,
 * reporting heads, documents, the dynamic salary structure from the wizard.
 * Moved out of UserController unchanged (code-quality plan, Phase 4).
 */
trait EmployeeFormHelpers
{
    /**
     * Handle file uploads. Documents (experience letter, marksheets, etc.)
     * are handled separately by saveEmployeeDocuments() since an employee
     * can now have any number of them — see docs/modules.md.
     */
    private function handleFileUploads($request, $employeeId)
    {
        $filePaths = [];

        if ($request->hasFile('profile_photo')) {
            // Replace: the new photo is stored first, the old one removed after commit.
            $oldPhoto = $employeeId
                ? UserBasicDetail::whereHas('user', fn ($q) => $q->where('employee_id', $employeeId))->value('profile_image')
                : null;

            $filePaths['profile_photo'] = file_storage()
                ->replace($oldPhoto, $request->file('profile_photo'), 'profile_photo')
                ->path;
        }

        return $filePaths;
    }

    /**
     * Attendance Location (`branch`, one id or a list, first = primary) and
     * Work Type are optional. Nothing chosen (or legacy "0") = any location.
     */
    private function normalizeJobLocationInput(Request $request): void
    {
        $request->merge(['branch' => EmployeeAttendanceLocations::fromInput($request->input('branch'))]);
        if ($request->input('type') === '') {
            $request->merge(['type' => null]);
        }
    }

    private function jobLocationRules(): array
    {
        return [
            'type' => 'nullable|in:office,field',
            ...EmployeeAttendanceLocations::rules((int) auth()->user()->tenant_id),
        ];
    }

    /**
     * Group Companies: the chosen company (when it changes) and the first hire date as job columns.
     * Nothing when the feature is off or for others than admin / HR. An inactive company is only accepted
     * when the employee is already in it. For an existing employee a new company is a transfer: its date
     * is checked here and saveGroupCompany() saves it.
     *
     * @return array{company_id?: int, first_hire_date?: string|null}
     */
    private function groupCompanyInput(Request $request, User $user, bool $existing = false): array
    {
        $companies = app(EmployeeCompany::class);
        if (! $companies->enabled() || ! in_array(auth()->user()->role, ['admin', 'hr'], true)) {
            return [];
        }
        $columns = $request->has('first_hire_date') ? $request->validate(
            ['first_hire_date' => ['nullable', 'date', 'after:1950-01-01', 'before_or_equal:today', ...($request->filled('joining_date') ? ['before_or_equal:joining_date'] : [])]],
            ['first_hire_date.before_or_equal' => 'The first hire date cannot be after the joining date or today.']
        ) : [];
        if (! $request->filled('group_company')) {
            return $columns;
        }
        $now = $companies->idOf(data_get($user, 'jobDetails.company_id'));
        $id = (int) $request->validate(
            ['group_company' => ['integer', Rule::in([...$companies->choices()->keys(), $now])]],
            ['group_company.in' => 'Choose an active company from the list.']
        )['group_company'];

        if ($id === $now) {
            return $columns;
        }
        if ($existing) {
            $transfer = $request->validate(BulkUpdateEmployeesRequest::transferRules(), BulkUpdateEmployeesRequest::transferMessages());
            if ($problem = app(CompanyTransfers::class)->problem($user, $id, $transfer['transfer_date'] ?? null)) {
                throw ValidationException::withMessages(['transfer_date' => $problem]);
            }
        }

        return $columns + ['company_id' => $id];
    }

    /**
     * Saves the transfer of an existing employee; returns the job columns that are left to save.
     *
     * @param  array{company_id?: int, first_hire_date?: string|null}  $columns  from groupCompanyInput()
     * @return array{first_hire_date?: string|null}
     */
    private function saveGroupCompany(Request $request, User $user, array $columns): array
    {
        if (isset($columns['company_id'])) {
            app(CompanyTransfers::class)->move($user, $columns['company_id'], $request->input('transfer_date'), $request->input('transfer_reason'), (int) auth()->id());
            $user->unsetRelation('jobDetails'); // may just have been made: read again when needed
            unset($columns['company_id']);
        }

        return $columns;
    }

    /** @param array<string, mixed> $validated with the optional `leave_type_assigned` ids */
    private function leaveTypesJson(array $validated): ?string
    {
        $ids = $validated['leave_type_assigned'] ?? null;

        return is_array($ids) ? (string) json_encode(array_values(array_map('intval', array_filter($ids)))) : null;
    }

    /**
     * Save the reporting heads (first = primary) and return the primary id for
     * user_job_details.reporting_head.
     */
    private function syncReportingHeads(User $user, array $reportingHeadIds): ?int
    {
        return app(EmployeeReportingHeads::class)->sync($user, $reportingHeadIds);
    }

    /**
     * Persist the employee's dynamic document list. $rows is the validated
     * `documents` array (each row: optional id, document_type,
     * document_type_other, document_name, optional file). Mirrors the
     * wizard's existing "this step's payload is the full authoritative
     * state" pattern — any previously-uploaded document not represented by
     * a row in $rows is removed.
     */
    private function saveEmployeeDocuments(User $user, array $rows): void
    {
        $keptIds = [];

        foreach ($rows as $row) {
            $file = $row['file'] ?? null;
            $existingId = $row['id'] ?? null;

            if ($existingId) {
                $document = EmployeeDocument::where('user_id', $user->id)->find($existingId);
                if (! $document) {
                    continue;
                }
            } elseif ($file) {
                $document = new EmployeeDocument(['user_id' => $user->id]);
            } else {
                // New row with no file attached — nothing to store.
                continue;
            }

            $document->document_type = $row['document_type'];
            $document->document_type_other = $row['document_type'] === EmployeeDocument::TYPE_OTHER
                ? ($row['document_type_other'] ?? null)
                : null;
            $document->document_name = $row['document_name'] ?? null;

            if ($file) {
                $stored = file_storage()->replace($document->file_path, $file, 'employee_document', [
                    'tenant' => $user->tenant_id,
                    'user' => $user->id,
                ]);
                $document->file_path = $stored->path;
                $document->original_filename = $stored->originalName;
                $document->mime_type = $stored->mimeType;
                $document->file_size = $stored->size;
            }

            $document->tenant_id = $document->tenant_id ?? $user->tenant_id;
            $document->uploaded_by = auth()->id();
            $document->user_id = $user->id;
            $document->save();

            $keptIds[] = $document->id;
        }

        EmployeeDocument::where('user_id', $user->id)
            ->whereNotIn('id', $keptIds)
            ->get()
            ->each(function (EmployeeDocument $document) {
                file_storage()->deleteAfterCommit($document->file_path, 'employee_document');
                $document->delete();
            });
    }

    /**
     * Shared validation rules for the dynamic documents array, used by
     * every entry point that saves documents (wizard step 7, full update).
     */
    private function documentRows(Request $request): array
    {
        $validTypes = implode(',', array_keys(EmployeeDocument::$documentTypes));

        $validated = $request->validate([
            'documents' => 'nullable|array',
            'documents.*.id' => 'nullable|integer',
            'documents.*.document_type' => 'required_with:documents|string|in:'.$validTypes,
            'documents.*.document_type_other' => 'nullable|required_if:documents.*.document_type,other|string|max:100',
            'documents.*.document_name' => 'nullable|string|max:150',
            'documents.*.file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
        ]);

        return $validated['documents'] ?? [];
    }

    /**
     * Payroll rebuild — Phase 9. Once a tenant is on the dynamic engine, the
     * wizard/profile payroll step must stop writing into the legacy
     * user_payrolls table — that write was the one remaining bypass of the
     * per-tenant cutover flag, since it happened outside
     * UserPayrollController entirely. Creates/revises a real
     * PayrollEmployeeStructure instead, using the same flat wizard fields
     * mapped onto the tenant's own component catalog.
     *
     * @param  string  $defaultRevisionType  used only when the employee doesn't
     *                                       already have a current dynamic structure at a different date than
     *                                       the one submitted here — otherwise 'initial' (no prior structure) or
     *                                       an in-place update (identical effective date resubmitted) takes over.
     */
    /**
     * Data for the wizard's salary step (step 6). It renders the same
     * "Assign Dynamic Payroll Structure" form as Payroll → Employee Payroll
     * Structures and saves to the same endpoint (payroll-employee-structures.store),
     * so it is only offered when that endpoint would accept the user: payroll
     * feature on + payroll view/edit permission. Otherwise the step only
     * explains where the salary is set and can be skipped.
     *
     * @return array{enabled: bool, structures: \Illuminate\Support\Collection, components: \Illuminate\Support\Collection}
     */
    private function salaryStepData(): array
    {
        $rbac = app(\App\Services\RbacService::class);
        $enabled = app(\App\Services\FeatureService::class)->enabledForCurrentTenant('payroll')
            && $rbac->currentCan('payroll', 'view')
            && $rbac->currentCan('payroll', 'edit');

        return ['enabled' => $enabled] + ($enabled
            ? app(PayrollStructureAssignmentService::class)->assignFormData()
            : ['structures' => collect(), 'components' => collect()]);
    }

    private function assignDynamicStructureFromWizardValues(int $tenantId, User $user, array $validated, string $defaultRevisionType, string $reason): void
    {
        $service = app(PayrollStructureAssignmentService::class);
        $components = $service->componentsFromFlatValues($tenantId, $validated);
        $effectiveFrom = $validated['salary_effective_date'] ?? now()->toDateString();
        $ctc = (float) $validated['annual_ctc'];

        $existingForDate = $service->findForExactDate($tenantId, $user->id, $effectiveFrom);

        if ($existingForDate) {
            // Same date resubmitted — update the snapshot in place rather
            // than colliding with the (tenant_id, user_id, effective_from)
            // unique constraint or creating a duplicate revision.
            $service->updateComponentsInPlace($existingForDate, $components, $ctc);

            Log::info('Dynamic payroll structure updated in place for employee: '.$user->employee_id);

            return;
        }

        $hasCurrentStructure = \App\Models\PayrollEmployeeStructure::forUser($user->id)->current()->exists();

        $structure = $service->assign($tenantId, $components, [
            'user_id' => $user->id,
            'ctc' => $ctc,
            'effective_from' => $effectiveFrom,
            'revision_type' => $hasCurrentStructure ? $defaultRevisionType : 'initial',
            'revision_reason' => $reason,
            'created_by' => auth()->id(),
            'source' => 'manual',
            'payroll_structure_id' => $validated['payroll_structure_id'] ?? null,
        ]);

        Log::info('Dynamic payroll structure '.$structure->status.' for employee: '.$user->employee_id);
    }
}
