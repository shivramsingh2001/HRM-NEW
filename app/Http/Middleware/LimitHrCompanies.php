<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Company\CompanyAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For an HR user limited to some group companies (App\Services\Company\CompanyAccess) only:
 *  - an employee of another company named in the address or the form is refused, also where the
 *    code behind it reads the tables directly;
 *  - settings that apply to every company can be looked at but not changed.
 */
class LimitHrCompanies
{
    /** Fields that always hold employee ids. */
    private const FIELDS = ['user_id', 'user_ids', 'userId', 'userIds', 'employee_ids', 'employee', 'employees', 'selected_employees', 'on_behalf_user_id'];

    /** Working together across companies stays possible: people here are participants, not employee records. */
    private const SHARED = ['tasks*', 'projects*', 'meetings*', 'broadcast*', 'announcement*', 'recruitment*', 'job-openings*', 'notifications*',
        'api/manager/tasks*', 'api/manager/projects*', 'api/tasks*', 'api/projects*', 'api/meetings*', 'api/notifications*'];

    /** Rules of the whole tenant. */
    private const SETTINGS = ['settings*', '*-settings*', '*-policy-settings*', 'attendance-policy*', 'performance-policy*', 'payroll-compliance*'];

    public function __construct(private CompanyAccess $access)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->access->limited()) {
            return $next($request);
        }
        if (! $request->isMethodSafe() && $request->is(...self::SETTINGS)) {
            return $this->refuse($request, 'This setting applies to all companies. Only an admin, or HR with access to all companies, can change it.');
        }
        foreach ($this->employeeIds($request) as $id) {
            if (! $this->access->allows($id)) {
                return $this->refuse($request, 'This employee belongs to a company you do not have access to.');
            }
        }

        return $next($request);
    }

    /** @return list<int> */
    private function employeeIds(Request $request): array
    {
        if ($request->is(...self::SHARED)) {
            return [];
        }
        $values = [];
        foreach (self::FIELDS as $field) {
            array_push($values, ...(array) $request->input($field), ...(array) $request->route($field));
        }
        array_push($values, $request->route('manager'));
        if ($request->is('employee/*', 'team/user/*', 'team/member-detail/*', 'api/admin/team/*', 'api/user/team-profile/*')) {
            array_push($values, $request->route('id'), $request->input('id'));
            $code = $request->input('employee_id'); // here the typed Employee ID, not the id of the record
            if (is_string($code) && $code !== '') {
                $values[] = User::where('employee_id', $code)->value('id');
            }
        } else {
            array_push($values, ...(array) $request->input('employee_id'));
        }

        $ids = [];
        foreach ($values as $value) {
            if (is_string($value) && strlen($value) > 40) {
                $value = rescue(fn () => decrypt($value), null, false);
            }
            if (is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    private function refuse(Request $request, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['success' => false, 'status' => false, 'message' => $message], 403);
        }
        abort(403, $message);
    }
}
