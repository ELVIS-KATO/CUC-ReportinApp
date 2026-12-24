<?php

namespace App\Services\Structure;

use App\Models\Church;
use App\Models\District;
use App\Models\StructureType;
use App\Models\User;
use App\Models\Zone;

/**
 * The structure objects of API_CONTRACT.md "Phase 2B: structure": zone, district, church and type.
 * One instance per response: type names and parent names are read once.
 *
 * A church's contacts (`contact_name`, `contact_phone`, `contact_email`) go only to the people who
 * maintain or oversee it (L81): `structure.manage`, officers (`reports.view.all`), the pastors posted
 * to its current district and its own treasurers. Everyone else, and a presenter made without a
 * viewer, gets those keys as null.
 */
final class StructurePresenter
{
    /** @var array{all: bool, districts: array<int, true>, churches: array<int, true>}|null */
    private ?array $contactScope = null;

    public function __construct(private readonly ?User $viewer = null) {}

    /** @var array<string, StructureType>|null "level:key" => type */
    private ?array $types = null;

    /** @var array<int, District|null> */
    private array $districts = [];

    /** @var array<int, Zone|null> */
    private array $zones = [];

    private ?string $today = null;

    /** @return array<string, mixed> */
    public function zone(Zone $zone): array
    {
        return [
            'id' => $zone->id,
            'code' => $zone->code,
            'name' => $zone->name,
            'type' => $zone->type,
            'sort' => (int) $zone->sort,
            'retired_on' => $zone->retired_on?->toDateString(),
            'status' => $zone->isRetiredOn($this->currentDay()) ? 'retired' : 'active',
        ];
    }

    /** @return array<string, mixed> */
    public function district(District $district): array
    {
        $zone = $this->zoneById((int) $district->zone_id);
        $pending = $this->pending(StructureTimeline::districtSpans($district->id), (int) $district->zone_id);

        return [
            'id' => $district->id,
            'zone_id' => $district->zone_id,
            'zone' => $zone?->name,
            'name' => $district->name,
            'type' => $district->type,
            'type_name' => $this->typeName('district', $district->type),
            'retired_on' => $district->retired_on?->toDateString(),
            'status' => $district->isRetiredOn($this->currentDay()) ? District::STATUS_RETIRED : District::STATUS_ACTIVE,
            'pending_move' => $pending === null ? null : [
                'zone_id' => $pending[1], 'zone' => $this->zoneById($pending[1])?->name, 'from_date' => $pending[0],
            ],
        ];
    }

    /** @return array<string, mixed> the phase 1 keys first (id, district_id, district, zone, name, type, active, sort) */
    public function church(Church $church): array
    {
        $district = $this->districtById((int) $church->district_id);
        $zone = $district ? $this->zoneById((int) $district->zone_id) : null;
        $pending = $this->pending(StructureTimeline::churchSpans($church->id), (int) $church->district_id);

        return [
            'id' => $church->id,
            'district_id' => $church->district_id,
            'district' => $district?->name,
            'zone' => $zone?->name,
            'name' => $church->name,
            'type' => $church->type,
            'active' => ! $church->isRetiredOn($this->currentDay()),
            'sort' => $church->sort,
            'zone_id' => $district?->zone_id,
            'type_name' => $this->typeName('church', $church->type),
            'retired_on' => $church->retired_on?->toDateString(),
            'location' => $church->location,
            ...$this->contacts($church),
            'pending_move' => $pending === null ? null : [
                'district_id' => $pending[1], 'district' => $this->districtById($pending[1])?->name, 'from_date' => $pending[0],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function type(StructureType $type, int $inUse): array
    {
        return [
            'id' => $type->id,
            'level' => $type->level,
            'key' => $type->key,
            'name' => $type->name,
            'sort' => (int) $type->sort,
            'retired_on' => $type->retired_on?->toDateString(),
            'in_use' => $inUse,
        ];
    }

    /** @return array{contact_name: ?string, contact_phone: ?string, contact_email: ?string} */
    private function contacts(Church $church): array
    {
        $scope = $this->contactScope ??= $this->viewer === null
            ? ['all' => false, 'districts' => [], 'churches' => []]
            : [
                'all' => $this->viewer->hasPermissionTo('structure.manage') || $this->viewer->hasPermissionTo('reports.view.all'),
                'districts' => array_fill_keys($this->viewer->currentDistrictIds()->map(fn ($id) => (int) $id)->all(), true),
                'churches' => array_fill_keys($this->viewer->currentChurchIds()->map(fn ($id) => (int) $id)->all(), true),
            ];
        $sees = $scope['all'] || isset($scope['districts'][(int) $church->district_id]) || isset($scope['churches'][(int) $church->id]);

        return [
            'contact_name' => $sees ? $church->contact_name : null,
            'contact_phone' => $sees ? $church->contact_phone : null,
            'contact_email' => $sees ? $church->contact_email : null,
        ];
    }

    /**
     * An audit `before` / `after` state for the history panel (L21): ids keep their keys and gain
     * the name beside them (`district_id` → `district`, `zone_id` → `zone`, `type` → `type_name`).
     *
     * @param  array<string, mixed>|null  $state
     * @return array<string, mixed>|null
     */
    public function labelled(string $kind, ?array $state): ?array
    {
        if ($state === null) {
            return null;
        }
        if (array_key_exists('district_id', $state) && ! array_key_exists('district', $state)) {
            $state['district'] = $state['district_id'] === null ? null : ($this->names['district'][(int) $state['district_id']]
                ?? District::withTrashed()->whereKey((int) $state['district_id'])->value('name'));
        }
        if (array_key_exists('zone_id', $state) && ! array_key_exists('zone', $state)) {
            $state['zone'] = $state['zone_id'] === null ? null : ($this->names['zone'][(int) $state['zone_id']]
                ?? Zone::withTrashed()->whereKey((int) $state['zone_id'])->value('name'));
        }
        if (array_key_exists('type', $state) && in_array($kind, ['church', 'district'], true) && ! array_key_exists('type_name', $state)) {
            $state['type_name'] = $this->typeName($kind, $state['type'] === null ? null : (string) $state['type']);
        }

        return $state;
    }

    public function typeName(string $level, ?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        $this->types ??= StructureType::query()->get()->keyBy(fn (StructureType $t) => $t->level.':'.$t->key)->all();

        return $this->types["{$level}:{$key}"]?->name ?? null;
    }

    /** @var array{district: array<int, string>, zone: array<int, string>} names for labelled(), read once */
    private array $names = ['district' => [], 'zone' => []];

    /**
     * Read the district and zone names every state will need in one query each (history).
     *
     * @param  iterable<array<string, mixed>|null>  $states
     */
    public function preloadNames(iterable $states): void
    {
        $ids = ['district' => [], 'zone' => []];
        foreach ($states as $state) {
            foreach (['district', 'zone'] as $kind) {
                if (is_array($state) && isset($state["{$kind}_id"]) && ! array_key_exists($kind, $state)) {
                    $ids[$kind][] = (int) $state["{$kind}_id"];
                }
            }
        }
        if ($ids['district'] !== []) {
            $this->names['district'] = District::withTrashed()->whereIn('id', array_unique($ids['district']))->pluck('name', 'id')->all();
        }
        if ($ids['zone'] !== []) {
            $this->names['zone'] = Zone::withTrashed()->whereIn('id', array_unique($ids['zone']))->pluck('name', 'id')->all();
        }
    }

    /** Seed the parent caches (tree endpoint) so no query runs per row. */
    public function remember(iterable $districts, iterable $zones): void
    {
        foreach ($districts as $district) {
            $this->districts[$district->id] = $district;
        }
        foreach ($zones as $zone) {
            $this->zones[$zone->id] = $zone;
        }
    }

    /**
     * The next placement after today whose parent differs from the current one: [from, parent].
     *
     * @param  list<array{0: ?string, 1: ?string, 2: int}>  $spans
     * @return array{0: string, 1: int}|null
     */
    private function pending(array $spans, int $current): ?array
    {
        foreach ($spans as [$from, , $parent]) {
            if ($from !== null && $from > $this->currentDay() && $parent !== $current) {
                return [$from, $parent];
            }
        }

        return null;
    }

    private function districtById(int $id): ?District
    {
        if (! array_key_exists($id, $this->districts)) {
            $this->districts[$id] = District::query()->find($id);
        }

        return $this->districts[$id];
    }

    private function zoneById(int $id): ?Zone
    {
        if (! array_key_exists($id, $this->zones)) {
            $this->zones[$id] = Zone::query()->find($id);
        }

        return $this->zones[$id];
    }

    private function currentDay(): string
    {
        return $this->today ??= StructureTimeline::today();
    }
}
