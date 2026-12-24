<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\Structure\StructureTimeline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A church's district from `from_date` (inclusive) to `to_date` (exclusive, null = open) (L17). */
class ChurchPlacement extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'church_placements';

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => StructureTimeline::forget());
        static::deleted(fn () => StructureTimeline::forget());
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
