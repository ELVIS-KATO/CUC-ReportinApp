<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\Structure\StructureTimeline;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A district. `zone_id` is its zone today; `district_placements` say which zone it belongs to on any
 * date (L17). `retired_on` is the first day it is no longer listed (L19, L57); `status` is derived.
 */
class District extends Model
{
    use BelongsToConference, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RETIRED = 'retired';

    protected $table = 'districts';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    /** Not stored: the first day of the placement a new district starts with (null = the conference's epoch). */
    public ?string $placementFrom = null;

    protected function casts(): array
    {
        return ['retired_on' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::created(fn (District $district) => StructureTimeline::placeNewDistrict($district));
        static::updated(function (District $district) {
            if ($district->wasChanged('zone_id')) {
                StructureTimeline::followCurrentDistrict($district);
            }
        });
        static::saved(fn () => StructureTimeline::forget());
        static::deleted(fn () => StructureTimeline::forget());
    }

    /** `active` or `retired` today (conference timezone). */
    protected function status(): Attribute
    {
        return Attribute::get(fn () => $this->isRetiredOn(ConferenceClock::today($this->conference_id)) ? self::STATUS_RETIRED : self::STATUS_ACTIVE);
    }

    public function isRetiredOn(string $date): bool
    {
        return $this->retired_on !== null && $this->retired_on->toDateString() <= $date;
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function churches(): HasMany
    {
        return $this->hasMany(Church::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(DistrictPlacement::class)->orderBy('from_date');
    }
}
