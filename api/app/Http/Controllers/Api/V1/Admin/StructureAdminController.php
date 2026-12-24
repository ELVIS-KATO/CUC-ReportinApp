<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Church;
use App\Models\District;
use App\Models\StructureType;
use App\Models\Zone;
use App\Services\Structure\StructurePresenter;
use App\Services\Structure\StructureService;
use App\Services\Structure\StructureTimeline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The IT admin's structure console (D29, D38, D42, L17–L22; `structure.manage`): the tree, zones and
 * stations, districts, churches and types — create, edit, move from a date with a preview, retire,
 * restore — and each item's history. Rules live in StructureService.
 */
class StructureAdminController extends Controller
{
    private const DATE = ['date_format:Y-m-d'];

    /** Audit actions shown in an item's history, by subject type. */
    private const HISTORY_ACTIONS = [
        'zone' => ['zone.create', 'zone.update', 'zone.retire', 'zone.retire_cancelled', 'zone.restore'],
        'district' => ['district.create', 'district.update', 'district.move', 'district.move_applied', 'district.retire', 'district.retire_cancelled', 'district.restore'],
        'church' => ['church.create', 'church.update', 'church.move', 'church.move_applied', 'church.retire', 'church.retire_cancelled', 'church.restore'],
        'structure_type' => ['structure_type.create', 'structure_type.update', 'structure_type.retire', 'structure_type.restore'],
    ];

    // ---- tree -----------------------------------------------------------------------------------

    public function tree(Request $request): JsonResponse
    {
        $input = $request->validate([
            'on' => ['nullable', ...self::DATE],
            'include_retired' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $on = $input['on'] ?? StructureTimeline::today();
        $withRetired = $request->boolean('include_retired');
        $search = mb_strtolower(trim((string) ($input['search'] ?? '')));
        $matches = fn (?string ...$texts) => $search === '' || collect($texts)->contains(fn ($t) => $t !== null && str_contains(mb_strtolower($t), $search));

        $zones = Zone::query()->orderBy('sort')->orderBy('id')->get();
        $districts = District::query()->orderBy('name')->get();
        $churches = Church::query()->orderBy('name')->get();
        $presenter = new StructurePresenter($request->user());
        $presenter->remember($districts, $zones);

        // Placement on `on` (else the first later one: created from a later date, or in a gap).
        $placed = function (array $spans) use ($on): array {
            foreach ($spans as [$from, $to, $parent]) {
                if (($from === null || $from <= $on) && ($to === null || $on < $to)) {
                    return [$parent, true];
                }
            }

            return [null, false];
        };
        $retiredOn = fn (Model $m) => $m->retired_on !== null && $m->retired_on->toDateString() <= $on;

        $churchesBy = [];
        $unplacedChurches = [];
        foreach ($churches as $church) {
            if (! $withRetired && $retiredOn($church)) {
                continue;
            }
            [$districtId, $ok] = $placed(StructureTimeline::churchSpans($church->id));
            $row = $presenter->church($church);
            $ok ? $churchesBy[$districtId][] = $row : $unplacedChurches[] = $row;
        }
        $districtsBy = [];
        $unplacedDistricts = [];
        foreach ($districts as $district) {
            if (! $withRetired && $retiredOn($district)) {
                continue;
            }
            [$zoneId, $ok] = $placed(StructureTimeline::districtSpans($district->id));
            $kids = array_values(array_filter($churchesBy[$district->id] ?? [], fn ($c) => $matches($c['name'])));
            $row = $presenter->district($district) + ['churches' => $matches($district->name) ? ($churchesBy[$district->id] ?? []) : $kids];
            if ($search !== '' && ! $matches($district->name) && $kids === []) {
                continue;
            }
            $ok ? $districtsBy[$zoneId][] = $row : $unplacedDistricts[] = $row;
        }
        $tree = [];
        $stations = 0;
        foreach ($zones as $zone) {
            if (! $withRetired && $retiredOn($zone)) {
                continue;
            }
            if ($zone->type === 'station' && ! $retiredOn($zone)) {
                $stations++;
            }
            $kids = $districtsBy[$zone->id] ?? [];
            if ($search !== '' && ! $matches($zone->name, $zone->code) && $kids === []) {
                continue;
            }
            $tree[] = $presenter->zone($zone) + ['districts' => $kids];
        }

        return response()->json([
            'on' => $on,
            'zones' => $tree,
            'unplaced' => [
                'districts' => $unplacedDistricts,
                'churches' => array_values(array_filter($unplacedChurches, fn ($c) => $matches($c['name']))),
            ],
            'warnings' => $stations > 1 ? ['multiple_stations'] : [],
            'counts' => [
                'zones' => collect($tree)->where('type', 'zone')->count(),
                'stations' => collect($tree)->where('type', 'station')->count(),
                'districts' => collect($tree)->sum(fn ($z) => count($z['districts'])),
                'churches' => collect($tree)->sum(fn ($z) => collect($z['districts'])->sum(fn ($d) => count($d['churches']))),
            ],
        ]);
    }

    // ---- types ----------------------------------------------------------------------------------

    public function types(Request $request): JsonResponse
    {
        $request->validate([
            'level' => ['nullable', Rule::in(StructureType::LEVELS)],
            'include_retired' => ['nullable', 'boolean'],
        ]);
        $today = StructureTimeline::today();
        $types = StructureType::query()
            ->when($request->filled('level'), fn ($q) => $q->where('level', $request->input('level')))
            ->orderBy('level')->orderBy('sort')->orderBy('name')->get()
            ->filter(fn (StructureType $t) => $request->boolean('include_retired') || ! $t->isRetiredOn($today));
        $churchUse = Church::query()->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');
        $districtUse = District::query()->whereNotNull('type')->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');
        $presenter = new StructurePresenter;

        return response()->json(['data' => $types->map(fn (StructureType $t) => $presenter->type($t,
            (int) (($t->level === 'church' ? $churchUse : $districtUse)[$t->key] ?? 0)))->values()]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $input = $request->validate([
            'level' => ['required', Rule::in(StructureType::LEVELS)],
            'key' => ['required', 'string', 'regex:'.StructureType::KEY_PATTERN],
            'name' => ['required', 'string', 'max:120'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);
        $type = StructureService::createType($input, $request->user());

        return response()->json(['type' => (new StructurePresenter)->type($type, 0)], 201);
    }

    public function updateType(Request $request, StructureType $type): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        return $this->typeResponse(StructureService::updateType($type, $input, $request->user()));
    }

    public function retireType(Request $request, StructureType $type): JsonResponse
    {
        return $this->typeResponse(StructureService::retireType($type, $request->user()));
    }

    public function restoreType(Request $request, StructureType $type): JsonResponse
    {
        return $this->typeResponse(StructureService::restoreType($type, $request->user()));
    }

    private function typeResponse(StructureType $type): JsonResponse
    {
        $inUse = $type->level === 'church'
            ? Church::query()->where('type', $type->key)->count()
            : District::query()->where('type', $type->key)->count();

        return response()->json(['type' => (new StructurePresenter)->type($type, $inUse)]);
    }

    // ---- zones, districts, churches -------------------------------------------------------------

    public function storeZone(Request $request): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9]{1,16}$/'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(Zone::TYPES)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        [$zone, $warnings] = StructureService::createZone($input, $request->user());

        return response()->json(['zone' => (new StructurePresenter)->zone($zone), 'warnings' => $warnings], 201);
    }

    public function updateZone(Request $request, Zone $zone): JsonResponse
    {
        $input = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9]{1,16}$/'],
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'required', Rule::in(Zone::TYPES)],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'acknowledge_warnings' => ['nullable', 'boolean'],
        ]);
        [$zone, $warnings] = StructureService::updateZone($zone, $input, $request->user());

        return response()->json(['zone' => (new StructurePresenter)->zone($zone), 'warnings' => $warnings]);
    }

    public function storeDistrict(Request $request): JsonResponse
    {
        $input = $request->validate([
            'zone_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['nullable', 'string', 'max:16'],
            'from_date' => ['nullable', ...self::DATE],
        ]);
        $district = StructureService::createDistrict($input, $request->user());

        return response()->json(['district' => (new StructurePresenter)->district($district)], 201);
    }

    public function updateDistrict(Request $request, District $district): JsonResponse
    {
        return response()->json(['district' => (new StructurePresenter)->district(
            StructureService::updateDistrict($district, self::districtInput($request), $request->user()))]);
    }

    /** @return array<string, mixed> */
    public static function districtInput(Request $request): array
    {
        return $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'nullable', 'string', 'max:16'],
        ]);
    }

    public function storeChurch(Request $request): JsonResponse
    {
        $input = $request->validate([
            'district_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'string', 'max:16'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'from_date' => ['nullable', ...self::DATE],
            ...self::churchDetailRules(),
        ]);
        $church = StructureService::createChurch($input, $request->user());

        return response()->json(['church' => (new StructurePresenter($request->user()))->church($church)], 201);
    }

    public function updateChurch(Request $request, Church $church): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'required', 'string', 'max:16'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            ...self::churchDetailRules(),
        ]);

        return response()->json(['church' => (new StructurePresenter($request->user()))->church(
            StructureService::updateChurch($church, $input, $request->user()))]);
    }

    /** @return array<string, list<string>> */
    public static function churchDetailRules(): array
    {
        return [
            'location' => ['sometimes', 'nullable', 'string', 'max:200'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:191'],
        ];
    }

    // ---- moves ----------------------------------------------------------------------------------

    public function previewDistrictMove(Request $request, District $district): JsonResponse
    {
        $input = $request->validate(['zone_id' => ['required', 'integer'], 'from_date' => ['required', ...self::DATE]]);

        return response()->json(StructureService::planDistrictMove($district, (int) $input['zone_id'], $input['from_date'])['preview']);
    }

    public function moveDistrict(Request $request, District $district): JsonResponse
    {
        $input = $request->validate(['zone_id' => ['required', 'integer'], 'from_date' => ['required', ...self::DATE]]);
        $result = StructureService::moveDistrict($district, (int) $input['zone_id'], $input['from_date'], $request->user());

        return response()->json(['district' => (new StructurePresenter)->district($result['district']),
            'applied' => $result['applied'], 'preview' => $result['preview']]);
    }

    public function previewChurchMove(Request $request, Church $church): JsonResponse
    {
        $input = $request->validate(['district_id' => ['required', 'integer'], 'from_date' => ['required', ...self::DATE]]);

        return response()->json(StructureService::planChurchMove($church, (int) $input['district_id'], $input['from_date'])['preview']);
    }

    public function moveChurch(Request $request, Church $church): JsonResponse
    {
        $input = $request->validate(['district_id' => ['required', 'integer'], 'from_date' => ['required', ...self::DATE]]);
        $result = StructureService::moveChurch($church, (int) $input['district_id'], $input['from_date'], $request->user());

        return response()->json(['church' => (new StructurePresenter($request->user()))->church($result['church']),
            'applied' => $result['applied'], 'preview' => $result['preview']]);
    }

    // ---- retire and restore ---------------------------------------------------------------------

    public function retirePreview(Request $request, string $kind, int $id): JsonResponse
    {
        $input = $request->validate(['retired_on' => ['required', ...self::DATE]]);

        return response()->json(StructureService::planRetire($this->item($kind, $id), $input['retired_on'])['preview']);
    }

    public function retire(Request $request, string $kind, int $id): JsonResponse
    {
        $input = $request->validate(['retired_on' => ['required', ...self::DATE]]);

        return $this->itemResponse($request, StructureService::retire($this->item($kind, $id), $input['retired_on'], $request->user()));
    }

    public function restore(Request $request, string $kind, int $id): JsonResponse
    {
        $input = $request->validate(['from_date' => ['nullable', ...self::DATE]]);

        return $this->itemResponse($request, StructureService::restore($this->item($kind, $id), $input['from_date'] ?? null, $request->user()));
    }

    private function item(string $kind, int $id): Zone|District|Church
    {
        $model = match ($kind) {
            'zones' => Zone::class,
            'districts' => District::class,
            default => Church::class,
        };

        return $model::query()->findOrFail($id);
    }

    private function itemResponse(Request $request, Zone|District|Church $item): JsonResponse
    {
        $presenter = new StructurePresenter($request->user());

        return response()->json(match (true) {
            $item instanceof Zone => ['zone' => $presenter->zone($item)],
            $item instanceof District => ['district' => $presenter->district($item)],
            default => ['church' => $presenter->church($item)],
        });
    }

    // ---- history (L21) --------------------------------------------------------------------------

    public function history(string $kind, int $id): JsonResponse
    {
        [$subjectType, $item] = match ($kind) {
            'zones' => ['zone', Zone::query()->findOrFail($id)],
            'districts' => ['district', District::query()->findOrFail($id)],
            'types' => ['structure_type', StructureType::query()->findOrFail($id)],
            default => ['church', Church::query()->findOrFail($id)],
        };
        $rows = AuditLog::query()->with('user:id,name')
            ->where('conference_id', $item->conference_id)
            ->where('subject_type', $subjectType)->where('subject_id', (string) $item->id)
            ->whereIn('action', self::HISTORY_ACTIONS[$subjectType])
            ->orderByDesc('id')->limit(200)->get();

        $placements = [];
        if ($item instanceof Church || $item instanceof District) {
            $spans = $item instanceof Church ? StructureTimeline::churchSpans($item->id) : StructureTimeline::districtSpans($item->id);
            $names = ($item instanceof Church ? District::query() : Zone::query())
                ->whereIn('id', array_map(fn ($s) => $s[2], $spans))->pluck('name', 'id');
            foreach ($spans as [$from, $to, $parent]) {
                $placements[] = ['parent' => ['id' => $parent, 'name' => $names[$parent] ?? null], 'from_date' => $from, 'to_date' => $to];
            }
        }

        $presenter = new StructurePresenter;
        $presenter->preloadNames($rows->flatMap(fn (AuditLog $log) => [$log->meta['before'] ?? null, $log->meta['after'] ?? null]));

        return response()->json([
            'item' => ['kind' => $subjectType, 'id' => $item->id, 'name' => $item->name],
            'placements' => $placements,
            'data' => $rows->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'at' => $log->created_at?->toIso8601String(),
                'by' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
                'before' => $presenter->labelled($subjectType, $log->meta['before'] ?? null),
                'after' => $presenter->labelled($subjectType, $log->meta['after'] ?? null),
                'from_date' => $log->meta['from_date'] ?? null,
                'retired_on' => $log->meta['after']['retired_on'] ?? null,
            ])->values(),
        ]);
    }
}
