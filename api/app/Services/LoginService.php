<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sign-in with email or phone plus password (section 11.4). Throttle: 5 failures per account
 * identifier in 15 minutes locks it for 15 minutes; 40 per IP address. The check runs before the
 * password is verified, and unknown accounts are throttled the same way, so the throttle reveals
 * nothing about which accounts exist. A successful sign-in clears the identifier counter.
 */
final class LoginService
{
    public const MAX_PER_IDENTIFIER = 5;

    public const MAX_PER_IP = 40;

    public const DECAY_SECONDS = 15 * 60;

    /** @return array{user: User, token: string} */
    public function login(string $identifier, string $password, ?string $ip, string $deviceName): array
    {
        $idKey = self::identifierKey($identifier);
        $ipKey = 'login:ip:'.($ip ?? 'unknown');

        foreach ([[$idKey, self::MAX_PER_IDENTIFIER], [$ipKey, self::MAX_PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                throw new AppException(429, 'too_many_attempts', ['minutes' => (int) ceil($seconds / 60)], headers: ['Retry-After' => (string) $seconds]);
            }
        }

        $user = $this->findByIdentifier($identifier);
        // Verify against a dummy hash for unknown accounts so timing does not reveal them.
        $valid = Hash::check($password, $user?->password ?? self::dummyHash());
        if (! $user || ! $valid) {
            RateLimiter::hit($idKey, self::DECAY_SECONDS);
            RateLimiter::hit($ipKey, self::DECAY_SECONDS);
            throw new AppException(401, 'invalid_credentials');
        }
        RateLimiter::clear($idKey);

        match ($user->status) {
            'rejected' => throw AppException::forbidden('account_rejected'),
            'deactivated' => throw AppException::forbidden('account_deactivated'),
            default => null,
        };

        // D76: a temporary password stops working once its time is up. Reached only with the right
        // password, so this answer reveals nothing a wrong password would not.
        if (TemporaryPasswordService::expired($user)) {
            AuditLogger::record('auth.temporary_password_expired', $user->conference_id, $user->id, 'user', $user->id);
            throw new AppException(401, 'temporary_password_expired');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        AuditLogger::record('auth.login', $user->conference_id, $user->id, 'user', $user->id,
            $user->must_change_password ? ['temporary_password' => true] : []);

        return ['user' => $user, 'token' => $user->createToken(mb_substr($deviceName, 0, 100))->plainTextToken];
    }

    /** Rate-limiter key of one sign-in identifier (email or phone as typed). */
    public static function identifierKey(string $identifier): string
    {
        return 'login:id:'.hash('sha256', mb_strtolower(trim($identifier)));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('not-a-real-password');
    }

    /**
     * Email is matched case-insensitively; a phone in any common format is normalised first.
     * If the same email exists in two conferences, sign-in is ambiguous and refused (phone works).
     */
    private function findByIdentifier(string $identifier): ?User
    {
        $identifier = trim($identifier);
        $query = User::query();
        if (str_contains($identifier, '@')) {
            $query->where('email', mb_strtolower($identifier));
        } else {
            $phone = Phone::normalize($identifier);
            if (! $phone) {
                return null;
            }
            $query->where('phone', $phone);
        }
        $matches = $query->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
