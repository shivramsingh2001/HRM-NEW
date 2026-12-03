<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $asset_code
 * @property string|null $name
 * @property string|null $status
 * @property string|null $condition
 * @property string|null $brand
 * @property string|null $model_number
 * @property string|null $serial_number
 * @property string|null $description
 * @property string|null $image
 * @property string|null $location_notes
 * @property string|null $warranty_provider
 * @property \Illuminate\Support\Carbon|null $warranty_start_date
 * @property \Illuminate\Support\Carbon|null $warranty_end_date
 * @property int|null $current_assignee_id
 * @property-read AssetCategory|null $category
 * @property-read AssetType|null $type
 * @property-read CompanyBranch|null $branch
 * @property-read AssetRepair|null $activeRepair
 */
class Asset extends Model
{
    use SoftDeletes;
    use TenantTrait;

    protected $fillable = [
        'tenant_id', 'asset_code', 'name', 'status',
        'asset_category_id', 'asset_type_id',
        'serial_number', 'model_number', 'brand', 'description', 'barcode_value', 'image',
        'vendor_id', 'purchase_date', 'purchase_cost', 'purchase_order_number', 'invoice_number',
        'warranty_start_date', 'warranty_end_date', 'warranty_provider',
        'branch_id', 'location_notes',
        'condition', 'current_assignee_id',
        'depreciation_method', 'salvage_value', 'useful_life_months',
        'notes', 'created_by',
        'pre_repair_status', 'retired_at', 'disposed_at',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'warranty_start_date' => 'date',
        'warranty_end_date' => 'date',
        'purchase_cost' => 'decimal:2',
        'salvage_value' => 'decimal:2',
        'retired_at' => 'datetime',
        'disposed_at' => 'datetime',
    ];

    const STATUSES = [
        'available', 'pending_acceptance', 'assigned', 'in_repair',
        'damaged', 'lost', 'retired', 'disposed',
    ];

    /** @return BelongsTo<AssetCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    /** @return BelongsTo<AssetType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /** @return BelongsTo<CompanyBranch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function currentAssigneeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<AssetAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'asset_id');
    }

    /** @return HasOne<AssetAssignment, $this> */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class, 'asset_id')
            ->whereNotIn('status', ['returned', 'transferred'])
            ->latestOfMany('assigned_at');
    }

    /** @return HasOne<AssetRepair, $this> */
    public function activeRepair(): HasOne
    {
        return $this->hasOne(AssetRepair::class, 'asset_id')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->latestOfMany('reported_at');
    }

    /** @return HasOne<AssetDamageReport, $this> */
    public function activeDamageReport(): HasOne
    {
        return $this->hasOne(AssetDamageReport::class, 'asset_id')
            ->whereNull('resolution')
            ->latestOfMany('reported_at');
    }

    /** @return HasMany<AssetTransfer, $this> */
    public function transfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class, 'asset_id');
    }

    /** @return HasMany<AssetRepair, $this> */
    public function repairs(): HasMany
    {
        return $this->hasMany(AssetRepair::class, 'asset_id');
    }

    /** @return HasMany<AssetDamageReport, $this> */
    public function damageReports(): HasMany
    {
        return $this->hasMany(AssetDamageReport::class, 'asset_id');
    }

    /** @return HasOne<AssetDisposal, $this> */
    public function disposal(): HasOne
    {
        return $this->hasOne(AssetDisposal::class, 'asset_id');
    }

    /** @return HasMany<AssetHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(AssetHistory::class, 'asset_id')->orderByDesc('created_at');
    }

    /** @return HasMany<AssetAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(AssetAttachment::class, 'asset_id');
    }

    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }
}
