<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\Structure\StructureTimeline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A church or district type the IT admin manages (D42, L20). Records store the `key`, which never
 * changes and is never reused (L65); a retired type stays on the records that have it but cannot
 * be chosen for new ones. Luganda names live in the `term` translations (`church_type.<key>`).
 */
class StructureType extends Model
{
    use BelongsToConference, SoftDeletes;

    public const LEVELS = ['church', 'district'];

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,15}$/';

    protected $table = 'structure_types';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'created_at', 'updated_at', 'deleted_at'];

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
}
