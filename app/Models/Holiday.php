<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use App\Traits\TenantTrait;
use Carbon\Carbon;

/**
 * @property mixed $start_date VARCHAR column; Carbon or string depending on how it was loaded
 * @property mixed $end_date same as start_date
 */
class Holiday extends Model
{
    use \App\Traits\Auditable; // audit log: field-level change history (docs/architecture.md)

    protected string $auditModule = 'holiday';

    use TenantTrait;

    protected $fillable = [
        'tenant_id',
        'company_id',
        'start_date',
        'end_date',
        'name',
        'description',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    /** Holidays with at least one day in the period, so 30 Dec – 2 Jan is in both years. */
    public function scopeBetweenDates($query, Carbon $from, Carbon $to)
    {
        return $query->where('start_date', '<=', $to->toDateString())->where('end_date', '>=', $from->toDateString());
    }

    public function getIsMultiDayAttribute(): bool
    {
        return ! $this->start_date->isSameDay($this->end_date);
    }

    public function getDurationDaysAttribute(): int
    {
        return $this->start_date->diffInDays($this->end_date) + 1;
    }

    /**
     * start_date/end_date are plain VARCHAR columns (not native DATE
     * columns), and other code (report queries) compares them as raw
     * 'Y-m-d' strings. A plain 'date' cast would serialize for storage
     * using the connection's datetime format ('Y-m-d H:i:s'), silently
     * appending a " 00:00:00" suffix that breaks those string comparisons
     * — and overriding the model-wide $dateFormat to avoid that would also
     * truncate the real created_at/updated_at timestamp columns. These
     * explicit accessors/mutators give a Carbon instance on read (for
     * Blade ->format() calls and the accessors above) while always storing
     * a clean 'Y-m-d' string, without touching anything else.
     */
    protected function startDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value) : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    protected function endDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value) : null,
            set: fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
        );
    }

    /**
     * JSON (GET /api/holiday, the AI holiday API, …) gets the stored 'Y-m-d'
     * text, as the mobile app has always received it. Without this the Carbon
     * from the accessors above was serialized in UTC — a 21 Oct holiday came out
     * as "2026-10-20T18:30:00.000000Z" and the app showed it on 20 Oct.
     */
    public function attributesToArray()
    {
        $array = parent::attributesToArray();
        foreach (['start_date', 'end_date'] as $key) {
            if (array_key_exists($key, $array)) {
                $array[$key] = $this->getAttributes()[$key] ?? null;
            }
        }

        return $array;
    }
}
