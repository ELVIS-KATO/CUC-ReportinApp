<?php

namespace App\Services\Structure;

use App\Models\Church;
use App\Models\ChurchPlacement;
use App\Models\District;
use App\Models\DistrictPlacement;
use App\Support\ConferenceClock;
use App\Support\CurrentConference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The conference's structure on a date (D29, L17, L19): which churches belong to a district and which
 * districts to a zone on any day. A church belongs to district D on T when its placement valid on T is
 * D and it is not retired on T (`retired_on` null or after T); districts and zones the same way. A
 * period lists what is listed on its start date; lists with no period use today.
 *
 * Scoped singleton: each conference's placements and retirement dates are read once per request (one
 * query) and forgotten whenever a church, district, zone, type or placement is saved. A church or
 * district without any placement row (written around the models) counts as placed in its current
 * parent since always.
 */
final class StructureTimeline
{
    /** Used when a conference has no periods yet. */
    public const EPOCH_FALLBACK = '2000-01-01';

    /**
     * @var array<int, array{churches: array<int, array{spans: list<array{0: ?string, 1: ?string, 2: int}>, retired: ?string}>,
     *                       districts: array<int, array{spans: list<array{0: ?string, 1: ?string, 2: int}>, retired: ?string}>,
     *                       zones: array<int, ?string>}>
     */
    private array $data = [];

    /** @var array<string, mixed> */
    private array $cache = [];

    /** @var array<int, string> */
    private array $epochs = [];

    /** True while StructureService writes placements itself (the model hooks stand aside). */
    public static bool $managing = false;

    /**
     * True during a batch of structure writes (the church import): saves still forget the memo, but
     * the epoch (it depends on periods only, which structure writes never change) is kept.
     */
    public static bool $batching = false;

    public static function instance(): self
    {
        return app(self::class);
    }

    public static function forget(): void
    {
        $self = self::instance();
        $self->data = [];
        $self->cache = [];
        if (! self::$batching) {
            $self->epochs = [];
        }
    }

    // ---- reads --------------------------------------------------------------------------------

    /** @return list<int> ids of the churches listed in the district on the date */
    public static function churchIds(int $districtId, string $on, ?int $conferenceId = null): array
    {
        $self = self::instance();
        $conferenceId = self::conference($conferenceId);
        $key = "c:{$conferenceId}:{$districtId}:{$on}";
        if (! array_key_exists($key, $self->cache)) {
            $ids = [];
            foreach ($self->load($conferenceId)['churches'] as $id => $church) {
                if (self::listed($church, $on) === $districtId) {
                    $ids[] = $id;
                }
            }
            $self->cache[$key] = $ids;
        }

        return $self->cache[$key];
    }

    /**
     * @param  iterable<int>  $districtIds
     * @return list<int> ids of the churches listed in any of the districts on the date
     */
    public static function churchIdsOf(iterable $districtIds, string $on, ?int $conferenceId = null): array
    {
        $ids = [];
        foreach ($districtIds as $districtId) {
            array_push($ids, ...self::churchIds((int) $districtId, $on, $conferenceId));
        }

        return array_values(array_unique($ids));
    }

    /** @return list<int> ids of the districts listed in the zone on the date */
    public static function districtIds(int $zoneId, string $on, ?int $conferenceId = null): array
    {
        $self = self::instance();
        $conferenceId = self::conference($conferenceId);
        $key = "d:{$conferenceId}:{$zoneId}:{$on}";
        if (! array_key_exists($key, $self->cache)) {
            $ids = [];
            foreach ($self->load($conferenceId)['districts'] as $id => $district) {
                if (self::listed($district, $on) === $zoneId) {
                    $ids[] = $id;
                }
            }
            $self->cache[$key] = $ids;
        }

        return $self->cache[$key];
    }

    /**
     * @param  iterable<int>  $zoneIds
     * @return list<int>
     */
    public static function districtIdsOf(iterable $zoneIds, string $on, ?int $conferenceId = null): array
    {
        $ids = [];
        foreach ($zoneIds as $zoneId) {
            array_push($ids, ...self::districtIds((int) $zoneId, $on, $conferenceId));
        }

        return array_values(array_unique($ids));
    }

    /** @return list<int> every district listed on the date (any zone) */
    public static function listedDistrictIds(string $on, ?int $conferenceId = null): array
    {
        $self = self::instance();
        $conferenceId = self::conference($conferenceId);
        $key = "ld:{$conferenceId}:{$on}";
        if (! array_key_exists($key, $self->cache)) {
            $ids = [];
            foreach ($self->load($conferenceId)['districts'] as $id => $district) {
                if (self::listed($district, $on) !== null) {
                    $ids[] = $id;
                }
            }
            $self->cache[$key] = $ids;
        }

        return $self->cache[$key];
    }

    /** @return list<int> every zone (and station) listed on the date */
    public static function listedZoneIds(string $on, ?int $conferenceId = null): array
    {
        $ids = [];
        foreach (self::instance()->load(self::conference($conferenceId))['zones'] as $id => $retired) {
            if ($retired === null || $retired > $on) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** The district the church is placed in on the date (retired or not), or null. */
    public static function districtOf(int $churchId, string $on, ?int $conferenceId = null): ?int
    {
        $church = self::instance()->load(self::conference($conferenceId))['churches'][$churchId] ?? null;

        return $church === null ? null : self::parentOn($church['spans'], $on);
    }

    /** The zone the district is placed in on the date (retired or not), or null. */
    public static function zoneOf(int $districtId, string $on, ?int $conferenceId = null): ?int
    {
        $district = self::instance()->load(self::conference($conferenceId))['districts'][$districtId] ?? null;

        return $district === null ? null : self::parentOn($district['spans'], $on);
    }

    public static function churchListed(int $churchId, string $on, ?int $conferenceId = null): bool
    {
        $church = self::instance()->load(self::conference($conferenceId))['churches'][$churchId] ?? null;

        return $church !== null && self::listed($church, $on) !== null;
    }

    public static function districtListed(int $districtId, string $on, ?int $conferenceId = null): bool
    {
        $district = self::instance()->load(self::conference($conferenceId))['districts'][$districtId] ?? null;

        return $district !== null && self::listed($district, $on) !== null;
    }

    public static function zoneListed(int $zoneId, string $on, ?int $conferenceId = null): bool
    {
        $zones = self::instance()->load(self::conference($conferenceId))['zones'];

        return array_key_exists($zoneId, $zones) && ($zones[$zoneId] === null || $zones[$zoneId] > $on);
    }

    /**
     * The church's district on each date range, oldest first.
     *
     * @return list<array{0: ?string, 1: ?string, 2: int}> [from (null = since always), to (exclusive, null = open), district id]
     */
    public static function churchSpans(int $churchId, ?int $conferenceId = null): array
    {
        return self::instance()->load(self::conference($conferenceId))['churches'][$churchId]['spans'] ?? [];
    }

    /** @return list<array{0: ?string, 1: ?string, 2: int}> */
    public static function districtSpans(int $districtId, ?int $conferenceId = null): array
    {
        return self::instance()->load(self::conference($conferenceId))['districts'][$districtId]['spans'] ?? [];
    }

    /**
     * Is the district listed on every day from $from on (not retired, and placed without a gap up
     * to an open end)? A church restored, created or moved into it from $from stays under a listed
     * district for good (L83).
     */
    public static function districtListedFrom(int $districtId, string $from, ?int $conferenceId = null): bool
    {
        $district = self::instance()->load(self::conference($conferenceId))['districts'][$districtId] ?? null;

        return $district !== null && $district['retired'] === null && self::coversFrom($district['spans'], $from);
    }

    /** Is the zone listed on every day from $from on (a zone has no placements: never retired after)? */
    public static function zoneListedFrom(int $zoneId, string $from, ?int $conferenceId = null): bool
    {
        $zones = self::instance()->load(self::conference($conferenceId))['zones'];

        return array_key_exists($zoneId, $zones) && $zones[$zoneId] === null;
    }

    /** The first day of the placement in force on the date (null: since always, or no placement). */
    public static function placementStart(array $spans, string $on): ?string
    {
        foreach ($spans as [$from, $to]) {
            if (($from === null || $from <= $on) && ($to === null || $on < $to)) {
                return $from;
            }
        }

        return null;
    }

    /** The first day of the conference's structure: its earliest period start (else 2000-01-01). */
    public static function epoch(?int $conferenceId = null): string
    {
        $self = self::instance();
        $conferenceId = self::conference($conferenceId);

        return $self->epochs[$conferenceId] ??= (string) (DB::table('periods')->where('conference_id', $conferenceId)
            ->whereNull('deleted_at')->min('starts_on') ?? self::EPOCH_FALLBACK);
    }

    public static function today(?int $conferenceId = null): string
    {
        return ConferenceClock::today(self::conference($conferenceId));
    }

    // ---- model hooks --------------------------------------------------------------------------

    /** A new church starts with one open placement (from its `placementFrom`, else the epoch). */
    public static function placeNewChurch(Church $church): void
    {
        if (self::$managing || ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->exists()) {
            return;
        }
        ChurchPlacement::withoutGlobalScope('conference')->create([
            'conference_id' => $church->conference_id, 'church_id' => $church->id, 'district_id' => $church->district_id,
            'from_date' => $church->placementFrom ?? self::epoch($church->conference_id), 'to_date' => null,
        ]);
    }

    public static function placeNewDistrict(District $district): void
    {
        if (self::$managing || DistrictPlacement::withoutGlobalScope('conference')->where('district_id', $district->id)->exists()) {
            return;
        }
        DistrictPlacement::withoutGlobalScope('conference')->create([
            'conference_id' => $district->conference_id, 'district_id' => $district->id, 'zone_id' => $district->zone_id,
            'from_date' => $district->placementFrom ?? self::epoch($district->conference_id), 'to_date' => null,
        ]);
    }

    /**
     * `district_id` written around StructureService (seeders, scripts): the placement in force today
     * (else the latest) is corrected to it, so the current column and the timeline never disagree.
     */
    public static function followCurrentChurch(Church $church): void
    {
        if (self::$managing) {
            return;
        }
        self::correct(ChurchPlacement::withoutGlobalScope('conference')->where('church_id', $church->id)->orderBy('from_date')->get(),
            'district_id', (int) $church->district_id, ConferenceClock::today($church->conference_id));
    }

    public static function followCurrentDistrict(District $district): void
    {
        if (self::$managing) {
            return;
        }
        self::correct(DistrictPlacement::withoutGlobalScope('conference')->where('district_id', $district->id)->orderBy('from_date')->get(),
            'zone_id', (int) $district->zone_id, ConferenceClock::today($district->conference_id));
    }

    // ---- internals ----------------------------------------------------------------------------

    /** @param Collection<int, ChurchPlacement|DistrictPlacement> $rows */
    private static function correct($rows, string $column, int $parent, string $today): void
    {
        $current = $rows->first(fn ($p) => $p->from_date->toDateString() <= $today
            && ($p->to_date === null || $p->to_date->toDateString() > $today)) ?? $rows->last();
        if ($current !== null && (int) $current->{$column} !== $parent) {
            $current->update([$column => $parent]);
        }
    }

    /** The parent id the item is listed under on the date, or null (no placement, or retired). */
    private static function listed(array $item, string $on): ?int
    {
        if ($item['retired'] !== null && $item['retired'] <= $on) {
            return null;
        }

        return self::parentOn($item['spans'], $on);
    }

    /** @param list<array{0: ?string, 1: ?string, 2: int}> $spans */
    private static function parentOn(array $spans, string $on): ?int
    {
        foreach ($spans as [$from, $to, $parent]) {
            if (($from === null || $from <= $on) && ($to === null || $on < $to)) {
                return $parent;
            }
        }

        return null;
    }

    /** @param list<array{0: ?string, 1: ?string, 2: int}> $spans placed without a gap from $from to an open end */
    private static function coversFrom(array $spans, string $from): bool
    {
        $day = $from;
        foreach ($spans as [$f, $t]) {
            if ($t !== null && $t <= $day) {
                continue;
            }
            if ($f !== null && $f > $day) {
                return false;
            }
            if ($t === null) {
                return true;
            }
            $day = $t;
        }

        return false;
    }

    private static function conference(?int $conferenceId): int
    {
        return $conferenceId ?? (int) app(CurrentConference::class)->id();
    }

    /** One query for the conference's churches, districts (with their placements) and zones. */
    private function load(int $conferenceId): array
    {
        if (isset($this->data[$conferenceId])) {
            return $this->data[$conferenceId];
        }
        $churches = DB::table('churches as c')
            ->leftJoin('church_placements as cp', fn ($j) => $j->on('cp.church_id', '=', 'c.id')->whereNull('cp.deleted_at'))
            ->where('c.conference_id', $conferenceId)->whereNull('c.deleted_at')
            ->selectRaw("'c' as k, c.id as id, coalesce(cp.district_id, c.district_id) as parent, cp.from_date as f, cp.to_date as t, c.retired_on as r");
        $districts = DB::table('districts as d')
            ->leftJoin('district_placements as dp', fn ($j) => $j->on('dp.district_id', '=', 'd.id')->whereNull('dp.deleted_at'))
            ->where('d.conference_id', $conferenceId)->whereNull('d.deleted_at')
            ->selectRaw("'d' as k, d.id as id, coalesce(dp.zone_id, d.zone_id) as parent, dp.from_date as f, dp.to_date as t, d.retired_on as r");
        $zones = DB::table('zones as z')
            ->where('z.conference_id', $conferenceId)->whereNull('z.deleted_at')
            ->selectRaw("'z' as k, z.id as id, null as parent, null as f, null as t, z.retired_on as r");

        $data = ['churches' => [], 'districts' => [], 'zones' => []];
        foreach ($churches->unionAll($districts)->unionAll($zones)->get() as $row) {
            $id = (int) $row->id;
            $retired = $row->r === null ? null : substr((string) $row->r, 0, 10);
            if ($row->k === 'z') {
                $data['zones'][$id] = $retired;

                continue;
            }
            $bucket = $row->k === 'c' ? 'churches' : 'districts';
            $data[$bucket][$id] ??= ['spans' => [], 'retired' => $retired];
            $data[$bucket][$id]['spans'][] = [
                $row->f === null ? null : substr((string) $row->f, 0, 10),
                $row->t === null ? null : substr((string) $row->t, 0, 10),
                (int) $row->parent,
            ];
        }
        foreach (['churches', 'districts'] as $bucket) {
            foreach ($data[$bucket] as &$item) {
                usort($item['spans'], fn ($a, $b) => strcmp((string) $a[0], (string) $b[0]));
            }
            unset($item);
        }

        return $this->data[$conferenceId] = $data;
    }
}
