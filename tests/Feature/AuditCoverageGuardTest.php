<?php

namespace Tests\Feature;

use App\Traits\Auditable;
use Tests\TestCase;

/**
 * Audit log Phase 5 — keeps the change history complete as the code grows.
 *
 *  1. Every model in AUDITED keeps `use Auditable;` and is named in docs/modules.md
 *     ("Audit log — change history").
 *  2. Mass writes on those tables (`Model::where()->update()`, `DB::table('x')->update()`,
 *     ->delete(), increment …) fire NO model events, so they never reach the audit log.
 *     They may only shrink: each file's count is pinned below. A new one must either
 *     become a model save (`->first()?->update()`, loop + `$m->update()`) or call
 *     AuditLogger::record() itself — then add / raise its line here after review.
 */
class AuditCoverageGuardTest extends TestCase
{
    /** Model => table. Same list as docs/modules.md → "Audit log — change history". */
    private const AUDITED = [
        'User' => 'users', 'UserBasicDetail' => 'user_basic_details', 'UserJobDetail' => 'user_job_details',
        'UserBankDetail' => 'user_bank_details', 'UserLocation' => 'user_locations',
        'Shift' => 'shifts', 'Holiday' => 'holidays', 'LeaveType' => 'leave_types', 'Department' => 'departments',
        'Designation' => 'designations', 'CompanyBranch' => 'company_branches', 'Company' => 'companies',
        'AttendancePolicy' => 'attendance_policies', 'Tenant' => 'tenants', 'LoanCategory' => 'loan_categories',
        'RequestType' => 'request_types', 'PerformancePolicy' => 'performance_policies', 'BiometricDevice' => 'biometric_devices',
        'Task' => 'tasks', 'Project' => 'projects', 'Meeting' => 'meetings', 'JobOpening' => 'job_openings',
        'Candidate' => 'candidates', 'JobApplication' => 'job_applications', 'Interview' => 'interviews',
        'JobOffer' => 'job_offers', 'Announcement' => 'announcements', 'Loan' => 'loans', 'OvertimeRequest' => 'overtime_requests',
        'FinanceMember' => 'finance_members',
    ];

    /**
     * file => mass writes on audited tables (2026-12-09). Why each is acceptable:
     *  - CheckProjectDeadlines / TaskDeadlineReminders: deadline_reminder_sent_at bookkeeping (excluded from audit anyway)
     *  - RbacSyncRoles: role sync command; TenantPurge: deleting a whole company
     *  - ProjectController: detaches tasks when their project is deleted (project.deleted is logged)
     *  - AttendancePolicyWriter: later policy versions — logs attendance_policy.later_versions_updated
     *  - OvertimeApprovalService: bulk approve — logs overtime_request.bulk_approved per request
     *  - CompOffService: pending OT rejected when taken as comp-off (comp_off.approved is logged)
     *  - OffboardingService: leaving_date on exit (offboarding actions are logged)
     */
    private const MASS_WRITE_BASELINE = [
        'app/Console/Commands/CheckProjectDeadlines.php' => 2,
        'app/Console/Commands/RbacSyncRoles.php' => 1,
        'app/Console/Commands/TaskDeadlineReminders.php' => 1,
        'app/Console/Commands/TenantPurge.php' => 2,
        'app/Http/Controllers/Project/ProjectController.php' => 1,
        'app/Services/Attendance/AttendancePolicyWriter.php' => 1,
        'app/Services/Attendance/OvertimeApprovalService.php' => 1,
        'app/Services/Leave/CompOffService.php' => 1,
        'app/Services/Offboarding/OffboardingService.php' => 1,
    ];

    public function test_audited_models_keep_the_trait_and_are_documented(): void
    {
        $docs = (string) file_get_contents(base_path('docs/modules.md'));
        $missingTrait = [];
        $missingDocs = [];
        foreach (array_keys(self::AUDITED) as $model) {
            $class = 'App\\Models\\'.$model;
            if (! in_array(Auditable::class, class_uses_recursive($class), true)) {
                $missingTrait[] = $class;
            }
            if (! str_contains($docs, '`'.$model.'`')) {
                $missingDocs[] = $model;
            }
        }

        $this->assertSame([], $missingTrait, 'These models lost `use \App\Traits\Auditable;` — their changes are no longer in the audit log');
        $this->assertSame([], $missingDocs, 'Name these models in docs/modules.md → "Audit log — change history"');
    }

    public function test_mass_writes_on_audited_tables_only_shrink(): void
    {
        $models = implode('|', array_keys(self::AUDITED));
        $tables = implode('|', self::AUDITED);
        $re = '/(?:\b(?:'.$models.')::(?:where\w*|withoutGlobalScopes|withTrashed|query)\(|DB::table\(\'(?:'.$tables.')\'\))'
            .'(?:(?!->(?:first|firstOrFail|get|find|findOrFail|each|cursor|chunk)\b)[^;]){0,400}?'
            .'->(?:update|delete|increment|decrement|forceDelete|upsert|updateOrInsert)\(/s';

        $over = [];
        $stale = [];
        $seen = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $rel = 'app/'.str_replace('\\', '/', substr($file->getPathname(), strlen(app_path()) + 1));
            $n = preg_match_all($re, (string) file_get_contents($file->getPathname()));
            $allowed = self::MASS_WRITE_BASELINE[$rel] ?? 0;
            if ($n > $allowed) {
                $over[] = "{$rel}: {$n} (allowed {$allowed})";
            } elseif ($n < $allowed) {
                $stale[] = "'{$rel}' => {$n},";
            }
            $seen[$rel] = true;
        }
        foreach (array_keys(self::MASS_WRITE_BASELINE) as $rel) {
            if (! isset($seen[$rel])) {
                $stale[] = "'{$rel}' => 0, (file gone — remove the line)";
            }
        }

        $this->assertSame([], $over, "Mass update / delete on an audited table skips the audit log — save through the model or call AuditLogger::record():\n  ".implode("\n  ", $over));
        $this->assertSame([], $stale, "Fewer mass writes than recorded — lower the baseline in AuditCoverageGuardTest:\n  ".implode("\n  ", $stale));
    }
}
