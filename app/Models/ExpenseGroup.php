<?php

namespace App\Models;

use App\Traits\TenantTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One expense claim with several lines (GRP-000123). Each line is a normal
 * Expense row (own EXP number) pointing here through `expense_group_id`.
 * Built by App\Services\Expense\ExpenseGroupService.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string|null $group_number
 * @property int $user_id
 * @property int|null $created_by
 * @property string $requirement_type
 * @property int|null $project_id
 * @property string|null $description
 * @property int $items_count
 * @property string $total_amount
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Expense> $expenses
 * @property-read User|null $user
 */
class ExpenseGroup extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;

    public const PREFIX = 'GRP-';

    protected $table = 'expense_groups';

    protected $fillable = [
        'tenant_id', 'group_number', 'user_id', 'created_by', 'requirement_type',
        'project_id', 'description', 'items_count', 'total_amount',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'items_count' => 'integer',
    ];

    protected static function booted(): void
    {
        // Same scheme as EXP numbers (ExpenseNumberGenerator): taken from the row's own id after the insert.
        static::created(function (ExpenseGroup $group) {
            $number = self::numberFor((int) $group->id);
            DB::table('expense_groups')->where('id', $group->id)->update(['group_number' => $number]);
            $group->setAttribute('group_number', $number);
            $group->syncOriginalAttribute('group_number');
        });
    }

    /**
     * The claim's status, worked out from its lines (never stored, so it cannot drift):
     *   pending          every line still pending
     *   approved         every line approved / paid
     *   rejected         every line rejected / withdrawn
     *   partly_approved  some lines approved, the rest pending or rejected
     *   partly_rejected  some lines rejected, the rest pending (none approved)
     *
     * @param  iterable<string>  $lineStatuses
     */
    public static function statusFrom(iterable $lineStatuses): string
    {
        $n = ['pending' => 0, 'approved' => 0, 'cancelled' => 0];
        foreach ($lineStatuses as $s) {
            $n[$s === Expense::STATUS_COMPLETE ? 'approved' : ($s === Expense::STATUS_CANCELLED ? 'cancelled' : ($s === Expense::STATUS_APPROVED ? 'approved' : 'pending'))]++;
        }
        $total = array_sum($n);

        return match (true) {
            $total === 0 || $n['pending'] === $total => 'pending',
            $n['approved'] === $total => 'approved',
            $n['cancelled'] === $total => 'rejected',
            $n['approved'] > 0 => 'partly_approved',
            default => 'partly_rejected',
        };
    }

    /** Status label for screens. */
    public const STATUS_LABELS = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'partly_approved' => 'Partly approved',
        'partly_rejected' => 'Partly rejected',
    ];

    /** Status from the (loaded or fetched) lines. */
    public function status(): string
    {
        return self::statusFrom($this->expenses->pluck('status'));
    }

    public static function numberFor(int $id): string
    {
        return self::PREFIX . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<Expense, $this> */
    public function expenses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Expense::class, 'expense_group_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Project, $this> */
    public function project(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
