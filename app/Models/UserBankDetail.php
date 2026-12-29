<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\TenantTrait;

class UserBankDetail extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'employee_bank';

    protected array $auditMask = ['account_number'];

    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;
     protected $guarded = [];
     
     public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
