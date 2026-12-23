<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Who holds which post, when (D24, D31, D38, D40, D63). One table for every kind of post:
 * district (pastor, associate), church (treasurer, assistant), zone or station (zone leader) and
 * unit (department director/member, office holder). Dates decide who holds a post.
 */
class Posting extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'postings';

    /** Warning codes acknowledged when this posting was opened (not stored on the row). */
    public array $warnings = [];

    public const TYPE_DISTRICT = 'district';

    public const TYPE_CHURCH = 'church';

    public const TYPE_ZONE = 'zone';

    public const TYPE_UNIT = 'unit';

    /** Stored position values; they match the role names in Access (D25). */
    public const DISTRICT_PASTOR = 'district_pastor';

    public const ASSOCIATE_PASTOR = 'associate_pastor';

    public const CHURCH_TREASURER = 'church_treasurer';

    public const ASSISTANT_TREASURER = 'assistant_treasurer';

    public const ZONE_LEADER = 'zone_leader';

    /** Positions that make a district the user's own: the pastorate that fills its reports (D24, D38). */
    public const PASTOR_POSITIONS = [self::DISTRICT_PASTOR, self::ASSOCIATE_PASTOR];

    public const TREASURER_POSITIONS = [self::CHURCH_TREASURER, self::ASSISTANT_TREASURER];

    /** Unit positions by unit kind (DESIGN 3.1): a department has a director and members, an office a holder. */
    public const DEPARTMENT_POSITIONS = ['director', 'member'];

    public const OFFICE_POSITIONS = ['holder'];

    /** post_type => allowed positions (unit positions are narrowed by the unit's kind). */
    public const POSITIONS = [
        self::TYPE_DISTRICT => self::PASTOR_POSITIONS,
        self::TYPE_CHURCH => self::TREASURER_POSITIONS,
        self::TYPE_ZONE => [self::ZONE_LEADER],
        self::TYPE_UNIT => [...self::DEPARTMENT_POSITIONS, ...self::OFFICE_POSITIONS],
    ];

    /** Positions a person can claim at self-registration, plus the legacy `associate` alias. */
    public const REGISTRABLE_POSITIONS = [...self::PASTOR_POSITIONS, ...self::TREASURER_POSITIONS, 'associate'];

    /** Maps the legacy `associate` input (before D25/D61) to the stored `associate_pastor`. */
    public static function normalisePosition(string $position): string
    {
        return $position === 'associate' ? self::ASSOCIATE_PASTOR : $position;
    }

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'claims_zone_leadership' => 'boolean',
        ];
    }

    /**
     * Postings that hold their post today: active, started (or undated) and not yet ended.
     * Dates are compared as calendar days of the conference timezone (D82).
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $today = ConferenceClock::today();
        $query->where($query->qualifyColumn('status'), 'active')
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('starts_on'))->orWhere($q->qualifyColumn('starts_on'), '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('ends_on'))->orWhere($q->qualifyColumn('ends_on'), '>=', $today));
    }

    /** Current district-pastor or associate postings: the only postings that fill district reports. */
    #[Scope]
    protected function activePastorate(Builder $query): void
    {
        $query->current()->where('post_type', self::TYPE_DISTRICT)->whereIn('position', self::PASTOR_POSITIONS);
    }

    #[Scope]
    protected function ofType(Builder $query, string $type): void
    {
        $query->where('post_type', $type);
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

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** The unit (department or office) of a unit posting. */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function handoverFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'handover_from_id');
    }
}
