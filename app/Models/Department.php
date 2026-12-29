<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Traits\TenantTrait;

class Department extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'department';

    use TenantTrait;
    protected $guarded=[];

    /** @return BelongsTo<User, $this> optional: a department may have no head */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'department_head');
    }

    /**
     * Active employees here, the same people the detail page lists.
     *
     * @return BelongsToMany<User, $this>
     */
    public function activeEmployees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_job_details', 'department', 'user_id')->where('users.status', 1);
    }

    /**
     * Strip stray whitespace/line breaks (pasted or imported names) so they never reach page scripts.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function name(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : trim($value));
    }
}
