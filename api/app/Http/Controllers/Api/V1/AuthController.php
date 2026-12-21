<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Posting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginService;
use App\Services\RegistrationService;
use App\Support\Rules\PasswordRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Spatie\Permission\PermissionRegistrar;

class AuthController extends Controller
{
    public function register(Request $request, RegistrationService $service): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:200'],
            'password' => ['required', 'string', new PasswordRule],
            'zone_id' => ['required', 'integer'],
            'district_id' => ['required', 'integer'],
            'position' => ['required', Rule::in(Posting::REGISTRABLE_POSITIONS)],
            'claims_zone_leadership' => ['sometimes', 'boolean'],
            'accept_policy' => ['accepted'],
        ]);
        $result = $service->register($input);

        return response()->json(['user_id' => $result['user']->id, 'status' => 'pending'], 201);
    }

    public function login(Request $request, LoginService $service): JsonResponse
    {
        $input = $request->validate([
            'identifier' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $result = $service->login($input['identifier'], $input['password'], $request->ip(), $input['device_name'] ?? 'web');

        return response()->json(['token' => $result['token'], 'user' => $this->profile($result['user'])]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user())]);
    }

    /**
     * PATCH me/preferences — look-and-feel choices the app persists server-side so
     * language/theme/lite-look follow the account across devices (spec section 7).
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $input = $request->validate([
            'language' => ['sometimes', 'string', Rule::in(['en', 'lg'])],
            'theme' => ['sometimes', 'string', Rule::in(['light', 'dark', 'system'])],
            'lite_look' => ['sometimes', 'boolean'],
        ]);
        $request->user()->update($input);

        return response()->json(['user' => $this->profile($request->user())]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $input = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', new PasswordRule, 'confirmed'],
        ]);
        $user = $request->user();
        if (! Hash::check($input['current_password'], $user->password)) {
            throw AppException::invalid('current_password_wrong', 'current_password');
        }
        $user->update(['password' => $input['password'], 'must_change_password' => false]);
        // Every other device is signed out; this one keeps its token.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id)->delete();
        AuditLogger::record('auth.password_changed', $user->conference_id, $user->id, 'user', $user->id);

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($user->conference_id ?? 0);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        // Tenant scope is unset on the unauthenticated login request, so wrap the
        // query in the user's own conference or postings come back empty there.
        $postings = app(\App\Support\CurrentConference::class)->within(
            $user->conference_id,
            fn () => $user->postings()->where('status', 'active')->with(['district.zone', 'church'])->get(),
        );
        $leaderships = app(\App\Support\CurrentConference::class)->within(
            $user->conference_id,
            fn () => $user->zoneLeaderships()->whereNull('ends_on')->with('zone')->get(),
        );

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'language' => $user->language,
            'theme' => $user->theme,
            'lite_look' => $user->lite_look,
            'must_change_password' => $user->must_change_password,
            'conference' => $user->conference ? [
                'id' => $user->conference->id,
                'name' => $user->conference->name,
                'slug' => $user->conference->slug,
                'logo_url' => $user->conference->logo_path ? url(Storage::url($user->conference->logo_path)) : null,
            ] : null,
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->effectivePermissions(),
            'postings' => $postings->map(fn ($p) => [
                'position' => $p->position,
                'district' => ['id' => $p->district->id, 'name' => $p->district->name],
                'zone' => ['id' => $p->district->zone->id, 'name' => $p->district->zone->name],
                'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
            ]),
            'zone_leaderships' => $leaderships->map(fn ($l) => [
                'zone' => ['id' => $l->zone->id, 'code' => $l->zone->code, 'name' => $l->zone->name],
            ])->values(),
        ];
    }
}
