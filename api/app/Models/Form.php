<?php

namespace App\Models;

use App\Models\Concerns\BelongsToConference;
use App\Services\ReportingRules;
use App\Support\ConferenceClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Form extends Model
{
    use BelongsToConference, SoftDeletes;

    protected $table = 'forms';

    /** Generated and system columns are never mass-assigned. */
    protected $guarded = ['id', 'alive_key', 'conference_key', 'subject_key', 'active_pastor_district', 'created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'due_rule' => 'array',
            'requires_sign_off' => 'boolean',
            'retired_from' => 'date',
            'retired_at' => 'datetime',
        ];
    }

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    /** Statuses whose reports stay readable: a retired form keeps its old reports (L145). */
    public const READABLE = [self::STATUS_PUBLISHED, self::STATUS_RETIRED];

    /**
     * Forms whose reports can be read: published or retired (L145). Dashboards, district reports,
     * recipient lists and every report read use this, so retiring a form hides no old report.
     */
    public function scopeReadable(Builder $query): Builder
    {
        return $query->whereIn('status', self::READABLE);
    }

    /**
     * Forms open for new work in the period: published, or retired from a date after the period's
     * start (L145). Fillable lists, reminders and overdue notices use this.
     */
    public function scopeOpenFor(Builder $query, Period $period): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', self::STATUS_PUBLISHED)
            ->orWhere(fn (Builder $r) => $r->where('status', self::STATUS_RETIRED)
                ->where('retired_from', '>', $period->starts_on->toDateString())));
    }

    /** Forms open for new work today: published, or retired from a later date. */
    public function scopeOpenNow(Builder $query, ?string $today = null): Builder
    {
        $today ??= ConferenceClock::today();

        return $query->where(fn (Builder $q) => $q->where('status', self::STATUS_PUBLISHED)
            ->orWhere(fn (Builder $r) => $r->where('status', self::STATUS_RETIRED)->where('retired_from', '>', $today)));
    }

    /** May a new report of this form be started for the period (the row-level twin of scopeOpenFor)? */
    public function isOpenFor(Period $period): bool
    {
        if ($this->status === self::STATUS_PUBLISHED) {
            return true;
        }

        return $this->status === self::STATUS_RETIRED && $this->retired_from !== null
            && $period->starts_on->toDateString() < $this->retired_from->toDateString();
    }

    public function isReadable(): bool
    {
        return in_array($this->status, self::READABLE, true);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class);
    }

    public function draftVersion(): ?FormVersion
    {
        return $this->versions()->whereNull('published_at')->latest('version')->first();
    }

    /** Clean Title-Case name for lists/filters; the verbatim title stays on the form. */
    public function displayName(): string
    {
        return $this->display_name ?? $this->name;
    }

    /**
     * Effective due date for this form in a period (D33, D34): the period end plus the `due_rule`
     * reporting policy in force at the period's start, the form's own row first, then the cycle's;
     * with no stored row, the generated periods.due_on (which uses the code default). The old
     * forms.due_rule column is no longer read: migration 000013 copied it into form policy rows and
     * the form builder now writes policy rows, so a change is effective-dated like any other.
     *
     * Anchored in the conference timezone (D82): deadlines mean "end of that day there", so callers
     * doing ->endOfDay()->isPast() compare against the right absolute moment regardless of
     * the app timezone. toDateString() still yields the same calendar date.
     */
    public function dueOn(Period $period): Carbon
    {
        $rules = ReportingRules::instance();
        $offset = $this->exists && $rules->hasStored($this, $period, 'due_rule')
            ? ($rules->resolve($this, $period, 'due_rule')['days'] ?? null)
            : null;
        $date = $offset === null ? $period->due_on : $period->ends_on->copy()->addDays((int) $offset);

        return ConferenceClock::parse($date->toDateString(), $this->conference_id);
    }

    /**
     * Form-row columns a published definition decides. Shared by FormSeeder and the form builder so
     * both publishing paths set them the same way.
     *
     * @param  array<string, mixed>  $definition
     * @return array{requires_sign_off: bool, filler: string}
     */
    public function attributesFromDefinition(array $definition): array
    {
        $filler = $definition['filler'] ?? null;

        return [
            'requires_sign_off' => (bool) ($definition['requires_sign_off'] ?? $this->requires_sign_off ?? false),
            'filler' => in_array($filler, ['pastorate', 'treasury'], true) ? $filler : ($this->filler ?? 'pastorate'),
        ];
    }

    /**
     * The version a new draft in the given period is filled against (D45, D65, D70): the latest
     * published version whose applies_from is on or before the period's start. A version applies
     * until a later one takes over, whatever its cycle, so a version that changed the cycle ends the
     * old cycle's periods: the result is null when the governing version's cycle is not the period's.
     * Periods before any applies_from fall back to the earliest published version.
     */
    public function versionForPeriod(Period $period): ?FormVersion
    {
        $published = $this->relationLoaded('versions')
            ? $this->versions->whereNotNull('published_at')->sortBy('version')->values()
            : $this->versions()->whereNotNull('published_at')->orderBy('version')->get();
        if ($published->isEmpty()) {
            return null;
        }
        $start = $period->starts_on->toDateString();
        $eligible = $published->filter(fn (FormVersion $v) => self::appliesFrom($v) <= $start);
        $version = $eligible->last() ?? $published->first();

        return ($version->cycle ?? $this->cycle) === $period->cycle ? $version : null;
    }

    /**
     * Who reports of this form are about in the period: the subject level of the version governing
     * it (D65, L118: the Women's report is per zone up to the quarter its district version takes
     * over), else the form row's. Lists and dashboards about a period read this, not the form row,
     * which follows today's version.
     */
    public function subjectLevelFor(Period $period): string
    {
        return $this->versionForPeriod($period)?->subject_level ?? $this->subject_level;
    }

    /**
     * Load each form's published versions without their definitions: enough for versionForPeriod(),
     * subjectLevelFor() and subjectLevels() over many forms and periods in one query.
     *
     * @param  Collection<int, Form>  $forms
     * @return Collection<int, Form>
     */
    public static function withVersionShapes(Collection $forms): Collection
    {
        $versions = FormVersion::query()->whereIn('form_id', $forms->pluck('id'))->whereNotNull('published_at')
            ->get(['id', 'form_id', 'version', 'published_at', 'applies_from', 'cycle', 'subject_level'])->groupBy('form_id');

        return $forms->each(fn (Form $f) => $f->setRelation('versions', $versions->get($f->id, new EloquentCollection)));
    }

    /**
     * Every subject level the form's published versions have used (a form whose subject changed,
     * D65, has reports of both).
     *
     * @return list<string>
     */
    public function subjectLevels(): array
    {
        $published = $this->relationLoaded('versions')
            ? $this->versions->whereNotNull('published_at')
            : $this->versions()->whereNotNull('published_at')->get(['id', 'subject_level']);
        $levels = $published->pluck('subject_level')->filter()->unique()->values()->all();

        return $levels === [] ? [$this->subject_level] : $levels;
    }

    /** Has any published version of this form been filled per zone (the assembled zone export)? */
    public function hasZoneVersion(): bool
    {
        return in_array('zone', $this->subjectLevels(), true);
    }

    /** May a report of this form be started for the period (a version of the period's cycle governs it)? */
    public function appliesToPeriod(Period $period): bool
    {
        return $this->versionForPeriod($period) !== null;
    }

    /** The version that governs today, the one whose cycle and subject the form row shows. */
    public function governingVersion(): ?FormVersion
    {
        $today = ConferenceClock::today($this->conference_id);
        $published = $this->versions()->whereNotNull('published_at')->orderBy('version')->get();

        return $published->filter(fn (FormVersion $v) => self::appliesFrom($v) <= $today)->last() ?? $published->first();
    }

    /**
     * Copy the governing version's cycle and subject level onto the form row, so lists, reminders
     * and dashboards follow a version change only once it applies (run daily and after publishing).
     */
    public function syncGoverningShape(): void
    {
        $version = $this->governingVersion();
        if (! $version) {
            return;
        }
        // The listing name follows the version that governs today, so a version that applies
        // from a later date (church_monthly v2, quarterly from 2027) does not rename the form early.
        $definition = is_array($version->definition) ? $version->definition : [];
        $this->forceFill([
            'cycle' => $version->cycle ?? $this->cycle,
            'subject_level' => $version->subject_level ?? $this->subject_level,
            'name' => $definition['title']['en'] ?? $this->name,
            'display_name' => array_key_exists('display_name', $definition) ? $definition['display_name'] : $this->display_name,
        ]);
        if ($this->isDirty()) {
            $this->save();
        }
    }

    /** Explicit applies_from, else the old rule "published before the period starts". */
    public static function appliesFrom(FormVersion $version): string
    {
        return $version->applies_from?->toDateString()
            ?? $version->published_at->copy()->addDay()->toDateString();
    }

    public function audiences(): HasMany
    {
        return $this->hasMany(FormAudience::class);
    }
}
