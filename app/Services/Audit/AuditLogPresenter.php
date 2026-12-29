<?php

namespace App\Services\Audit;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Audit log Phase 3 — turns AuditLogQuery rows into what people read:
 *   module "Employee · Job", event "Updated", by "Ritik (HR)" / "Super Admin (as Ritik)" / "System",
 *   summary "Work Type: Office → Field (+3 more)", and the full before → after list.
 *
 * Id fields (department, branch, reporting head, shift …) are shown by name — looked
 * up once per page for all rows. Values were already masked / hidden when written.
 */
class AuditLogPresenter
{
    public const MODULE_LABELS = [
        'employee' => 'Employee', 'employee_job' => 'Employee · Job', 'employee_personal' => 'Employee · Personal',
        'employee_bank' => 'Employee · Bank', 'employee_address' => 'Employee · Address', 'company_settings' => 'Company Policies',
        'auth' => 'Login & security', 'attendance' => 'Attendance', 'shift' => 'Shift', 'payroll' => 'Payroll',
        'overtime_request' => 'Overtime', 'expenses' => 'Expenses', 'requests' => 'Requests (WFH / Travel)',
        'branch' => 'Branch', 'company' => 'Group Company', 'biometric_device' => 'Biometric Terminal', 'tenant' => 'Company (Super Admin)',
        'impersonation' => 'Super Admin login-as', 'activity' => 'Activity', 'audit_log' => 'Audit Log',
    ];

    private const ACTIVITY_VERBS = ['view' => 'Viewed', 'export' => 'Exported', 'download' => 'Downloaded', 'print' => 'Printed'];

    public const CHANNEL_LABELS = ['web' => 'Web', 'api' => 'Mobile app', 'console' => 'System job', 'import' => 'Import'];

    /** "table.field" or "field" => label. */
    private const FIELD_LABELS = [
        'user_job_details.type' => 'Work Type', 'attendance_type' => 'Attendance Method', 'face_register' => 'Face Register',
        'location_tracking_enabled' => 'Field Tracking', 'reporting_head' => 'Reporting Head', 'reporting_heads' => 'Reporting Heads',
        'office_branch' => 'Attendance Location', 'attendance_locations' => 'Attendance Locations', 'branch_id' => 'Branch', 'company_id' => 'Company', 'from_company_id' => 'From Company', 'to_company_id' => 'To Company', 'effective_date' => 'Transfer Date', 'first_hire_date' => 'First Hire Date', 'employee_id' => 'Employee ID', 'contact' => 'Mobile',
        'dob' => 'Date of Birth', 'ifsc' => 'IFSC', 'uan_no' => 'UAN', 'pf_no' => 'PF No.', 'esic_no' => 'ESIC No.', 'esi_no' => 'ESI No.',
        'pan_no' => 'PAN', 'aadhaar_no' => 'Aadhaar', 'gstnumber' => 'GST Number', 'pannumber' => 'PAN',
        'tan_number' => 'TAN', 'pf_number' => 'PF Number', 'esi_number' => 'ESI Number', 'pt_number' => 'PT Number', 'lin_number' => 'LIN', 'role_id' => 'Role', 'shift_date' => 'Shift Date', 'project_head' => 'Project Head',
        'approved_by' => 'Approved By', 'created_by' => 'Created By', 'user_id' => 'Employee', 'default_shift_id' => 'Default Shift',
        'leave_type_id' => 'Leave Type', 'salary' => 'Gross Salary', 'status' => 'Status',
    ];

    /** field => table whose `name` to show. */
    private const REFS = [
        'department' => 'departments', 'department_id' => 'departments', 'designation' => 'designations', 'designation_id' => 'designations',
        'branch_id' => 'company_branches', 'company_id' => 'companies', 'from_company_id' => 'companies', 'to_company_id' => 'companies', 'office_branch' => 'attendance_locations', 'attendance_locations' => 'attendance_locations', 'reporting_head' => 'users', 'reporting_heads' => 'users',
        'approved_by' => 'users', 'created_by' => 'users', 'project_head' => 'users', 'group_lead_id' => 'users', 'user_id' => 'users',
        'shift_id' => 'shifts', 'default_shift_id' => 'shifts', 'leave_type_id' => 'leave_types',
    ];

    /** @var array<string, array<int, string>> */
    private array $names = [];

    /**
     * @param  iterable<object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public function present(iterable $rows, int $tenantId): Collection
    {
        $rows = collect($rows)->map(function ($r) {
            $r->old = $this->decode($r->old_values);
            $r->new = $this->decode($r->new_values);

            return $r;
        });
        $this->loadNames($rows, $tenantId);

        return $rows->map(fn ($r) => $this->row($r))->values();
    }

    /** @return array<string, mixed> */
    private function row(object $r): array
    {
        $module = Str::before((string) $r->action, '.');
        $eventKey = Str::afterLast((string) $r->action, '.');
        $isCrud = in_array($eventKey, ['created', 'updated', 'deleted', 'restored'], true);
        $changes = $this->changes($r, $eventKey);

        return [
            'src' => $r->src,
            'id' => (int) $r->id,
            'at' => Carbon::parse($r->created_at),
            'module' => $module,
            'module_label' => self::MODULE_LABELS[$module] ?? Str::headline($module),
            'event' => $isCrud ? $eventKey : 'other',
            'event_label' => $isCrud ? ucfirst($eventKey) : (self::ACTIVITY_VERBS[$eventKey] ?? Str::headline($eventKey)),
            'actor' => $this->actor($r),
            'subject' => $r->subject_name ? $r->subject_name.($r->subject_code ? ' ('.$r->subject_code.')' : '') : null,
            'subject_user_id' => $r->subject_user_id ? (int) $r->subject_user_id : null,
            'record' => trim(Str::headline((string) $r->entity_type).($r->entity_id ? ' #'.$r->entity_id : '')),
            'summary' => $this->summary($r, $eventKey, $isCrud, $changes),
            'changes' => $changes,
            'reason' => $r->reason,
            'channel' => self::CHANNEL_LABELS[$r->channel] ?? ($r->channel ? Str::headline((string) $r->channel) : '—'),
            'ip' => $r->ip,
            'batch_id' => $r->batch_id,
        ];
    }

    /** @return list<array{field:string, label:string, old:string, new:string}> */
    private function changes(object $r, string $event): array
    {
        $old = is_array($r->old) ? $r->old : [];
        $new = is_array($r->new) ? $r->new : [];
        $out = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            $o = $old[$key] ?? null;
            $n = $new[$key] ?? null;
            if ($event === 'updated' || $r->src !== 'change') {
                if ($this->format($key, $o) === $this->format($key, $n) && array_key_exists($key, $old) && array_key_exists($key, $new)) {
                    continue; // unchanged context (e.g. shift_date on a shift change)
                }
            }
            $out[] = [
                'field' => (string) $key,
                'label' => $this->label((string) $r->entity_type, (string) $key),
                'old' => array_key_exists($key, $old) ? $this->format($key, $o) : '—',
                'new' => array_key_exists($key, $new) ? $this->format($key, $n) : '—',
            ];
        }

        return $out;
    }

    private function summary(object $r, string $event, bool $isCrud, array $changes): string
    {
        $name = $this->recordName($r);
        if ($r->src === 'activity') {
            $page = $r->entity_type ? Str::headline(str_replace(['.', '-'], ' ', (string) $r->entity_type)) : (string) $r->reason;

            return (self::ACTIVITY_VERBS[$event] ?? Str::headline($event)).' · '.$page.($changes ? ' ('.count($changes).' filter(s))' : '');
        }
        if ($r->src === 'shift') {
            $date = is_array($r->new) && isset($r->new['shift_date']) ? Carbon::parse($r->new['shift_date'])->format('d M') : '';
            $c = collect($changes)->firstWhere('field', 'shift');

            return trim('Shift '.$date.': '.($c ? $c['old'].' → '.$c['new'] : 'unchanged'));
        }
        if ($event === 'created' || $event === 'deleted' || $event === 'restored') {
            return ucfirst($event).($name ? ' "'.$name.'"' : '').($event === 'created' && count($changes) ? ' · '.count($changes).' field(s)' : '');
        }
        if ($changes) {
            $first = $changes[0];
            $more = count($changes) - 1;

            return $first['label'].': '.Str::limit($first['old'], 40).' → '.Str::limit($first['new'], 40).($more > 0 ? " (+{$more} more)" : '');
        }

        return $isCrud ? ucfirst($event) : Str::headline(str_replace('.', ' ', (string) $r->action));
    }

    private function recordName(object $r): ?string
    {
        foreach ([$r->new, $r->old] as $values) {
            if (is_array($values)) {
                foreach (['name', 'title', 'task_code', 'loan_number', 'company_name'] as $k) {
                    if (! empty($values[$k]) && is_scalar($values[$k])) {
                        return Str::limit((string) $values[$k], 60);
                    }
                }
            }
        }

        return null;
    }

    private function actor(object $r): string
    {
        $who = $r->actor_name ? $r->actor_name.($r->actor_role ? ' ('.ucfirst((string) $r->actor_role).')' : '') : null;

        return match ($r->actor_type) {
            'super_admin_impersonating' => 'Super Admin'.($r->actor_name ? ' (as '.$r->actor_name.')' : ''),
            'super_admin' => 'Super Admin',
            'system' => $who ?? 'System',
            default => $who ?? 'System',
        };
    }

    private function label(string $table, string $key): string
    {
        return self::FIELD_LABELS[$table.'.'.$key] ?? self::FIELD_LABELS[$key]
            ?? Str::headline(preg_replace('/_id$/', '', $key) ?: $key);
    }

    private function format(string $key, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if (isset(self::REFS[$key])) {
            $ids = is_array($value) ? $value : [$value];
            $names = array_map(fn ($id) => is_numeric($id) ? ($this->names[self::REFS[$key]][(int) $id] ?? '#'.$id) : (string) $id, $ids);

            return implode(', ', $names);
        }
        if (is_bool($value) || preg_match('/^(is_|allow_|must_|has_)|_enabled$|^face_register$/', $key)) {
            if (in_array($value, [true, 1, '1', false, 0, '0'], true)) {
                return in_array($value, [true, 1, '1'], true) ? 'Yes' : 'No';
            }
        }
        if (is_array($value)) {
            return Str::limit((string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 300);
        }
        $s = (string) $value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}( 00:00:00)?$/', $s)) {
            return Carbon::parse($s)->format('d M Y');
        }
        if (in_array($key, ['type', 'status', 'attendance_type', 'priority', 'employment_type'], true) && ! is_numeric($s)) {
            return Str::headline($s);
        }

        return Str::limit($s, 300);
    }

    /** One query per lookup table for every id on the page. */
    private function loadNames(Collection $rows, int $tenantId): void
    {
        $want = [];
        foreach ($rows as $r) {
            foreach ([$r->old, $r->new] as $values) {
                if (! is_array($values)) {
                    continue;
                }
                foreach ($values as $key => $v) {
                    if (isset(self::REFS[$key])) {
                        foreach ((array) $v as $id) {
                            if (is_numeric($id)) {
                                $want[self::REFS[$key]][] = (int) $id;
                            }
                        }
                    }
                }
            }
        }
        foreach ($want as $table => $ids) {
            $this->names[$table] = DB::table($table)->where('tenant_id', $tenantId)->whereIn('id', array_unique($ids))
                ->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        }
    }

    private function decode(?string $json): mixed
    {
        if ($json === null || $json === '') {
            return null;
        }
        $v = json_decode($json, true);

        return json_last_error() === JSON_ERROR_NONE ? $v : $json;
    }
}
