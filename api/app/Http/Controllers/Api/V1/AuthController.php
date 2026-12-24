<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Posting;
use App\Models\User;
use App\Services\LoginService;
use App\Services\PasswordChangeService;
use App\Services\RecipientResolver;
use App\Services\RegistrationService;
use App\Support\CurrentConference;
use App\Support\Rules\PasswordRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            // D37: a treasurer registers for one church of the district; D24: an associate may name theirs.
            'church_id' => [Rule::requiredIf(in_array($request->input('position'), Posting::TREASURER_POSITIONS, true)), 'nullable', 'integer'],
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

    /** The user's own new password; also the way out of a temporary one (D76). */
    public function changePassword(Request $request, PasswordChangeService $service): JsonResponse
    {
        $input = $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', new PasswordRule, 'confirmed'],
        ]);
        $user = $request->user();
        $service->change($user, $input['current_password'], $input['password'], $user->currentAccessToken()?->getKey());

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        if ($user->must_change_password) {
            return $this->minimalProfile($user);
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($user->conference_id ?? 0);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        // Tenant scope is unset on the unauthenticated login request, so wrap the
        // query in the user's own conference or postings come back empty there.
        [$postings, $recipientForms] = app(CurrentConference::class)->within(
            $user->conference_id,
            fn () => [
                $user->postings()->current()->with(['district.zone', 'church', 'zone', 'unit'])->get(),
                RecipientResolver::recipientFormKeys($user),
            ],
        );
        $leaderships = $postings->where('post_type', Posting::TYPE_ZONE)->filter(fn ($p) => $p->zone !== null);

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
            'password_temporary_until' => $user->password_temporary_until?->toIso8601String(),
            'conference' => $this->conference($user),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->effectivePermissions(),
            // District postings keep the old key and shape (clients read postings[0].district);
            // every current posting of any type is in all_postings (D40).
            'postings' => $postings->where('post_type', Posting::TYPE_DISTRICT)->filter(fn ($p) => $p->district !== null)->map(fn ($p) => [
                'id' => $p->id,
                'post_type' => $p->post_type,
                'position' => $p->position,
                'district' => ['id' => $p->district->id, 'name' => $p->district->name],
                'zone' => ['id' => $p->district->zone->id, 'name' => $p->district->zone->name],
                'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
            ])->values(),
            'all_postings' => $postings->map(function ($p) {
                $zone = $p->zone ?? $p->district?->zone;

                return [
                    'id' => $p->id,
                    'post_type' => $p->post_type,
                    'position' => $p->position,
                    'district' => $p->district ? ['id' => $p->district->id, 'name' => $p->district->name] : null,
                    'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name] : null,
                    'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
                    'unit' => $p->unit ? ['id' => $p->unit->id, 'key' => $p->unit->key, 'name' => $p->unit->name, 'kind' => $p->unit->kind] : null,
                    'starts_on' => $p->starts_on?->toDateString(),
                    'ends_on' => $p->ends_on?->toDateString(),
                ];
            })->values(),
            // Mirror of the zone postings for one release (old clients read this).
            'zone_leaderships' => $leaderships->map(fn ($l) => [
                'zone' => ['id' => $l->zone->id, 'code' => $l->zone->code, 'name' => $l->zone->name],
            ])->values(),
            'recipient_forms' => $recipientForms,
        ];
    }

    /**
     * D76: while a temporary password is in force the account sees nothing but who it is, so the
     * app knows to ask for a new password. Same keys as the full profile; the lists are empty.
     *
     * @return array<string, mixed>
     */
    private function minimalProfile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'language' => $user->language,
            'theme' => $user->theme,
            'lite_look' => $user->lite_look,
            'must_change_password' => true,
            'password_temporary_until' => $user->password_temporary_until?->toIso8601String(),
            'conference' => $this->conference($user),
            'roles' => [],
            'permissions' => [],
            'postings' => [],
            'all_postings' => [],
            'zone_leaderships' => [],
            'recipient_forms' => [],
        ];
    }

    /** @return array{id: int, name: string, slug: string, logo_url: ?string}|null */
    private function conference(User $user): ?array
    {
        return $user->conference ? [
            'id' => $user->conference->id,
            'name' => $user->conference->name,
            'slug' => $user->conference->slug,
            'logo_url' => $user->conference->logo_path ? url(Storage::url($user->conference->logo_path)) : null,
        ] : null;
    }
}
