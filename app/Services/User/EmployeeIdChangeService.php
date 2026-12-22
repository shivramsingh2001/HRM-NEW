<?php

namespace App\Services\User;

use App\Models\User;
use App\Notifications\EmployeeIdChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changing an existing employee's ID from Edit Employee (manual employee ID plan, phase 3).
 *
 * Only Admin / HR may change it; the new ID follows EmployeeIdService's rules (format, free in
 * the company, case-insensitive, the employee's own ID ignored). Works in both auto and manual mode.
 * What else happens on its own:
 *  - audit log: User is Auditable, so "employee_id OLD → NEW" is recorded with who did it;
 *  - biometric: BiometricRosterObserver re-syncs on an employee_id change (device label);
 *  - mobile: a logged-in app keeps working (the JWT is by users.id); the next login needs the new ID.
 */
class EmployeeIdChangeService
{
    public const ROLES = ['admin', 'hr'];

    public static function canChange(?User $actor): bool
    {
        return $actor !== null && in_array($actor->role, self::ROLES, true);
    }

    /**
     * Apply a typed ID to $employee. Blank or unchanged → nothing happens (returns false).
     * Throws a ValidationException on `custom_employee_id` when not allowed or not valid.
     */
    public static function apply(User $actor, User $employee, ?string $typed, bool $notify): bool
    {
        $new = EmployeeIdService::normalize($typed);
        $old = (string) $employee->employee_id;
        if ($new === '' || $new === $old) {
            return false;
        }
        if (! self::canChange($actor)) {
            throw ValidationException::withMessages(['custom_employee_id' => 'Only Admin or HR can change an employee ID.']);
        }
        if ($problem = EmployeeIdService::problem((int) $employee->tenant_id, $new, (int) $employee->id)) {
            throw ValidationException::withMessages(['custom_employee_id' => $problem]);
        }

        $employee->employee_id = $new;
        $employee->save();

        if ($notify && $old !== '') {
            // only once the save is committed (the edit step runs in a transaction)
            DB::afterCommit(function () use ($employee, $old, $new, $actor) {
                try {
                    $employee->notify(new EmployeeIdChangedNotification($old, $new, (string) $actor->name));
                } catch (\Throwable $e) {
                    report($e); // a mail problem must not break the save
                }
            });
        }

        return true;
    }
}
