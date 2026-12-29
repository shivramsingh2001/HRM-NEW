<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Traits\TenantTrait;

class Designation extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'designation';

    use TenantTrait;
    protected $guarded = [];

    /**
     * Active employees here, the same people the detail page lists.
     *
     * @return BelongsToMany<User, $this>
     */
    public function activeEmployees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_job_details', 'designation', 'user_id')->where('users.status', 1);
    }
}
