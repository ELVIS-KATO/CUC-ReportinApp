<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conference;
use App\Models\Posting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\SecondStep;
use App\Services\Auth\Sessions;
use App\Services\DashboardService;
use App\Services\LoginService;
use App\Services\PasswordChangeService;
use App\Services\RecipientResolver;
use App\Services\RegistrationService;
use App\Services\Treasury\TreasuryAccess;
use App\Support\CurrentConference;
use App\Support\Rules\PasswordRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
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

    /**
     * The password step (L238.3): a token, or for an account with the second step on a challenge
     * and no token. Both answers are `no-store`.
     */
    public function login(Request $request, LoginService $service): JsonResponse
    {
        $input = $request->validate([
            'identifier' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
            // L256.1: optional for older clients; without it the session is a web one, the strictest.
            'client' => ['nullable', 'string', Rule::in(Sessions::CLIENTS)],
            'device_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/'],
        ]);
        $result = $service->login($request, $input['identifier'], $input['password'], $input['client'] ?? 'web', $input['device_id'] ?? null, $input['device_name'] ?? null);
        if (isset($result['second_step'])) {
            return SecondStepController::noStore(response()->json(['second_step' => $result['second_step']]));
        }

        return $this->signedIn($result);
    }

    /** The second step (L238.3): a code for the challenge, then the token sign-in would have given. */
    public function secondStep(Request $request, LoginService $service): JsonResponse
    {
        $input = $request->validate([
            'challenge' => ['required', 'string', 'max:128'],
            'method' => ['required', 'string', Rule::in(['totp', 'recovery', 'email'])],
            'code' => ['required', 'string', 'max:64'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->signedIn($service->secondStep($request, $input['challenge'], $input['method'], $input['code'], $input['device_name'] ?? null));
    }

    /** A sign-in code by email for the challenge, sent at once (L238.7, L256.18). */
    public function secondStepEmail(Request $request, LoginService $service): JsonResponse
    {
        $input = $request->validate(['challenge' => ['required', 'string', 'max:128']]);

        return SecondStepController::noStore(response()->json($service->sendEmailCode($request, $input['challenge']), 202));
    }

    /** @param  array{token: string, session: PersonalAccessToken, user: User}  $result */
    private function signedIn(array $result): JsonResponse
    {
        return SecondStepController::noStore(response()->json([
            'token' => $result['token'],
            'user' => $this->profile($result['user'], $result['session']),
        ]));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            AuditLogger::record('auth.logout', $user->conference_id, $user->id, 'user', $user->id, ['session_id' => $token->id]);
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->profile($request->user(), $request->user()->currentAccessToken())]);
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

        return response()->json(['user' => $this->profile($request->user(), $request->user()->currentAccessToken())]);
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

    /**
     * The signed-in profile, with the second step's state and the current session (L238, L239).
     *
     * @return array<string, mixed>
     */
    private function profile(User $user, mixed $token = null): array
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($user->teamId());
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $secondStep = SecondStep::state($user);
        $session = Sessions::current($token instanceof PersonalAccessToken ? $token : null, $user);
        if ($user->must_change_password || $secondStep['enrolment_required']) {
            return $this->minimalProfile($user) + ['second_step' => $secondStep, 'session' => $session];
        }
        // Tenant scope is unset on the unauthenticated login request, so wrap the
        // query in the user's own conference or postings come back empty there.
        // The user's current postings are read once for all three (the posting memo).
        // D101 (L342.3): a system owner's lists are read in the conference it reads reports of.
        $reading = $user->ownerReadingConferenceId();
        [$postings, $recipientForms, $views, $analysis] = app(CurrentConference::class)->within(
            $user->conference_id ?? $reading,
            fn () => $user->withPostingMemo(fn () => [
                $user->currentPostingList()->load(['district.zone', 'church', 'zone', 'unit']),
                RecipientResolver::recipientFormKeys($user),
                // L204: the dashboard's own rule (context.views).
                DashboardService::viewsFor($user),
                // L315.5.10: the analysis's audience, for the app's guard.
                TreasuryAccess::readsAnalysis($user),
            ]),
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
            // D101 (L342.3): the conference a system owner reads reports of, read-only; null for anyone else.
            'reading_conference' => $reading === null ? null : $this->conferenceOf(Conference::query()->find($reading)),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->effectivePermissions(),
            // District postings keep the old key and shape (clients read postings[0].district);
            // every current posting of any type is in all_postings (D40).
            'postings' => $postings->where('post_type', Posting::TYPE_DISTRICT)->filter(fn ($p) => $p->district !== null)->map(fn ($p) => [
                'id' => $p->id,
                'post_type' => $p->post_type,
                'position' => $p->position,
                'district' => ['id' => $p->district->id, 'name' => $p->district->name],
                'zone' => ['id' => $p->district->zone->id, 'name' => $p->district->zone->name, 'type' => $p->district->zone->type],
                'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
            ])->values(),
            'all_postings' => $postings->map(function ($p) {
                $zone = $p->zone ?? $p->district?->zone;

                return [
                    'id' => $p->id,
                    'post_type' => $p->post_type,
                    'position' => $p->position,
                    'district' => $p->district ? ['id' => $p->district->id, 'name' => $p->district->name] : null,
                    'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->name, 'type' => $zone->type] : null,
                    'church' => $p->church ? ['id' => $p->church->id, 'name' => $p->church->name] : null,
                    'unit' => $p->unit ? ['id' => $p->unit->id, 'key' => $p->unit->key, 'name' => $p->unit->name, 'kind' => $p->unit->kind] : null,
                    'starts_on' => $p->starts_on?->toDateString(),
                    'ends_on' => $p->ends_on?->toDateString(),
                ];
            })->values(),
            // Mirror of the zone postings (old clients read this); `type` tells a zone from the
            // station (D38): a station director gets the station view only (L177).
            'zone_leaderships' => $leaderships->map(fn ($l) => [
                'zone' => ['id' => $l->zone->id, 'code' => $l->zone->code, 'name' => $l->zone->name, 'type' => $l->zone->type],
                'type' => $l->zone->type,
            ])->values(),
            'recipient_forms' => $recipientForms,
            // L204: the views the user may switch between, as the dashboard's context.views.
            'views' => $views,
            'abilities' => ['treasury_analysis' => $analysis],
            'second_step' => $secondStep,
            'session' => $session,
        ];
    }

    /**
     * D76: while a temporary password is in force the account sees nothing but who it is, so the
     * app knows to ask for a new password; L238.4: the same while a required second step is not
     * set up. Same keys as the full profile; the lists are empty.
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
            'must_change_password' => (bool) $user->must_change_password,
            'password_temporary_until' => $user->password_temporary_until?->toIso8601String(),
            'conference' => $this->conference($user),
            // D101 (L342.3): the minimal profile reads nothing yet.
            'reading_conference' => null,
            'roles' => [],
            'permissions' => [],
            'postings' => [],
            'all_postings' => [],
            'zone_leaderships' => [],
            'recipient_forms' => [],
            'views' => [],
            'abilities' => ['treasury_analysis' => false],
        ];
    }

    /** @return array{id: int, name: string, slug: string, logo_url: ?string}|null */
    private function conference(User $user): ?array
    {
        return $this->conferenceOf($user->conference);
    }

    private function conferenceOf(?Conference $conference): ?array
    {
        return $conference ? [
            'id' => $conference->id,
            'name' => $conference->name,
            'slug' => $conference->slug,
            'logo_url' => $conference->logo_path ? url(Storage::url($conference->logo_path)) : null,
        ] : null;
    }
}
