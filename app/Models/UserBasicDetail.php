<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\TenantTrait;

class UserBasicDetail extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'employee_personal';

    protected array $auditMask = ['aadhaar_no', 'pan_no', 'passport_number'];

    use TenantTrait;
    protected $guarded = [];
    
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
