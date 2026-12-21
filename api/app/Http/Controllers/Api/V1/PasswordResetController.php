<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetService;
use App\Support\Rules\PasswordRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public forgot-password / reset-password endpoints (D46, D61). Rules live in PasswordResetService. */
class PasswordResetController extends Controller
{
    /** Same answer whether or not the account exists: nothing is revealed. */
    public function forgot(Request $request, PasswordResetService $service): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email', 'max:200'],
        ]);
        $service->sendLink($input['email']);

        return response()->json(['message' => __('cuc.password_reset.link_sent')]);
    }

    public function reset(Request $request, PasswordResetService $service): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email', 'max:200'],
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', new PasswordRule, 'confirmed'],
        ]);
        $service->reset($input['email'], $input['token'], $input['password']);

        return response()->json(['message' => __('cuc.password_reset.done')]);
    }
}
