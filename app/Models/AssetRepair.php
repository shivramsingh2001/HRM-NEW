<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetRepair extends Model
{
    use TenantTrait;

    protected $fillable = [
        'tenant_id', 'asset_id', 'reported_at', 'status',
        'reported_by', 'issue_description', 'sent_to_vendor_id', 'sent_at',
        'expected_return_date', 'repair_cost', 'completed_at', 'resolution_notes',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
        'sent_at' => 'date',
        'expected_return_date' => 'date',
        'completed_at' => 'datetime',
        'repair_cost' => 'decimal:2',
    ];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'sent_to_vendor_id');
    }
}
