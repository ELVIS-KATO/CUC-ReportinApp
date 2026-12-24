<?php

namespace App\Services\Structure;

use App\Exceptions\AppException;
use App\Models\Church;
use App\Models\ChurchPlacement;
use App\Models\District;
use App\Models\DistrictPlacement;
use App\Models\Posting;
use App\Models\StructureType;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Services\AuditLogger;
use App\Support\CurrentConference;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Every change to CUC's structure (D29, D31, D38, D42, L17–L22): zones and stations, districts,
 * churches and types are created, edited, moved from a date, retired and restored here, each change
 * audited with before and after (L21). Controllers validate the input shape; this class enforces the
 * rules (the date rule, active children, names, types) and makes drafts follow (L66).
 */
final class StructureService
{
    /** Fields audited for each kind (changed ones only). */
    private const ZONE_FIELDS = ['code', 'name', 'type', 'sort', 'retired_on'];

    private const DISTRICT_FIELDS = ['name', 'type', 'zone_id', 'retired_on'];

    private const CHURCH_FIELDS = ['name', 'type', 'sort', 'location', 'contact_name', 'contact_phone', 'contact_email', 'district_id', 'retired_on'];

    private const TYPE_FIELDS = ['name', 'sort', 'retired_on'];

    /** Church type keys that name a count of their own (`church_count.congregations`, L82). */
    private const RESERVED_CHURCH_TYPE_KEYS = ['congregations'];

    // ---- types ----------------------------------------------------------------------------------

    /**
     * A type may be chosen when it exists for the level and is not retired today; the record's own
     * current type is always accepted (a retired type stays on the records that have it, D42).
     */
    public static function assertTypeChoosable(string $level, ?string $key, ?string $current = null, string $field = 'type'): void
    {
        if ($key === null || $key === $current) {
            return;
        }
        $type = StructureType::query()->where('level', $level)->where('key', $key)->first();
        if (! $type) {
            throw ValidationException::withMessages([$field => 'The selected type is not valid.']);
        }
        if ($type->isRetiredOn(StructureTimeline::today())) {
            throw AppException::invalid('type_retired', $field);
        }
    }

    /** @param array{level: string, key: string, name: string, sort?: ?int} $input */
    public static function createType(array $input, User $by): StructureType
    {
        if ($input['level'] === 'church' && in_array($input['key'], self::RESERVED_CHURCH_TYPE_KEYS, true)) {
            throw ValidationException::withMessages(['key' => 'This key is reserved.']);
        }
        $taken = StructureType::query()->withTrashed()->where('level', $input['level'])->where('key', $input['key'])->exists();
        if ($taken) {
            throw AppException::invalid('type_key_taken', 'key');
        }
        $type = StructureType::query()->create([
            'level' => $input['level'], 'key' => $input['key'], 'name' => $input['name'],
            'sort' => $input['sort'] ?? ((int) StructureType::query()->where('level', $input['level'])->max('sort') + 1),
        ]);
        self::audit('structure_type.create', $type, $by, [], self::snapshot($type, ['level', 'key', ...self::TYPE_FIELDS]));

        return $type;
    }

    public static function updateType(StructureType $type, array $input, User $by): StructureType
    {
        $before = self::snapshot($type, self::TYPE_FIELDS);
        $type->fill(array_intersect_key($input, array_flip(['name', 'sort'])))->save();
        self::auditChange('structure_type.update', $type, $by, $before, self::snapshot($type, self::TYPE_FIELDS));

        return $type;
    }

    public static function retireType(StructureType $type, User $by): StructureType
    {
        if ($type->retired_on !== null) {
            throw AppException::invalid('already_retired');
        }
        $type->retired_on = StructureTimeline::today();
        $type->save();
        self::audit('structure_type.retire', $type, $by, ['retired_on' => null], ['retired_on' => $type->retired_on->toDateString()]);

        return $type;
    }

    public static function restoreType(StructureType $type, User $by): StructureType
    {
        if ($type->retired_on === null) {
            throw AppException::invalid('not_retired');
        }
        $before = $type->retired_on->toDateString();
        $type->retired_on = null;
        $type->save();
        self::audit('structure_type.restore', $type, $by, ['retired_on' => $before], ['retired_on' => null]);

        return $type;
    }

    // ---- zones ----------------------------------------------------------------------------------

    /** @return array{0: Zone, 1: list<string>} */
    public static function createZone(array $input, User $by): array
    {
        $code = strtoupper($input['code']);
        if (Zone::query()->where('code', $code)->exists()) {
            throw AppException::invalid('zone_code_taken', 'code');
        }
        $warnings = self::stationWarnings($input['type'], null, (bool) ($input['acknowledge_warnings'] ?? false));
        $zone = Zone::query()->create([
            'code' => $code, 'name' => $input['name'], 'type' => $input['type'],
            'sort' => $input['sort'] ?? ((int) Zone::query()->max('sort') + 1),
        ]);
        self::audit('zone.create', $zone, $by, [], self::snapshot($zone, self::ZONE_FIELDS), ['warnings' => $warnings]);

        return [$zone, $warnings];
    }

    /** @return array{0: Zone, 1: list<string>} */
    public static function updateZone(Zone $zone, array $input, User $by): array
    {
        $before = self::snapshot($zone, self::ZONE_FIELDS);
        if (isset($input['code'])) {
            $input['code'] = strtoupper($input['code']);
            if (Zone::query()->where('code', $input['code'])->whereKeyNot($zone->id)->exists()) {
                throw AppException::invalid('zone_code_taken', 'code');
            }
        }
        $warnings = self::stationWarnings($input['type'] ?? $zone->type, $zone, (bool) ($input['acknowledge_warnings'] ?? false));
        $zone->fill(array_intersect_key($input, array_flip(['code', 'name', 'type', 'sort'])))->save();
        self::auditChange('zone.update', $zone, $by, $before, self::snapshot($zone, self::ZONE_FIELDS), ['warnings' => $warnings]);

        return [$zone, $warnings];
    }

    /**
     * L22: more than one station is allowed but warned (D31 style): 409 structure_warnings until the
     * IT admin acknowledges it.
     *
     * @return list<string>
     */
    private static function stationWarnings(string $type, ?Zone $self, bool $acknowledged): array
    {
        if ($type !== 'station' || ($self !== null && $self->type === 'station')) {
            return [];
        }
        $today = StructureTimeline::today();
        $others = Zone::query()->where('type', 'station')->when($self, fn ($q) => $q->whereKeyNot($self->id))->get()
            ->reject(fn (Zone $z) => $z->isRetiredOn($today));
        if ($others->isEmpty()) {
            return [];
        }
        if (! $acknowledged) {
            throw AppException::conflict('structure_warnings', ['warnings' => ['multiple_stations']]);
        }

        return ['multiple_stations'];
    }

    // ---- districts ------------------------------------------------------------------------------

    public static function createDistrict(array $input, User $by): District
    {
        $zone = Zone::query()->find((int) $input['zone_id']) ?? throw ValidationException::withMessages(['zone_id' => 'The selected zone is not valid.']);
        $from = $input['from_date'] ?? StructureTimeline::epoch();
        // The zone stays listed for as long as the district may be (L83).
        if (! StructureTimeline::zoneListedFrom($zone->id, $from)) {
            throw AppException::invalid('parent_retired', 'zone_id');
        }
        self::assertTypeChoosable('district', $input['type'] ?? null);
        self::assertDistrictNameFree($zone->id, $input['name']);

        $district = new District(['zone_id' => $zone->id, 'name' => $input['name'], 'type' => $input['type'] ?? null]);
        $district->placementFrom = $from;
        $district->save();
        self::audit('district.create', $district, $by, [], self::snapshot($district, self::DISTRICT_FIELDS), ['from_date' => $from]);

        return $district;
    }

    public static function updateDistrict(District $district, array $input, User $by, string $via = 'admin'): District
    {
        $before = self::snapshot($district, self::DISTRICT_FIELDS);
        if (array_key_exists('type', $input)) {
            self::assertTypeChoosable('district', $input['type'], $district->type);
        }
        if (isset($input['name']) && $input['name'] !== $district->name) {
            // Unique in every zone it is placed in from today on: its zone and a pending move's.
            foreach (self::parentsFromToday(StructureTimeline::districtSpans($district->id), (int) $district->zone_id) as $zoneId) {
                self::assertDistrictNameFree($zoneId, $input['name'], $district->id);
            }
        }
        $district->fill(array_intersect_key($input, array_flip(['name', 'type'])))->save();
        self::auditChange('district.update', $district, $by, $before, self::snapshot($district, self::DISTRICT_FIELDS), ['via' => $via]);

        return $district;
    }

    private static function assertDistrictNameFree(int $zoneId, string $name, ?int $exceptId = null): void
    {
        if (self::districtNameTaken($zoneId, $name, $exceptId)) {
            throw AppException::invalid('district_name_taken', 'name');
        }
    }

    /** Taken in the zone: by its districts today or any moving in later (retired included). */
    private static function districtNameTaken(int $zoneId, string $name, ?int $exceptId = null): bool
    {
        $today = StructureTimeline::today();

        return District::query()->where('name', $name)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q->where('zone_id', $zoneId)
                ->orWhereHas('placements', fn ($p) => $p->where('zone_id', $zoneId)->where('from_date', '>', $today)))
            ->exists();
    }

    /**
     * The parents an item is placed under from today on: its current one and those of placements
     * still to come (a pending move).
     *
     * @param  list<array{0: ?string, 1: ?string, 2: int}>  $spans
     * @return list<int>
     */
    private static function parentsFromToday(array $spans, int $current): array
    {
        $today = StructureTimeline::today();
        $ids = [$current];
        foreach ($spans as [, $to, $parent]) {
            if ($to === null || $to > $today) {
                $ids[] = $parent;
            }
        }

        return array_values(array_unique($ids));
    }

    // ---- churches -------------------------------------------------------------------------------

    /** $retired: phase 1 `active: false` on create, retired from its first day (never listed). */
    public static function createChurch(array $input, User $by, string $via = 'admin', bool $retired = false): Church
    {
        $district = District::query()->find((int) $input['district_id'])
            ?? throw ValidationException::withMessages(['district_id' => 'The selected district is not valid.']);
        $today = StructureTimeline::today();
        $from = $input['from_date'] ?? StructureTimeline::epoch();
        // A listed church stays under a listed district (L83): one retiring later is refused too.
        $listed = match (true) {
            $retired => ! $district->isRetiredOn($today),
            isset($input['from_date']) => StructureTimeline::districtListedFrom($district->id, $from),
            default => $district->retired_on === null,
        };
        if (! $listed) {
            throw AppException::invalid('parent_retired', 'district_id');
        }
        self::assertTypeChoosable('church', $input['type']);
        self::assertChurchNameFree($district->id, $input['name']);
        $details = self::churchDetails($input);

        return DB::transaction(function () use ($district, $input, $details, $from, $retired, $by, $via) {
            $church = new Church([
                'district_id' => $district->id, 'name' => $input['name'], 'type' => $input['type'],
                'sort' => $input['sort'] ?? 0, ...$details,
            ]);
            $church->placementFrom = $from;
            if ($retired) {
                $church->retired_on = $from;
            }
            $church->save();
            $drafts = $retired ? [] : StructureDrafts::ensureRows($church, $from);
            self::audit('church.create', $church, $by, [], self::snapshot($church, self::CHURCH_FIELDS),
                ['name' => $church->name, 'from_date' => $from, 'via' => $via, 'drafts' => $drafts]);

            return $church->refresh();
        });
    }

    /** Name, type, sort, location and contacts. Moving and retiring have their own methods. */
    public static function updateChurch(Church $church, array $input, User $by, string $via = 'admin'): Church
    {
        $before = self::snapshot($church, self::CHURCH_FIELDS);
        if (array_key_exists('type', $input)) {
            self::assertTypeChoosable('church', $input['type'], $church->type);
        }
        if (isset($input['name']) && $input['name'] !== $church->name) {
            // Unique in every district it is placed in from today on: its district and a pending move's.
            foreach (self::parentsFromToday(StructureTimeline::churchSpans($church->id), (int) $church->district_id) as $districtId) {
                self::assertChurchNameFree($districtId, $input['name'], $church->id);
            }
        }
        $fields = array_intersect_key($input, array_flip(['name', 'type', 'sort'])) + self::churchDetails($input);
        $church->fill($fields)->save();
        self::auditChange('church.update', $church, $by, $before, self::snapshot($church, self::CHURCH_FIELDS),
            ['changed' => array_keys($fields), 'via' => $via]);

        return $church;
    }

    /** @return array<string, ?string> the location and contact fields present in the input ("" clears) */
    private static function churchDetails(array $input): array
    {
        $out = [];
        foreach (['location', 'contact_name', 'contact_email'] as $field) {
            if (array_key_exists($field, $input)) {
                $out[$field] = ($input[$field] ?? '') === '' ? null : trim((string) $input[$field]);
            }
        }
        if (array_key_exists('contact_phone', $input)) {
            $phone = trim((string) ($input['contact_phone'] ?? ''));
            $out['contact_phone'] = $phone === '' ? null : (Phone::normalize($phone) ?? throw AppException::invalid('invalid_phone', 'contact_phone'));
        }
        if (isset($out['contact_email'])) {
            $out['contact_email'] = mb_strtolower($out['contact_email']);
        }

        return $out;
    }

    /** Unique in the district: its churches today and any moving in later. */
    public static function assertChurchNameFree(int $districtId, string $name, ?int $exceptId = null): void
    {
        if (self::churchNameTaken($districtId, $name, $exceptId)) {
            throw AppException::invalid('church_name_taken', 'name');
        }
    }

    private static function churchNameTaken(int $districtId, string $name, ?int $exceptId = null): bool
    {
        $today = StructureTimeline::today();

        return Church::query()->where('name', $name)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q->where('district_id', $districtId)
                ->orWhereHas('placements', fn ($p) => $p->where('district_id', $districtId)->where('from_date', '>', $today)))
            ->exists();
    }

    // ---- moves ----------------------------------------------------------------------------------

    /** @return array{preview: array<string, mixed>, error: ?AppException} */
    public static function planChurchMove(Church $church, int $toDistrictId, string $from): array
    {
        $today = StructureTimeline::today();
        $to = District::query()->find($toDistrictId);
        $spans = StructureTimeline::churchSpans($church->id);
        $fromDistrictId = StructureTimeline::districtOf($church->id, $from) ?? (int) $church->district_id;
        $fromDistrict = District::query()->find($fromDistrictId);
        $subjects = StructureRules::churchMoveSubjects($church, $fromDistrictId, $toDistrictId);
        $minDate = StructureRules::minDate($subjects, StructureRules::placementFloor($spans));
        $blocked = StructureRules::sentReports($subjects, $from)->limit(10)->get();
        $sentQuery = StructureRules::sentReports(["church:{$church->id}", "district:{$fromDistrictId}"]);

        $error = match (true) {
            ! $to => ValidationException::withMessages(['district_id' => 'The selected district is not valid.']),
            $church->isRetiredOn($from) => AppException::invalid('item_retired'),
            $fromDistrictId === $toDistrictId => AppException::invalid('same_parent', 'district_id'),
            ! StructureTimeline::districtListedFrom($toDistrictId, $from) => AppException::invalid('parent_retired', 'district_id'),
            $from < $minDate || $blocked->isNotEmpty() => self::tooEarly($minDate, $blocked),
            self::churchNameTaken($toDistrictId, $church->name, $church->id) => AppException::invalid('church_name_taken', 'name'),
            default => null,
        };

        $plan = StructureDrafts::churchMovePlan($church, $spans, $from);
        $earlier = StructureRules::drafts(["church:{$church->id}"], null, $from)->get();
        $postings = Posting::query()->current()->where('church_id', $church->id)->with('user:id,name')->get()
            ->filter(fn (Posting $p) => $p->district_id !== null && (int) $p->district_id !== $toDistrictId)
            ->map(fn (Posting $p) => ['posting_id' => $p->id, 'user' => $p->user?->name, 'position' => $p->position, 'code' => 'church_outside_district'])
            ->values()->all();

        return ['error' => $error, 'preview' => [
            'item' => ['kind' => 'church', 'id' => $church->id, 'name' => $church->name],
            'from' => $fromDistrict ? ['id' => $fromDistrict->id, 'name' => $fromDistrict->name] : null,
            'to' => $to ? ['id' => $to->id, 'name' => $to->name] : null,
            'from_date' => $from,
            'min_date' => $minDate,
            'suggested_date' => StructureRules::suggestedDate($minDate),
            'allowed' => $error === null,
            'refusal' => $error instanceof AppException ? $error->errorCode : ($error ? 'validation_failed' : null),
            'applies' => $from <= $today ? 'now' : 'on_date',
            'moves' => ['drafts' => self::described($plan)],
            'stays' => [
                'sent' => ['count' => (clone $sentQuery)->count(), 'items' => StructureRules::describe($sentQuery->limit(10)->get())],
                'earlier_drafts' => ['count' => $earlier->count(), 'items' => StructureRules::describe($earlier->take(10))],
            ],
            'blocked_by' => StructureRules::describe($blocked),
            'postings' => $postings,
        ]];
    }

    /**
     * Move a church to another district from a date (L17, L18).
     *
     * @return array{church: Church, applied: bool, preview: array<string, mixed>}
     */
    public static function moveChurch(Church $church, int $toDistrictId, string $from, User $by, string $action = 'church.move', array $meta = []): array
    {
        return DB::transaction(function () use ($church, $toDistrictId, $from, $by, $action, $meta) {
            $church = Church::query()->lockForUpdate()->findOrFail($church->id);
            ['preview' => $preview, 'error' => $error] = self::planChurchMove($church, $toDistrictId, $from);
            if ($error) {
                throw $error;
            }
            $oldSpans = StructureTimeline::churchSpans($church->id);
            $beforeDistrict = (int) $church->district_id;
            $applied = $from <= StructureTimeline::today();

            self::managed(function () use ($church, $toDistrictId, $from, $by, $applied) {
                self::cut(ChurchPlacement::class, 'church_id', $church->id, 'district_id', $from, $toDistrictId, $church->conference_id, $by);
                if ($applied && (int) $church->district_id !== $toDistrictId) {
                    $church->district_id = $toDistrictId;
                    $church->save();
                }
            });
            $drafts = StructureDrafts::churchMoved($church, $oldSpans, $toDistrictId, $from);
            $fromDistrictId = $preview['from']['id'] ?? $beforeDistrict;
            self::audit($action, $church, $by,
                ['district_id' => $fromDistrictId, 'district' => $preview['from']['name'] ?? null],
                ['district_id' => $toDistrictId, 'district' => $preview['to']['name'] ?? null],
                ['from_date' => $from, 'applies' => $applied ? 'now' : 'on_date', 'drafts' => $drafts, ...$meta]);

            return ['church' => $church->refresh(), 'applied' => $applied, 'preview' => $preview];
        });
    }

    /** @return array{preview: array<string, mixed>, error: ?AppException} */
    public static function planDistrictMove(District $district, int $toZoneId, string $from): array
    {
        $today = StructureTimeline::today();
        $to = Zone::query()->find($toZoneId);
        $spans = StructureTimeline::districtSpans($district->id);
        $fromZoneId = StructureTimeline::zoneOf($district->id, $from) ?? (int) $district->zone_id;
        $fromZone = Zone::query()->find($fromZoneId);
        $subjects = StructureRules::districtMoveSubjects($district, $fromZoneId, $toZoneId);
        $minDate = StructureRules::minDate($subjects, StructureRules::placementFloor($spans));
        $blocked = StructureRules::sentReports($subjects, $from)->limit(10)->get();
        $sentQuery = StructureRules::sentReports(["district:{$district->id}", "zone:{$fromZoneId}"]);

        $error = match (true) {
            ! $to => ValidationException::withMessages(['zone_id' => 'The selected zone is not valid.']),
            $district->isRetiredOn($from) => AppException::invalid('item_retired'),
            $fromZoneId === $toZoneId => AppException::invalid('same_parent', 'zone_id'),
            ! StructureTimeline::zoneListedFrom($toZoneId, $from) => AppException::invalid('parent_retired', 'zone_id'),
            $from < $minDate || $blocked->isNotEmpty() => self::tooEarly($minDate, $blocked),
            self::districtNameTaken($toZoneId, $district->name, $district->id) => AppException::invalid('district_name_taken', 'name'),
            default => null,
        };

        $churchIds = StructureRules::churchesEverIn($district->id);
        $moves = StructureRules::drafts(['district:'.$district->id, ...array_map(fn ($id) => "church:{$id}", $churchIds)], $from)->get();
        $earlier = StructureRules::drafts(["district:{$district->id}"], null, $from)->get();

        return ['error' => $error, 'preview' => [
            'item' => ['kind' => 'district', 'id' => $district->id, 'name' => $district->name],
            'from' => $fromZone ? ['id' => $fromZone->id, 'name' => $fromZone->name] : null,
            'to' => $to ? ['id' => $to->id, 'name' => $to->name] : null,
            'from_date' => $from,
            'min_date' => $minDate,
            'suggested_date' => StructureRules::suggestedDate($minDate),
            'allowed' => $error === null,
            'refusal' => $error instanceof AppException ? $error->errorCode : ($error ? 'validation_failed' : null),
            'applies' => $from <= $today ? 'now' : 'on_date',
            'moves' => ['drafts' => ['count' => $moves->count(), 'items' => StructureRules::describe($moves->take(10), 'subject')]],
            'stays' => [
                'sent' => ['count' => (clone $sentQuery)->count(), 'items' => StructureRules::describe($sentQuery->limit(10)->get())],
                'earlier_drafts' => ['count' => $earlier->count(), 'items' => StructureRules::describe($earlier->take(10))],
            ],
            'blocked_by' => StructureRules::describe($blocked),
            'postings' => [],
            'children' => ['churches' => count(StructureTimeline::churchIds($district->id, max($from, $today)))],
        ]];
    }

    /** @return array{district: District, applied: bool, preview: array<string, mixed>} */
    public static function moveDistrict(District $district, int $toZoneId, string $from, User $by): array
    {
        return DB::transaction(function () use ($district, $toZoneId, $from, $by) {
            $district = District::query()->lockForUpdate()->findOrFail($district->id);
            ['preview' => $preview, 'error' => $error] = self::planDistrictMove($district, $toZoneId, $from);
            if ($error) {
                throw $error;
            }
            $applied = $from <= StructureTimeline::today();
            self::managed(function () use ($district, $toZoneId, $from, $by, $applied) {
                self::cut(DistrictPlacement::class, 'district_id', $district->id, 'zone_id', $from, $toZoneId, $district->conference_id, $by);
                if ($applied && (int) $district->zone_id !== $toZoneId) {
                    $district->zone_id = $toZoneId;
                    $district->save();
                }
            });
            $drafts = StructureDrafts::districtMoved($district, $from);
            self::audit('district.move', $district, $by,
                ['zone_id' => $preview['from']['id'] ?? null, 'zone' => $preview['from']['name'] ?? null],
                ['zone_id' => $toZoneId, 'zone' => $preview['to']['name'] ?? null],
                ['from_date' => $from, 'applies' => $applied ? 'now' : 'on_date', 'drafts' => $drafts]);

            return ['district' => $district->refresh(), 'applied' => $applied, 'preview' => $preview];
        });
    }

    // ---- retire and restore ---------------------------------------------------------------------

    /** @return array{preview: array<string, mixed>, error: ?AppException} */
    public static function planRetire(Zone|District|Church $item, string $on): array
    {
        [$kind, $subjects, $floor] = self::retireContext($item);
        $minDate = StructureRules::minDate($subjects, $floor);
        $blocked = StructureRules::sentReports($subjects, $on)->limit(10)->get();
        $children = match (true) {
            $item instanceof Zone => StructureRules::activeDistrictsFrom($item, $on)->map(fn ($d) => ['kind' => 'district', 'id' => $d->id, 'name' => $d->name]),
            $item instanceof District => StructureRules::activeChurchesFrom($item, $on)->map(fn ($c) => ['kind' => 'church', 'id' => $c->id, 'name' => $c->name]),
            default => collect(),
        };
        $drafts = $item instanceof Church
            ? collect(StructureDrafts::churchLeaves($item, StructureTimeline::churchSpans($item->id), $on, true))
            : collect();
        $found = $drafts->isEmpty() ? collect() : Submission::query()->whereIn('id', $drafts->pluck('submission_id'))->get()->keyBy('id');
        $draftRows = $item instanceof Church
            ? self::described($drafts->map(fn ($row) => [$found->get($row['submission_id']), 'row'])->filter(fn ($p) => $p[0] !== null)->values())
            : (function () use ($kind, $item, $on) {
                $own = StructureRules::drafts(["{$kind}:{$item->id}"], $on)->get();

                return ['count' => $own->count(), 'items' => StructureRules::describe($own->take(10), 'subject')];
            })();

        // Retired from a later date: the date may move earlier (it is retired on or before $on otherwise).
        $error = match (true) {
            $item->retired_on !== null && $item->retired_on->toDateString() <= $on => AppException::invalid('already_retired'),
            $on < $minDate || $blocked->isNotEmpty() => self::tooEarly($minDate, $blocked),
            $children->isNotEmpty() => new AppException(422, 'has_active_children', details: ['count' => $children->count(), 'items' => $children->take(10)->values()->all()]),
            default => null,
        };

        return ['error' => $error, 'preview' => [
            'item' => ['kind' => $kind, 'id' => $item->id, 'name' => $item->name],
            'retired_on' => $on,
            'min_date' => $minDate,
            'suggested_date' => StructureRules::suggestedDate($minDate),
            'allowed' => $error === null,
            'refusal' => $error?->errorCode,
            'blocked_by' => StructureRules::describe($blocked),
            'active_children' => ['count' => $children->count(), 'items' => $children->take(10)->values()->all()],
            'drafts' => $draftRows,
        ]];
    }

    public static function retire(Zone|District|Church $item, string $on, User $by, string $via = 'admin'): Zone|District|Church
    {
        return DB::transaction(function () use ($item, $on, $by, $via) {
            $item = $item::query()->lockForUpdate()->findOrFail($item->id);
            ['error' => $error] = self::planRetire($item, $on);
            if ($error) {
                throw $error;
            }
            $before = $item->retired_on?->toDateString();
            $item->retired_on = $on;
            $item->save();
            $drafts = $item instanceof Church ? StructureDrafts::churchLeaves($item, StructureTimeline::churchSpans($item->id), $on) : [];
            self::audit(self::kindOf($item).'.retire', $item, $by, ['retired_on' => $before], ['retired_on' => $on],
                ['via' => $via, 'drafts' => $drafts]);

            return $item->refresh();
        });
    }

    /**
     * Phase 1 `active: false` (PUT /churches, the import's `active` column; L63): retired from
     * `suggested_date`. A church retired from a later date has that date moved to `suggested_date`;
     * one already retired on or before it is left as it is.
     */
    public static function retireFromSuggested(Church $church, User $by, string $via): Church
    {
        $on = self::planRetire($church, StructureTimeline::today())['preview']['suggested_date'];
        if ($church->retired_on !== null && $church->retired_on->toDateString() <= $on) {
            return $church;
        }

        return self::retire($church, $on, $by, $via);
    }

    /** The earliest date a retired item may be listed again. */
    public static function restoreMinDate(Zone|District|Church $item): string
    {
        [, $subjects] = self::retireContext($item);

        return StructureRules::minDate($subjects, $item->retired_on?->toDateString() ?? StructureTimeline::epoch());
    }

    public static function restore(Zone|District|Church $item, ?string $from, User $by, string $via = 'admin'): Zone|District|Church
    {
        return DB::transaction(function () use ($item, $from, $by, $via) {
            $item = $item::query()->lockForUpdate()->findOrFail($item->id);
            if ($item->retired_on === null) {
                throw AppException::invalid('not_retired');
            }
            $retiredOn = $item->retired_on->toDateString();
            $kind = self::kindOf($item);
            // Retired from a later date: nothing has changed yet, so restoring cancels it (L86).
            if ($retiredOn > StructureTimeline::today()) {
                return self::cancelRetirement($item, $retiredOn, $by, $via);
            }
            if ($item instanceof Zone) {
                $item->retired_on = null;
                $item->save();
                self::audit('zone.restore', $item, $by, ['retired_on' => $retiredOn], ['retired_on' => null], ['via' => $via]);

                return $item->refresh();
            }

            [, $subjects] = self::retireContext($item);
            $minDate = self::restoreMinDate($item);
            $from ??= $minDate;
            $blocked = StructureRules::sentReports($subjects, $from)->limit(10)->get();
            if ($from < $minDate || $blocked->isNotEmpty()) {
                throw self::tooEarly($minDate, $blocked);
            }
            $isChurch = $item instanceof Church;
            $spans = $isChurch ? StructureTimeline::churchSpans($item->id) : StructureTimeline::districtSpans($item->id);
            $parent = self::spanParent($spans, $retiredOn) ?? (int) ($isChurch ? $item->district_id : $item->zone_id);
            // Listed again for good: under a parent listed on every day from then on (L83).
            $parentListed = $isChurch ? StructureTimeline::districtListedFrom($parent, $from) : StructureTimeline::zoneListedFrom($parent, $from);
            if (! $parentListed) {
                throw AppException::invalid('parent_retired');
            }

            self::managed(function () use ($item, $isChurch, $from, $retiredOn, $parent, $by) {
                if ($from > $retiredOn) {
                    [$model, $owner, $column] = $isChurch
                        ? [ChurchPlacement::class, 'church_id', 'district_id']
                        : [DistrictPlacement::class, 'district_id', 'zone_id'];
                    self::cut($model, $owner, $item->id, $column, $retiredOn, null, $item->conference_id, $by);
                    self::cut($model, $owner, $item->id, $column, $from, $parent, $item->conference_id, $by);
                }
                $item->retired_on = null;
                $column = $isChurch ? 'district_id' : 'zone_id';
                if ($from <= StructureTimeline::today()) {
                    $item->{$column} = $parent;
                }
                $item->save();
            });
            $drafts = $isChurch ? StructureDrafts::ensureRows($item, $from) : [];
            self::audit("{$kind}.restore", $item, $by, ['retired_on' => $retiredOn], ['retired_on' => null],
                ['from_date' => $from, 'via' => $via, 'drafts' => $drafts]);

            return $item->refresh();
        });
    }

    /**
     * L86: a retirement dated in the future is cancelled. No date rule (no period has stopped
     * listing the item yet); the parent must still be listed for good from the retirement date
     * (L83); a church's rows come back into the drafts the retirement had removed them from.
     */
    private static function cancelRetirement(Zone|District|Church $item, string $retiredOn, User $by, string $via): Zone|District|Church
    {
        if (! $item instanceof Zone) {
            $isChurch = $item instanceof Church;
            $spans = $isChurch ? StructureTimeline::churchSpans($item->id) : StructureTimeline::districtSpans($item->id);
            $parent = self::spanParent($spans, $retiredOn) ?? (int) ($isChurch ? $item->district_id : $item->zone_id);
            $listed = $isChurch ? StructureTimeline::districtListedFrom($parent, $retiredOn) : StructureTimeline::zoneListedFrom($parent, $retiredOn);
            if (! $listed) {
                throw AppException::invalid('parent_retired');
            }
        }
        $item->retired_on = null;
        $item->save();
        $drafts = $item instanceof Church ? StructureDrafts::ensureRows($item, $retiredOn) : [];
        self::audit(self::kindOf($item).'.retire_cancelled', $item, $by, ['retired_on' => $retiredOn], ['retired_on' => null],
            ['via' => $via, 'drafts' => $drafts]);

        return $item->refresh();
    }

    /** @return array{0: string, 1: list<string>, 2: string} kind, subjects of the date rule, floor */
    private static function retireContext(Zone|District|Church $item): array
    {
        return match (true) {
            $item instanceof Church => ['church', StructureRules::churchRetireSubjects($item), StructureRules::placementFloor(StructureTimeline::churchSpans($item->id))],
            $item instanceof District => ['district', StructureRules::districtRetireSubjects($item), StructureRules::placementFloor(StructureTimeline::districtSpans($item->id))],
            default => ['zone', StructureRules::zoneSubjects($item), StructureTimeline::epoch()],
        };
    }

    // ---- scheduler ------------------------------------------------------------------------------

    /**
     * Future-dated moves reach the current columns on their date (`structure:apply-moves`, hourly,
     * L84): every church and district whose placement in force on the conference's today differs
     * from its current column. Each item is applied on its own: one that fails is logged (ids and
     * the error class only) and the others still apply; the next run tries it again.
     */
    public static function applyDueMoves(int $conferenceId): int
    {
        return app(CurrentConference::class)->within($conferenceId, function () use ($conferenceId) {
            StructureTimeline::forget();
            $today = StructureTimeline::today($conferenceId);
            $applied = 0;
            foreach (Church::query()->get() as $church) {
                $now = StructureTimeline::districtOf($church->id, $today, $conferenceId);
                if ($now !== null && $now !== (int) $church->district_id) {
                    $from = StructureTimeline::placementStart(StructureTimeline::churchSpans($church->id, $conferenceId), $today) ?? $today;
                    $applied += self::applyMove($church, $now, $from);
                }
            }
            foreach (District::query()->get() as $district) {
                $now = StructureTimeline::zoneOf($district->id, $today, $conferenceId);
                if ($now !== null && $now !== (int) $district->zone_id) {
                    $from = StructureTimeline::placementStart(StructureTimeline::districtSpans($district->id, $conferenceId), $today) ?? $today;
                    $applied += self::applyMove($district, $now, $from);
                }
            }

            return $applied;
        });
    }

    /** One scheduled move: the current column takes the placement's parent; 1 when applied. */
    private static function applyMove(Church|District $item, int $now, string $from): int
    {
        $isChurch = $item instanceof Church;
        [$column, $label, $parents] = $isChurch ? ['district_id', 'district', District::class] : ['zone_id', 'zone', Zone::class];
        $before = (int) $item->{$column};
        try {
            DB::transaction(function () use ($item, $column, $label, $parents, $before, $now, $from) {
                self::managed(function () use ($item, $column, $now) {
                    $item->{$column} = $now;
                    $item->save();
                });
                $names = $parents::query()->withTrashed()->whereIn('id', [$before, $now])->pluck('name', 'id');
                self::audit(self::kindOf($item).'.move_applied', $item, null,
                    [$column => $before, $label => $names[$before] ?? null],
                    [$column => $now, $label => $names[$now] ?? null], ['from_date' => $from]);
            });

            return 1;
        } catch (\Throwable $e) {
            $item->{$column} = $before;
            StructureTimeline::forget();
            Log::warning('structure:apply-moves could not apply a move; it is tried again on the next run.', [
                'conference_id' => $item->conference_id, 'kind' => self::kindOf($item), 'id' => $item->id,
                'to' => $now, 'from_date' => $from, 'error' => $e::class, 'code' => (string) $e->getCode(),
            ]);

            return 0;
        }
    }

    /**
     * Many structure writes at once (the church import): the empty rows new and restored churches
     * need in open district drafts are added once at the end, and the timeline's epoch is read once.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return array{0: T, 1: list<int>} the work's result and the drafts given rows
     */
    public static function batch(callable $work): array
    {
        StructureDrafts::$deferred = [];
        StructureTimeline::$batching = true;
        try {
            $result = $work();
            $pending = StructureDrafts::$deferred;
        } finally {
            StructureDrafts::$deferred = null;
            StructureTimeline::$batching = false;
        }
        StructureTimeline::forget();

        return [$result, StructureDrafts::ensureDeferredRows($pending)];
    }

    // ---- internals ------------------------------------------------------------------------------

    /**
     * Cut a placement timeline at $from: rows starting on or after it are replaced (soft-deleted), the
     * row containing it ends there, and (with a parent) a new open row starts there, merged with the
     * row before it when that one has the same parent (L67).
     *
     * @param  class-string<ChurchPlacement|DistrictPlacement>  $model
     */
    private static function cut(string $model, string $owner, int $ownerId, string $parentColumn, string $from, ?int $parent, int $conferenceId, ?User $by): void
    {
        $rows = $model::query()->where($owner, $ownerId)->orderBy('from_date')->lockForUpdate()->get();
        foreach ($rows as $row) {
            $f = $row->from_date->toDateString();
            $t = $row->to_date?->toDateString();
            if ($f >= $from) {
                $row->delete();
            } elseif ($t === null || $t > $from) {
                $row->update(['to_date' => $from]);
            }
        }
        if ($parent === null) {
            return;
        }
        $previous = $model::query()->where($owner, $ownerId)->where('to_date', $from)->where($parentColumn, $parent)->first();
        if ($previous) {
            $previous->update(['to_date' => null]);

            return;
        }
        $model::query()->create([
            'conference_id' => $conferenceId, $owner => $ownerId, $parentColumn => $parent,
            'from_date' => $from, 'to_date' => null, 'created_by' => $by?->id,
        ]);
    }

    /** Run placement writes with the model hooks standing aside, then forget the memo. */
    private static function managed(callable $write): void
    {
        StructureTimeline::$managing = true;
        try {
            $write();
        } finally {
            StructureTimeline::$managing = false;
            StructureTimeline::forget();
        }
    }

    /** @param list<array{0: ?string, 1: ?string, 2: int}> $spans */
    private static function spanParent(array $spans, string $on): ?int
    {
        $last = null;
        foreach ($spans as [$f, $t, $parent]) {
            if (($f === null || $f <= $on) && ($t === null || $on < $t)) {
                return $parent;
            }
            if ($f === null || $f < $on) {
                $last = $parent;
            }
        }

        return $last;
    }

    private static function tooEarly(string $minDate, $blocked): AppException
    {
        return new AppException(422, 'date_too_early', ['date' => $minDate], details: [
            'min_date' => $minDate, 'blocked_by' => StructureRules::describe($blocked),
        ]);
    }

    /** @return array{count: int, items: list<array<string, mixed>>} */
    private static function described($plan): array
    {
        $items = [];
        foreach ($plan->take(10) as [$submission, $how]) {
            array_push($items, ...StructureRules::describe(collect([$submission]), $how));
        }

        return ['count' => $plan->count(), 'items' => $items];
    }

    private static function kindOf(Model $item): string
    {
        return match (true) {
            $item instanceof Church => 'church',
            $item instanceof District => 'district',
            $item instanceof Zone => 'zone',
            default => 'structure_type',
        };
    }

    /** @return array<string, mixed> */
    private static function snapshot(Model $item, array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $value = $item->getAttribute($field);
            $out[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        return $out;
    }

    private static function auditChange(string $action, Model $item, ?User $by, array $before, array $after, array $meta = []): void
    {
        $changedBefore = [];
        $changedAfter = [];
        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) != $value) {
                $changedBefore[$field] = $before[$field] ?? null;
                $changedAfter[$field] = $value;
            }
        }
        if ($changedAfter === []) {
            return;
        }
        self::audit($action, $item, $by, $changedBefore, $changedAfter, $meta);
    }

    private static function audit(string $action, Model $item, ?User $by, array $before, array $after, array $meta = []): void
    {
        AuditLogger::record($action, (int) $item->conference_id, $by?->id, self::kindOf($item), $item->id,
            ['before' => $before === [] ? null : $before, 'after' => $after === [] ? null : $after, ...$meta]);
    }
}
