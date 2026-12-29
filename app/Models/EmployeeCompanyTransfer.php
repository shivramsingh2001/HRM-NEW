<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * One move of an employee from a group company to another. Written only by App\Services\Company\CompanyTransfers.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property int $from_company_id
 * @property int $to_company_id
 * @property \Illuminate\Support\Carbon $effective_date first day in the new company
 * @property string|null $reason
 * @property int|null $created_by
 */
class EmployeeCompanyTransfer extends Model
{
    use \App\Traits\Auditable;
    use TenantTrait;

    protected string $auditModule = 'employee_job';

    protected $fillable = ['tenant_id', 'user_id', 'from_company_id', 'to_company_id', 'effective_date', 'reason', 'created_by'];

    protected $casts = ['from_company_id' => 'integer', 'to_company_id' => 'integer', 'effective_date' => 'date:Y-m-d'];

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
