<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Posting extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'postings';

    /** Stored position values; they match the role names in Access (D25). */
    public const DISTRICT_PASTOR = 'district_pastor';

    public const ASSOCIATE_PASTOR = 'associate_pastor';

    /** Positions that make a district the user's own: the pastorate that fills its reports (D24, D38). */
    public const PASTOR_POSITIONS = [self::DISTRICT_PASTOR, self::ASSOCIATE_PASTOR];

    /** Positions a pastor can claim at self-registration, plus the legacy `associate` alias. */
    public const REGISTRABLE_POSITIONS = [...self::PASTOR_POSITIONS, 'associate'];

    /** Maps the legacy `associate` input (before D25/D61) to the stored `associate_pastor`. */
    public static function normalisePosition(string $position): string
    {
        return $position === 'associate' ? self::ASSOCIATE_PASTOR : $position;
    }

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'claims_zone_leadership' => 'boolean',
        ];
    }

    /** Active district-pastor or associate postings: the only postings that give fill rights. */
    #[Scope]
    protected function activePastorate(Builder $query): void
    {
        $query->where('status', 'active')->whereIn('position', self::PASTOR_POSITIONS);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }
}
