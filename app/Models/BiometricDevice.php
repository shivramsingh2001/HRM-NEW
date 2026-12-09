<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiometricDevice extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'biometric_device';

    protected array $auditExclude = ['last_seen_at', 'last_punch_at'];

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'auto_provision' => 'boolean',
        'allow_direct_onboarding' => 'boolean',
        'default_privilege' => 'integer',
        'last_seen_at' => 'datetime',
        'last_punch_at' => 'datetime',
    ];

    public function enrollments()
    {
        return $this->hasMany(BiometricEnrollment::class);
    }

    public function apiClient()
    {
        return $this->belongsTo(ApiClient::class);
    }
}
