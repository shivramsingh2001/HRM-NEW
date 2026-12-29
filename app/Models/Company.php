<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One legal company of a tenant (Group Companies). Every tenant has a main one
 * (isdefault = 1); its name, logo, address, GST and PAN are the tenant's own and
 * are read from `tenants`, see App\Services\Company\GroupCompanies.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $logo
 * @property bool $isdefault
 * @property bool $status
 */
class Company extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)
    use SoftDeletes;
    use TenantTrait;

    protected string $auditModule = 'company';

    protected $fillable = [
        'name', 'legal_name', 'email', 'phone', 'logo', 'address', 'city', 'state', 'country', 'pincode',
        'gstnumber', 'pannumber', 'tan_number', 'pf_number', 'esi_number', 'pt_number', 'lin_number',
    ];

    protected $casts = [
        'isdefault' => 'boolean',
        'status' => 'boolean',
    ];
}
