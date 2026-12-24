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
 * A church of the register. `district_id` is its district today; the dated placements
 * (`church_placements`) say which district it belongs to on any date (L17). `retired_on` is the first
 * day it is no longer listed (L19, L64); `active` is derived from it.
 */
class Church extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'churches';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    /** Not stored: the first day of the placement a new church starts with (null = the conference's epoch). */
    public ?string $placementFrom = null;

    protected function casts(): array
    {
        return [
            'retired_on' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::created(fn (Church $church) => StructureTimeline::placeNewChurch($church));
        static::updated(function (Church $church) {
            if ($church->wasChanged('district_id')) {
                StructureTimeline::followCurrentChurch($church);
            }
        });
        static::saved(fn () => StructureTimeline::forget());
        static::deleted(fn () => StructureTimeline::forget());
    }

    /** Not retired today (conference timezone). */
    protected function active(): Attribute
    {
        return Attribute::get(fn () => ! $this->isRetiredOn(ConferenceClock::today($this->conference_id)));
    }

    public function isRetiredOn(string $date): bool
    {
        return $this->retired_on !== null && $this->retired_on->toDateString() <= $date;
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(ChurchPlacement::class)->orderBy('from_date');
    }
}
