<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $asset_id
 * @property int $user_id
 * @property string|null $status
 * @property \Illuminate\Support\Carbon|null $assigned_at
 * @property \Illuminate\Support\Carbon|null $expected_return_date
 * @property \Illuminate\Support\Carbon|null $accepted_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 * @property string|null $return_condition
 * @property string|null $remarks
 * @property string|null $acknowledgement_note
 * @property-read Asset|null $asset
 * @property-read User|null $assignedBy
 */
class AssetAssignment extends Model
{
    use TenantTrait;

    protected $fillable = [
        'tenant_id', 'asset_id', 'user_id', 'assigned_by', 'assigned_at', 'status',
        'expected_return_date', 'accepted_at', 'accepted_by',
        'returned_at', 'returned_to', 'return_condition',
        'remarks', 'acknowledgement_note',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'expected_return_date' => 'date',
        'accepted_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function returnedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_to');
    }
}
