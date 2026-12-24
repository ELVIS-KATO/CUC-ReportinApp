<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Admin\StructureAdminController;
use App\Http\Controllers\Controller;
use App\Models\District;
use App\Services\Structure\StructurePresenter;
use App\Services\Structure\StructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Officers rename a district or change its type (D29, L70): `structure.rename` with
 * `reports.view.all`, or the IT admin's `structure.manage`. Audited with before and after (L21).
 */
class DistrictController extends Controller
{
    public function update(Request $request, District $district): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo('structure.manage')
            || ($user->hasPermissionTo('structure.rename') && $user->hasPermissionTo('reports.view.all')), 403);
        $input = StructureAdminController::districtInput($request);
        $via = $user->hasPermissionTo('structure.manage') ? 'admin' : 'officer';

        return response()->json(['district' => (new StructurePresenter)->district(
            StructureService::updateDistrict($district, $input, $user, $via))]);
    }
}
