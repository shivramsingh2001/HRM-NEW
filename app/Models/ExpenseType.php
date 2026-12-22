<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;

/**
 * An expense category, plus the optional company POLICY for claims of this category
 * (enforced by App\Services\Expense\ExpensePolicyService). Every rule column is NULL
 * = "no rule", so existing categories behave exactly as before until configured.
 *
 *  max_amount              hard cap per claim
 *  receipt_required_above  a receipt is mandatory when the amount exceeds this (0 = always)
 *  max_backdate_days       a settlement/reimbursement may be filed at most N days after it was incurred
 *
 * parent_id: NULL = top-level; otherwise the (top-level) parent type — one level only.
 *
 * How a claim is priced (2026-12-21):
 *  claim_mode     'amount'   — the employee types the amount (Bus ticket, Food) — default
 *                 'per_unit' — the employee enters a quantity; amount = quantity × rate_per_unit (Car ₹12/km)
 *  unit_label     e.g. "km" (per_unit only)
 *  rate_per_unit  ₹ per unit (per_unit only)
 *
 * @property int|null $parent_id
 * @property string $claim_mode
 * @property string|null $unit_label
 * @property string|null $rate_per_unit
 * @property-read ExpenseType|null $parent
 * @property int $depth            set by forPicker(): 0 = top-level, 1 = sub-type
 * @property string $full_name     set by forPicker(): "Travel › Taxi"
 * @property int $children_count   set by forPicker()/forManagePage() on top-level types
 */
class ExpenseType extends Model
{
    use TenantTrait;
    protected $guarded = [];

    public const MODE_AMOUNT = 'amount';
    public const MODE_PER_UNIT = 'per_unit';
    public const DEFAULT_UNIT = 'km';

    protected $casts = [
        'max_amount' => 'decimal:2',
        'receipt_required_above' => 'decimal:2',
        'max_backdate_days' => 'integer',
        'rate_per_unit' => 'decimal:2',
    ];

    /** True when the claim is quantity × rate (e.g. km × ₹/km) rather than a typed amount. */
    public function isPerUnit(): bool
    {
        return $this->claim_mode === self::MODE_PER_UNIT;
    }

    /** "km" for a per-unit type (falls back to km), null otherwise. */
    public function unit(): ?string
    {
        return $this->isPerUnit() ? ($this->unit_label ?: self::DEFAULT_UNIT) : null;
    }

    /**
     * One type for the mobile API (GET /api/expense-type). id / name / description are the
     * original keys (unchanged); claim_mode / unit_label / rate_per_unit say how to price a claim;
     * sub_types holds the active sub-types with the same keys (their own sub_types is always []).
     * When sub_types is not empty the app must claim one of them, not the parent.
     *
     * @param  \Illuminate\Support\Collection<int, ExpenseType>|null  $subTypes
     */
    public function apiPayload(?\Illuminate\Support\Collection $subTypes = null): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            // 'amount' = the employee types the amount; 'per_unit' = send `quantity` (e.g. km), amount = quantity × rate
            'claim_mode' => $this->isPerUnit() ? self::MODE_PER_UNIT : self::MODE_AMOUNT,
            'unit_label' => $this->unit(),
            'rate_per_unit' => $this->isPerUnit() && $this->rate_per_unit !== null ? (float) $this->rate_per_unit : null,
            'sub_types' => ($subTypes ?? collect())->map(fn (ExpenseType $s) => $s->apiPayload())->values()->all(),
        ];
    }

    /**
     * The GET /api/expense-type list: active top-level types (A–Z), each with its active
     * sub-types (A–Z) nested in `sub_types`. Sub-types of an inactive parent are left out, as on the web.
     */
    public static function apiTree(): array
    {
        $picker = self::forPicker();
        $children = $picker->where('depth', 1)->groupBy('parent_id');

        return $picker->where('depth', 0)
            ->map(fn (ExpenseType $t) => $t->apiPayload($children->get($t->id)))
            ->values()->all();
    }

    /** "₹12.00 / km" for a per-unit type, null otherwise. */
    public function rateLabel(): ?string
    {
        return $this->isPerUnit() && $this->rate_per_unit !== null
            ? '₹' . number_format((float) $this->rate_per_unit, 2) . ' / ' . $this->unit()
            : null;
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class, 'expense_type');
    }

    public function hasPolicy(): bool
    {
        return $this->max_amount !== null || $this->receipt_required_above !== null || $this->max_backdate_days !== null;
    }

    /* ---------------- Parent / sub-types (one level only) ---------------- */

    /**
     * The parent type; null for a top-level type.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<self, $this>
     */
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Sub-types of this type (only a top-level type can have any). */
    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /** Types with no parent — the only ones offered in the "Parent type" select. */
    public function scopeTopLevel($query)
    {
        return $query->whereNull('parent_id');
    }

    public function isTopLevel(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * "Travel › Taxi" for a sub-type, plain name otherwise. Uses the loaded
     * `parent` relation when present (eager-load it in lists to avoid N+1).
     */
    public function fullName(): string
    {
        $parent = $this->parent_id ? $this->parent : null;

        return $parent ? $parent->name . ' › ' . $this->name : (string) $this->name;
    }

    /**
     * The type itself plus its sub-types (any status) — what "filter by / budget for
     * this category" covers, so a parent includes its children. A sub-type gives just
     * itself. With $tenantId the lookup skips the session tenant scope (services,
     * queued jobs); without it the TenantTrait scope applies.
     *
     * @return int[]
     */
    public static function familyIds(int $id, ?int $tenantId = null): array
    {
        $query = $tenantId !== null ? static::withoutGlobalScopes()->where('tenant_id', $tenantId) : static::query();

        return array_values(array_unique(array_merge([$id], $query->where('parent_id', $id)->pluck('id')->map(fn ($v) => (int) $v)->all())));
    }

    /**
     * Active types for every expense-type dropdown, ordered parent first, then
     * its sub-types (by name). A sub-type whose parent is inactive is hidden.
     * Each item gets `depth` (0 = top-level, 1 = sub-type) and `full_name`.
     */
    public static function forPicker(): \Illuminate\Support\Collection
    {
        return self::tree(static::where('status', 1)->orderBy('name')->get(), false);
    }

    /**
     * Every type (active and inactive) for the Expense Types page, in the same
     * parent-then-sub-types order. Each top-level item also gets `children_count`.
     */
    public static function forManagePage(): \Illuminate\Support\Collection
    {
        return self::tree(static::orderBy('name')->get(), true);
    }

    /**
     * Orders a flat list as parent, its sub-types, next parent… and sets
     * depth / full_name / the parent relation. A sub-type whose parent is not
     * in the list is dropped, unless $keepOrphans (then it is appended at the end).
     */
    private static function tree(\Illuminate\Support\Collection $types, bool $keepOrphans): \Illuminate\Support\Collection
    {
        $byParent = $types->whereNotNull('parent_id')->groupBy('parent_id');

        $out = collect();
        foreach ($types->whereNull('parent_id') as $parent) {
            $children = $byParent->pull($parent->id) ?? collect();
            $parent->depth = 0;
            $parent->full_name = $parent->name;
            $parent->children_count = $children->count();
            $out->push($parent);

            foreach ($children as $child) {
                $child->depth = 1;
                $child->full_name = $parent->name . ' › ' . $child->name;
                $child->setRelation('parent', $parent);
                $out->push($child);
            }
        }

        if ($keepOrphans) {
            foreach ($byParent->flatten() as $orphan) {
                $orphan->depth = 1;
                $orphan->full_name = $orphan->name;
                $out->push($orphan);
            }
        }

        return $out;
    }

    /**
     * Why $parentId cannot be the parent of $type (null on create), or null when
     * it can. Keeps the tree one level deep and inside the company (the query is
     * tenant-scoped by TenantTrait).
     */
    public static function parentProblem(?int $parentId, ?self $type = null): ?string
    {
        if (! $parentId) {
            return null;
        }

        $parent = static::find($parentId);
        if (! $parent) {
            return 'The selected parent type is invalid.';
        }
        if ($type && $parent->id === $type->id) {
            return 'A type cannot be its own parent.';
        }
        if (! $parent->isTopLevel()) {
            return 'Choose a top-level type as the parent — a sub-type cannot have sub-types.';
        }
        if ($type && $type->children()->exists()) {
            return 'This type has sub-types, so it cannot be placed under another type.';
        }
        if ((int) $parent->status !== 1 && (! $type || (int) $type->parent_id !== $parent->id)) {
            return 'The selected parent type is inactive.';
        }

        return null;
    }
}
