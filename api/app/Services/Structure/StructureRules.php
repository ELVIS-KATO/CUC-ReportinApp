<?php

namespace App\Services\Structure;

use App\Models\Church;
use App\Models\District;
use App\Models\Submission;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The date rule for structure changes (L18, L62): a move, retirement or restoration may not be dated
 * on or before the start of a period that already has a sent report of anything the change touches,
 * so a sent report is never contradicted by the structure its period lists. Also the "active
 * children" check for retiring a zone or district (L19).
 */
final class StructureRules
{
    /** Reports count as sent once submitted, also after a return. */
    public const SENT_STATUSES = ['submitted', 'returned'];

    /**
     * Sent reports of the subjects (`church:1`, `district:2`, `zone:3`), optionally only those whose
     * period starts on or after a date; newest period first.
     *
     * @param  list<string>  $subjectKeys
     */
    public static function sentReports(array $subjectKeys, ?string $from = null): Builder
    {
        return Submission::query()
            ->join('periods', 'periods.id', '=', 'submissions.period_id')
            ->whereNull('periods.deleted_at')
            ->whereIn('submissions.subject_key', $subjectKeys === [] ? [''] : $subjectKeys)
            ->where(fn (Builder $q) => $q->whereIn('submissions.status', self::SENT_STATUSES)->orWhereNotNull('submissions.first_submitted_at'))
            ->when($from !== null, fn (Builder $q) => $q->where('periods.starts_on', '>=', $from))
            ->orderByDesc('periods.starts_on')->orderByDesc('submissions.id')
            ->select('submissions.*', 'periods.starts_on as period_starts_on');
    }

    /** Drafts (never sent) of the subjects, optionally of periods starting on/after or before a date. */
    public static function drafts(array $subjectKeys, ?string $from = null, ?string $before = null): Builder
    {
        return Submission::query()
            ->join('periods', 'periods.id', '=', 'submissions.period_id')
            ->whereNull('periods.deleted_at')
            ->whereIn('submissions.subject_key', $subjectKeys === [] ? [''] : $subjectKeys)
            ->where('submissions.status', 'draft')->whereNull('submissions.first_submitted_at')
            ->when($from !== null, fn (Builder $q) => $q->where('periods.starts_on', '>=', $from))
            ->when($before !== null, fn (Builder $q) => $q->where('periods.starts_on', '<', $before))
            ->orderBy('periods.starts_on')->orderBy('submissions.id')
            ->select('submissions.*', 'periods.starts_on as period_starts_on');
    }

    /**
     * The earliest allowed date: the later of $floor and the day after the start of the latest period
     * with a sent report of the subjects.
     *
     * @param  list<string>  $subjectKeys
     */
    public static function minDate(array $subjectKeys, string $floor): string
    {
        $latest = self::sentReports($subjectKeys)->reorder()->max('periods.starts_on');
        if ($latest === null) {
            return $floor;
        }
        $after = CarbonImmutable::parse(substr((string) $latest, 0, 10))->addDay()->toDateString();

        return max($floor, $after);
    }

    /** The first day of the latest month (conference timezone), not before $minDate. */
    public static function suggestedDate(string $minDate, ?int $conferenceId = null): string
    {
        $monthStart = substr(StructureTimeline::today($conferenceId), 0, 8).'01';

        return max($minDate, $monthStart);
    }

    /** The start of the placement in force today (else the first one), the floor for a move or retirement. */
    public static function placementFloor(array $spans, ?int $conferenceId = null): string
    {
        $today = StructureTimeline::today($conferenceId);
        $epoch = StructureTimeline::epoch($conferenceId);
        foreach ($spans as [$from, $to]) {
            if (($from === null || $from <= $today) && ($to === null || $today < $to)) {
                return $from ?? $epoch;
            }
        }

        return $spans === [] ? $epoch : ($spans[0][0] ?? $epoch);
    }

    // ---- subjects each change touches (API_CONTRACT.md "The date rule") -------------------------

    /** @return list<string> */
    public static function churchMoveSubjects(Church $church, ?int $fromDistrictId, int $toDistrictId): array
    {
        return array_values(array_unique(array_filter([
            "church:{$church->id}",
            $fromDistrictId ? "district:{$fromDistrictId}" : null,
            "district:{$toDistrictId}",
        ])));
    }

    /** @return list<string> */
    public static function districtMoveSubjects(District $district, ?int $fromZoneId, int $toZoneId): array
    {
        return array_values(array_unique(array_filter([
            "district:{$district->id}",
            ...array_map(fn ($id) => "church:{$id}", self::churchesEverIn($district->id)),
            $fromZoneId ? "zone:{$fromZoneId}" : null,
            "zone:{$toZoneId}",
        ])));
    }

    /** @return list<string> */
    public static function churchRetireSubjects(Church $church): array
    {
        $districts = array_map(fn ($span) => $span[2], StructureTimeline::churchSpans($church->id));
        $districts[] = (int) $church->district_id;

        return array_values(array_unique([
            "church:{$church->id}",
            ...array_map(fn ($id) => "district:{$id}", array_unique($districts)),
        ]));
    }

    /** @return list<string> */
    public static function districtRetireSubjects(District $district): array
    {
        $zones = array_map(fn ($span) => $span[2], StructureTimeline::districtSpans($district->id));
        $zones[] = (int) $district->zone_id;

        return array_values(array_unique([
            "district:{$district->id}",
            ...array_map(fn ($id) => "church:{$id}", self::churchesEverIn($district->id)),
            ...array_map(fn ($id) => "zone:{$id}", array_unique($zones)),
        ]));
    }

    /** @return list<string> */
    public static function zoneSubjects(Zone $zone): array
    {
        return ["zone:{$zone->id}"];
    }

    /** @return list<int> churches that have ever been placed in the district */
    public static function churchesEverIn(int $districtId): array
    {
        $ids = Church::query()->where('district_id', $districtId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (Church::query()->whereHas('placements', fn (Builder $q) => $q->where('district_id', $districtId))->pluck('id') as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    // ---- active children (L19) --------------------------------------------------------------------

    /**
     * Churches still listed in the district on the date or later.
     *
     * @return Collection<int, Church>
     */
    public static function activeChurchesFrom(District $district, string $on): Collection
    {
        $ids = [];
        foreach (Church::query()->whereIn('id', self::churchesEverIn($district->id))->get(['id', 'retired_on']) as $church) {
            if (self::listedFrom(StructureTimeline::churchSpans($church->id), $district->id, $church->retired_on?->toDateString(), $on)) {
                $ids[] = $church->id;
            }
        }

        return Church::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /** @return Collection<int, District> districts still listed in the zone on the date or later */
    public static function activeDistrictsFrom(Zone $zone, string $on): Collection
    {
        $candidates = District::query()->where('zone_id', $zone->id)
            ->orWhereHas('placements', fn (Builder $q) => $q->where('zone_id', $zone->id))
            ->get(['id', 'retired_on']);
        $ids = [];
        foreach ($candidates as $district) {
            if (self::listedFrom(StructureTimeline::districtSpans($district->id), $zone->id, $district->retired_on?->toDateString(), $on)) {
                $ids[] = $district->id;
            }
        }

        return District::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /** Is the item listed under $parent on some day from $on onwards? */
    private static function listedFrom(array $spans, int $parent, ?string $retired, string $on): bool
    {
        foreach ($spans as [$from, $to, $spanParent]) {
            if ($spanParent !== $parent || ($to !== null && $to <= $on)) {
                continue;
            }
            $start = max($from ?? $on, $on);
            $end = min($to ?? '9999-12-31', $retired ?? '9999-12-31');
            if ($start < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rows for previews and `date_too_early`: no report content, only what the report is.
     *
     * @param  Collection<int, Submission>  $submissions
     * @return list<array<string, mixed>>
     */
    public static function describe(Collection $submissions, ?string $how = null): array
    {
        $submissions = (new EloquentCollection($submissions->all()))->filter()->values();
        $submissions->loadMissing(['form:id,key,name,display_name', 'period:id,label', 'district:id,name', 'zone:id,name', 'church:id,name']);

        return $submissions->map(fn (Submission $s) => array_filter([
            'submission_id' => $s->id,
            'form' => ['key' => $s->form?->key, 'title' => $s->form?->displayName()],
            'period' => ['id' => $s->period_id, 'label' => $s->period?->label],
            'subject' => match ($s->subject_type) {
                'church' => ['type' => 'church', 'id' => $s->church_id, 'name' => $s->church?->name],
                'zone' => ['type' => 'zone', 'id' => $s->zone_id, 'name' => $s->zone?->name],
                default => ['type' => 'district', 'id' => $s->district_id, 'name' => $s->district?->name],
            },
            'status' => $s->status,
            'how' => $how,
        ], fn ($v) => $v !== null))->values()->all();
    }
}
