<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** D37: the district pastorate approves treasurer registrations of its churches (treasurers.approve). */
class TreasurerRegistrationController extends Controller
{
    public function __construct(private readonly ApprovalService $approvals) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->approvals->pendingTreasurers($request->user())]);
    }

    public function approve(Request $request, int $user): JsonResponse
    {
        $this->approvals->approveTreasurer($request->user(), $user);

        return response()->json(['ok' => true]);
    }

    public function reject(Request $request, int $user): JsonResponse
    {
        $input = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->approvals->rejectTreasurer($request->user(), $user, $input['reason'] ?? null);

        return response()->json(['ok' => true]);
    }
}
