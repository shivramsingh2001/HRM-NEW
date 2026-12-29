<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\TenantTrait;

/**
 * @property int $user_id
 * @property int|null $tenant_id
 * @property int|null $leave_type
 * @property mixed $start_date
 * @property mixed $end_date
 * @property string|null $start_session
 * @property string|null $end_session
 * @property string|null $leave_id
 * @property string $status
 */
class Leave extends Model
{
    use TenantTrait;
    use \App\Traits\LimitedToHrCompanies;
    
    protected $guarded = [];

    /**
     * An approved leave changes how its days are paid (a half day + leave is
     * a full day). Whenever a leave is approved, cancelled, re-dated or
     * deleted, the monthly attendance rollups it touches are marked stale so
     * the next read (payroll, reports) recomputes them — also for past months.
     */
    protected static function booted(): void
    {
        static::created(function (Leave $leave) {
            if ($leave->status === 'approved') {
                $leave->markAttendanceMonthsStale();
            }
        });
        static::updated(function (Leave $leave) {
            if ($leave->wasChanged(['status', 'start_date', 'end_date', 'start_session', 'end_session', 'leave_type'])) {
                $leave->markAttendanceMonthsStale();
            }
        });
        static::deleted(fn (Leave $leave) => $leave->markAttendanceMonthsStale());
    }

    public function markAttendanceMonthsStale(): void
    {
        $dates = array_filter([$this->getOriginal('start_date'), $this->getOriginal('end_date'), $this->start_date, $this->end_date]);
        if (! $dates || ! $this->tenant_id || ! $this->user_id) {
            return;
        }
        $months = [];
        $from = \Carbon\Carbon::parse(min($dates))->startOfMonth();
        $to = \Carbon\Carbon::parse(max($dates))->startOfMonth();
        for ($m = $from->copy(); $m->lte($to) && count($months) < 24; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        \Illuminate\Support\Facades\DB::table('attendance_summaries')
            ->where('tenant_id', $this->tenant_id)
            ->where('user_id', $this->user_id)
            ->whereIn('year_month', $months)
            ->update(['stale_at' => now()]);
    }

    // protected $casts = [
    //     'start_date' => 'date',
    //     'end_date'   => 'date',
    // ];


    /**
     * My Leaves search box: leave ID (LV-000001), reason or leave type name.
     *
     * @param  Builder<Leave>  $query
     * @return Builder<Leave>
     */
    public function scopeSearchText(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';

        return $query->where(function ($q) use ($like) {
            $q->where('leave_id', 'LIKE', $like)
                ->orWhere('reason', 'LIKE', $like)
                ->orWhereHas('leaveType', fn ($t) => $t->where('name', 'LIKE', $like));
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    /**
     * Who approved / cancelled it (status_update_by).
     *
     * @return BelongsTo<User, $this>
     */
    public function statusUpdater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_update_by');
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type');
    }
}
