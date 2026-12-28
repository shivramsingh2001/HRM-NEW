<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Finance access given to an employee / manager on top of their normal role.
 * Written only by App\Services\Finance\FinanceTeamService; read permissions
 * through App\Services\Finance\FinanceAccess, never from the flags directly.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $level manager / employee
 * @property int|null $finance_manager_id
 * @property bool $can_view_salary
 * @property bool $can_settle
 * @property bool $can_export
 * @property string $status active / inactive
 */
class FinanceMember extends Model
{
    use Auditable; // audit log: field-level change history (docs/architecture.md)
    use TenantTrait;

    protected string $auditModule = 'finance_member';

    public const MANAGER = 'manager';

    public const EMPLOYEE = 'employee';

    public const LEVELS = [self::MANAGER => 'Finance Manager', self::EMPLOYEE => 'Finance Employee'];

    protected $fillable = [
        'tenant_id', 'user_id', 'level', 'finance_manager_id', 'can_view_salary', 'can_settle', 'can_export',
        'status', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'can_view_salary' => 'boolean',
        'can_settle' => 'boolean',
        'can_export' => 'boolean',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function financeManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finance_manager_id');
    }
}
