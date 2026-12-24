<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\Structure\StructureTimeline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A zone, or the station (type `station`, D38). `retired_on`: the first day it is no longer listed (L19). */
class Zone extends Model
{
    use BelongsToConference, SoftDeletes;

    public const TYPES = ['zone', 'station'];

    protected $table = 'zones';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['retired_on' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => StructureTimeline::forget());
        static::deleted(fn () => StructureTimeline::forget());
    }

    public function isRetiredOn(string $date): bool
    {
        return $this->retired_on !== null && $this->retired_on->toDateString() <= $date;
    }

    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }
}
