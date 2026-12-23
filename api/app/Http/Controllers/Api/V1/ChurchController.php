<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The church register a district reports against. Pastors maintain their own district's list
 * (structure.rename, own district); officers may rename a church or change its type anywhere
 * (structure.rename); adding, moving and retiring across districts is the IT admin's
 * structure.manage (docs/p1/DESIGN.md 1.1).
 */
class ChurchController extends Controller
{
    private const TYPES = ['organised', 'company', 'branch'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['district' => ['nullable', 'integer'], 'active' => ['nullable', 'boolean']]);

        $churches = Church::query()
            ->with('district.zone')
            ->when($request->filled('district'), fn (Builder $q) => $q->where('district_id', (int) $request->input('district')))
            ->when(! $request->filled('district') && ! $this->seesAll($request), function (Builder $q) use ($request) {
                $districtIds = $request->user()->currentDistrictIds();
                $q->whereIn('district_id', $districtIds);
            })
            ->when($request->has('active'), fn (Builder $q) => $q->where('active', $request->boolean('active')))
            ->orderBy('district_id')->orderBy('sort')->orderBy('name')
            ->get()
            ->map(fn (Church $c) => $this->present($c))
            ->values();

        return response()->json(['data' => $churches]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'string', 'in:'.implode(',', self::TYPES)],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->mayWrite($request, (int) $input['district_id']);
        $this->uniqueName((int) $input['district_id'], $input['name']);

        $church = Church::create([
            'district_id' => $input['district_id'],
            'name' => $input['name'],
            'type' => $input['type'],
            'active' => $input['active'] ?? true,
            'sort' => $input['sort'] ?? 0,
        ]);
        AuditLogger::record('church.create', $church->conference_id, $request->user()->id, 'church', $church->id, ['name' => $church->name]);

        return response()->json(['church' => $this->present($church->load('district.zone'))], 201);
    }

    public function update(Request $request, Church $church): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'required', 'string', 'in:'.implode(',', self::TYPES)],
            'active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'district_id' => ['sometimes', 'integer', 'exists:districts,id'],
        ]);
        $user = $request->user();
        $renameOnly = array_diff(array_keys($input), ['name', 'type']) === [];
        if (! ($renameOnly && $user->hasPermissionTo('structure.rename') && $user->hasPermissionTo('reports.view.all'))) {
            $this->mayWrite($request, $church->district_id);
        }

        // Moving a church between districts is the IT admin's structure change.
        if (array_key_exists('district_id', $input) && (int) $input['district_id'] !== $church->district_id) {
            abort_unless($user->hasPermissionTo('structure.manage'), 403, 'Only the IT administrator may move a church to another district.');
        }

        $newDistrictId = (int) ($input['district_id'] ?? $church->district_id);
        $resultName = $input['name'] ?? $church->name;
        if ($newDistrictId !== $church->district_id || $resultName !== $church->name) {
            $this->uniqueName($newDistrictId, $resultName, $church->id);
        }

        $fromDistrict = $church->district_id;
        $church->update($input);
        AuditLogger::record('church.update', $church->conference_id, $request->user()->id, 'church', $church->id, [
            'changed' => array_keys($input),
            'from_district_id' => $fromDistrict !== $church->district_id ? $fromDistrict : null,
            'to_district_id' => $fromDistrict !== $church->district_id ? $church->district_id : null,
        ]);

        return response()->json(['church' => $this->present($church->load('district.zone'))]);
    }

    private function seesAll(Request $request): bool
    {
        return $request->user()->hasPermissionTo('structure.manage') || $request->user()->hasPermissionTo('reports.view.all');
    }

    private function mayWrite(Request $request, int $districtId): void
    {
        $user = $request->user();
        if ($user->hasPermissionTo('structure.manage')) {
            return;
        }
        abort_unless(
            $user->hasPermissionTo('structure.rename') && $user->currentDistrictIds()->contains((int) $districtId),
            403, 'You can only maintain the register of your own district.'
        );
    }

    private function uniqueName(int $districtId, string $name, ?int $exceptId = null): void
    {
        $exists = Church::query()
            ->where('district_id', $districtId)
            ->where('name', $name)
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->exists();
        if ($exists) {
            throw AppException::invalid('church_name_taken', 'name');
        }
    }

    /** @return array<string, mixed> */
    private function present(Church $c): array
    {
        return [
            'id' => $c->id,
            'district_id' => $c->district_id,
            'district' => $c->district?->name,
            'zone' => $c->district?->zone?->name,
            'name' => $c->name,
            'type' => $c->type,
            'active' => $c->active,
            'sort' => $c->sort,
        ];
    }
}
