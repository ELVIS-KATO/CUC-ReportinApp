<?php

namespace App\Support;

use App\Support\Settings\Settings;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Signs a token out after the conference's `session.idle_timeout_minutes` without use (section 11.4,
 * L8; default 120). Hooked into Sanctum's token
 * validation, which runs BEFORE Sanctum refreshes last_used_at (a middleware would only ever see a
 * fresh timestamp). Sanctum's `expiration` config is the absolute lifetime.
 */
final class IdleTokens
{
    /** Request attribute that turns the 401 into the more helpful `session_expired` code. */
    public const EXPIRED_FLAG = 'cuc.session_expired';

    public static function register(): void
    {
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $lastUsed = $token->last_used_at ?? $token->created_at;
            if ($isValid && $lastUsed?->lt(now()->subMinutes(self::idleMinutes($token)))) {
                $token->delete();
                app(Request::class)->attributes->set(self::EXPIRED_FLAG, true);

                return false;
            }

            return $isValid;
        });
    }

    /** The idle limit of the token owner's conference (system owners: the default). */
    public static function idleMinutes(PersonalAccessToken $token): int
    {
        $conferenceId = $token->tokenable?->conference_id;
        $minutes = $conferenceId === null
            ? Settings::defaultOf('session.idle_timeout_minutes')
            : Settings::instance()->get('session.idle_timeout_minutes', (int) $conferenceId);

        return max(5, (int) $minutes);
    }
}
