<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\Conference;
use App\Models\District;
use App\Models\Zone;
use App\Services\Structure\StructureTimeline;
use Illuminate\Http\JsonResponse;

class DirectoryController extends Controller
{
    /**
     * Zones, their districts and the districts' churches for the public registration screen
     * (public information, so no sign-in and no conference scope), as listed today (L19): the D25
     * cascade zone or station, then district, then church. With several conferences the app asks
     * for one first.
     */
    public function registration(): JsonResponse
    {
        $conferences = Conference::query()->where('status', 'active')->where('is_demo', false)->orderBy('name')->get();

        return response()->json(['conferences' => $conferences->map(function (Conference $c) {
            $today = StructureTimeline::today($c->id);
            $zoneIds = StructureTimeline::listedZoneIds($today, $c->id);
            $districts = District::withoutGlobalScope('conference')->where('conference_id', $c->id)
                ->whereIn('id', StructureTimeline::listedDistrictIds($today, $c->id))->orderBy('name')->get(['id', 'name']);
            $churches = Church::withoutGlobalScope('conference')->where('conference_id', $c->id)
                ->whereIn('id', StructureTimeline::churchIdsOf($districts->pluck('id'), $today, $c->id))
                ->orderBy('name')->get(['id', 'name', 'district_id'])->groupBy('district_id');

            return [
                'id' => $c->id,
                'name' => $c->name,
                'zones' => Zone::withoutGlobalScope('conference')->where('conference_id', $c->id)
                    ->whereIn('id', $zoneIds)->orderBy('sort')->get()
                    ->map(fn ($z) => [
                        'id' => $z->id, 'code' => $z->code, 'name' => $z->name, 'type' => $z->type,
                        'districts' => $districts
                            ->filter(fn ($d) => StructureTimeline::zoneOf($d->id, $today, $c->id) === $z->id)
                            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name,
                                'churches' => $churches->get($d->id, collect())->map(fn ($ch) => ['id' => $ch->id, 'name' => $ch->name])->values()])
                            ->values(),
                    ]),
            ];
        })]);
    }

    /**
     * Signed-in zones→districts directory for pickers (admin screens, churches, filters), retired
     * ones included with their dates (past periods still filter by them). Conference-scoped by the
     * model global scope.
     */
    public function org(): JsonResponse
    {
        $today = StructureTimeline::today();

        return response()->json(['zones' => Zone::query()
            ->with(['districts' => fn ($q) => $q->orderBy('name')])
            ->orderBy('sort')->get()
            ->map(fn (Zone $z) => [
                'id' => $z->id, 'code' => $z->code, 'name' => $z->name, 'type' => $z->type,
                'retired_on' => $z->retired_on?->toDateString(),
                'status' => $z->isRetiredOn($today) ? 'retired' : 'active',
                'districts' => $z->districts->map(fn ($d) => [
                    'id' => $d->id, 'name' => $d->name, 'status' => $d->status,
                    'retired_on' => $d->retired_on?->toDateString(), 'type' => $d->type,
                ])->values(),
            ])]);
    }
}
