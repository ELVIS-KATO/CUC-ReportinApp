<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Temporary passwords (D76). Every password the IT admin sets, for a new account or a reset, is
 * temporary: the account may only change its password until the user chooses their own, and the
 * temporary one stops working after `auth.temporary_password_hours` (72) if it has not been used.
 * Setting one is audited (by whom, never the password) and the user is emailed (no password).
 */
final class TemporaryPasswordService
{
    /** A password for the IT admin to pass on when they do not choose one. */
    public static function generate(): string
    {
        return 'Tmp-'.Str::random(10).'1';
    }

    /**
     * The user attributes that make a password temporary; for a new account, passed to create().
     *
     * @return array{password: string, must_change_password: true, password_temporary_until: CarbonImmutable}
     */
    public static function attributes(#[\SensitiveParameter] string $password): array
    {
        return [
            'password' => $password, // hashed by the model cast
            'must_change_password' => true,
            'password_temporary_until' => CarbonImmutable::now()->addHours((int) config('auth.temporary_password_hours', 72)),
        ];
    }

    /** True when the user holds a temporary password whose time is up. Null expiry: set before D76. */
    public static function expired(User $user): bool
    {
        return $user->must_change_password
            && $user->password_temporary_until !== null
            && $user->password_temporary_until->isPast();
    }

    /** Reset: the account gets a new temporary password and is signed out everywhere. */
    public function reset(User $user, #[\SensitiveParameter] string $password, User $by): void
    {
        $user->forceFill(self::attributes($password))->save();
        $user->tokens()->delete();
        // The IT admin's reset is the way out of a lockout too.
        foreach (array_filter([$user->email, $user->phone]) as $identifier) {
            RateLimiter::clear(LoginService::identifierKey($identifier));
        }
        $this->announce($user, $by, 'reset');
    }

    /** Audits a temporary password just set on the account and emails the user (never the password). */
    public function announce(User $user, User $by, string $reason): void
    {
        $emailed = filled($user->email);
        AuditLogger::record('auth.temporary_password_set', $user->conference_id, $by->id, 'user', $user->id, [
            'reason' => $reason,
            'expires_at' => $user->password_temporary_until?->toIso8601String(),
            'emailed' => $emailed,
        ]);
        if ($emailed && $user->password_temporary_until !== null) {
            $user->notify(new TemporaryPasswordNotification($user->password_temporary_until));
        }
    }
}
