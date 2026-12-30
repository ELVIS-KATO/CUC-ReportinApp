<?php

namespace App\Services\Auth;

use App\Exceptions\AppException;
use App\Models\SignInLock;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\SecurityNotification;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\RevokedTokens;
use App\Support\Access;
use App\Support\Security\Base32;
use App\Support\Security\Totp;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Random\Randomizer;
use Spatie\Permission\PermissionRegistrar;

/**
 * The second step at sign-in (D46, L238): who must use it, and the account's authenticator,
 * recovery codes and email fallback. Codes, secrets and the QR are never logged or audited; the
 * answers that carry them are `no-store` (the controllers').
 */
final class SecondStep
{
    /** Always required, whatever the setting (L238.2). */
    public const ALWAYS_ROLES = [Access::SYSTEM_OWNER, Access::IT_ADMIN, ...Access::OFFICERS];

    /** The roles `security.second_step_extra_roles` may add: every other role that signs in (L238.2). */
    public const EXTRA_ROLE_OPTIONS = [Access::OFFICER_ASSISTANT, Access::DEPARTMENTAL_DIRECTOR, Access::ZONE_LEADER, Access::DELEGATED_USER];

    public const RECOVERY_CODES = 10;

    /** Recovery code characters: no 0, O, 1 or I, which are read for each other. */
    public const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** A started authenticator waits this long for its first code (contract). */
    public const PENDING_MINUTES = 15;

    public const PENDING_ATTEMPTS = 5;

    /** After someone else changes the account's email, the email fallback stays off this long (L238.7). */
    public const EMAIL_BLOCK_HOURS = 72;

    /**
     * Every role that must use the second step whatever the setting: the always roles, and every
     * role granted `giving.view` (D2, D24, D51), read from the grant table so a role that gains
     * giving later is covered.
     *
     * @return list<string>
     */
    public static function requiredRoles(): array
    {
        $giving = array_keys(array_filter(Access::grants(), fn (array $permissions) => in_array('giving.view', $permissions, true)));

        return array_values(array_unique([...self::ALWAYS_ROLES, ...$giving]));
    }

    /** @return list<string> the roles the conference's setting adds (system owners: none) */
    public static function extraRoles(?int $conferenceId): array
    {
        if ($conferenceId === null) {
            return [];
        }

        return array_values(array_intersect(
            (array) Settings::instance()->get('security.second_step_extra_roles', $conferenceId),
            self::EXTRA_ROLE_OPTIONS,
        ));
    }

    /** Must this account use the second step (L238.2)? */
    public static function requiredFor(User $user): bool
    {
        // The account's own conference's setting (L347 F1: not the conference a system owner reads).
        return self::requiredForRoles(self::roleNames($user), $user->storedConferenceId());
    }

    /** @param  list<string>  $roles */
    public static function requiredForRoles(array $roles, ?int $conferenceId): bool
    {
        return array_intersect($roles, [...self::requiredRoles(), ...self::extraRoles($conferenceId)]) !== [];
    }

    /** Is the authenticator confirmed? Read from the timestamp only, so no secret is decrypted. */
    public static function enabled(User $user): bool
    {
        return $user->totp_confirmed_at !== null;
    }

    /**
     * Required but not set up: the restricted session of L238.4. Only an approved account is asked:
     * a pending one keeps its pending answer, and enrolment starts at the first sign-in after
     * approval (Lead, 2026-12-28).
     */
    public static function enrolmentRequired(User $user): bool
    {
        return $user->status === 'approved' && ! self::enabled($user) && self::requiredFor($user);
    }

    /** @return array{required: bool, enabled: bool, enrolment_required: bool} */
    public static function state(User $user): array
    {
        $required = self::requiredFor($user);
        $enabled = self::enabled($user);

        return ['required' => $required, 'enabled' => $enabled, 'enrolment_required' => $user->status === 'approved' && $required && ! $enabled];
    }

    /**
     * The account's role names in its own conference (global roles under team 0). When the
     * permission registrar is already on that team (every signed-in request, ConferenceContext), the
     * `roles` relation is read, which the permission checks after it reuse; otherwise one query.
     *
     * @return list<string>
     */
    public static function roleNames(User $user): array
    {
        // L347 F1: the stored team, not the conference a system owner reads on a reading route.
        $team = $user->teamId();
        $current = app(PermissionRegistrar::class)->getPermissionsTeamId();
        if ($current !== null && (int) $current === $team) {
            return $user->roles->pluck('name')->all();
        }

        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.conference_id', $team)
            ->pluck('roles.name')->all();
    }

    /**
     * roleNames for many accounts in one query (L265.4), each in its own team.
     *
     * @param  iterable<User>  $users
     * @return array<int, list<string>> by account id
     */
    public static function roleNamesOf(iterable $users): array
    {
        $users = collect($users)->keyBy('id');
        $out = $users->map(fn () => [])->all();
        if ($users->isEmpty()) {
            return [];
        }
        $rows = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', User::class)->whereIn('model_has_roles.model_id', $users->keys()->all())
            ->get(['model_has_roles.model_id', 'model_has_roles.conference_id', 'roles.name']);
        foreach ($rows as $row) {
            $id = (int) $row->model_id;
            if ((int) $row->conference_id === ($users->get($id)?->teamId() ?? 0)) {
                $out[$id][] = (string) $row->name;
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- codes

    /** The digits of a typed code: spaces ignored. */
    public static function digits(string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }

    /**
     * Checks a code from the account's authenticator and uses up its step, so it is never accepted
     * again (L238.1). The step is taken in one conditional update: two requests with one code cannot
     * both pass.
     */
    public static function checkTotp(User $user, #[\SensitiveParameter] string $code): bool
    {
        if (! self::enabled($user) || $user->totp_secret === null) {
            return false;
        }
        $step = Totp::verify(Base32::decode($user->totp_secret), self::digits($code), now()->getTimestamp(), $user->totp_last_step);
        if ($step === null) {
            return false;
        }
        $taken = User::query()->whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('totp_last_step')->orWhere('totp_last_step', '<', $step))
            ->update(['totp_last_step' => $step]);
        if ($taken === 0) {
            return false;
        }
        $user->forceFill(['totp_last_step' => $step])->syncOriginalAttribute('totp_last_step');

        return true;
    }

    /** A recovery code as stored before hashing: upper case, without spaces or the dash; null if malformed. */
    public static function normaliseRecoveryCode(string $input): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $input));

        return preg_match('/^['.self::RECOVERY_ALPHABET.']{10}$/', $code) === 1 ? $code : null;
    }

    public static function hashRecoveryCode(#[\SensitiveParameter] string $normalised): string
    {
        return hash_hmac('sha256', $normalised, 'recovery-code|'.config('app.key'));
    }

    public static function recoveryCodesLeft(User $user): int
    {
        return count((array) ($user->recovery_codes ?? []));
    }

    /** Is this one of the account's unused recovery codes? Nothing is spent (L265.5). */
    public static function hasRecoveryCode(User $user, #[\SensitiveParameter] string $input): bool
    {
        $normalised = self::normaliseRecoveryCode($input);
        if ($normalised === null) {
            return false;
        }
        $hash = self::hashRecoveryCode($normalised);
        $codes = (array) (User::query()->whereKey($user->id)->value('recovery_codes') ?? []);
        foreach ($codes as $stored) {
            if (is_string($stored) && hash_equals($stored, $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Uses up one recovery code (L238.1): the number left, or null when the code is not one of the
     * account's. The row is locked while the list changes, so a code works once.
     */
    public static function useRecoveryCode(User $user, #[\SensitiveParameter] string $input): ?int
    {
        $normalised = self::normaliseRecoveryCode($input);
        if ($normalised === null) {
            return null;
        }
        $hash = self::hashRecoveryCode($normalised);

        return DB::transaction(function () use ($user, $hash) {
            $fresh = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $codes = array_values((array) ($fresh?->recovery_codes ?? []));
            $index = null;
            foreach ($codes as $i => $stored) {
                if (is_string($stored) && hash_equals($stored, $hash)) {
                    $index = $i;
                }
            }
            if ($index === null) {
                return null;
            }
            array_splice($codes, $index, 1);
            $fresh->forceFill(['recovery_codes' => $codes])->save();
            $user->forceFill(['recovery_codes' => $codes])->syncOriginalAttribute('recovery_codes');

            return count($codes);
        });
    }

    /**
     * Ten new recovery codes, `XXXXX-XXXXX`, from the operating system's random source.
     *
     * @return list<string>
     */
    public static function newRecoveryCodes(): array
    {
        $randomizer = new Randomizer;
        $codes = [];
        while (count($codes) < self::RECOVERY_CODES) {
            $code = $randomizer->getBytesFromString(self::RECOVERY_ALPHABET, 10);
            $codes[$code] = substr($code, 0, 5).'-'.substr($code, 5);
        }

        return array_values($codes);
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function hashes(array $codes): array
    {
        return array_map(fn (string $code) => self::hashRecoveryCode((string) self::normaliseRecoveryCode($code)), $codes);
    }

    /** A current TOTP or one of the account's recovery codes (the second one used up). */
    public static function checkTotpOrRecovery(User $user, #[\SensitiveParameter] string $code): bool
    {
        if (self::checkTotp($user, $code)) {
            return true;
        }
        $left = self::useRecoveryCode($user, $code);
        if ($left !== null) {
            AuditLogger::record('auth.recovery_code.used', $user->conference_id, $user->id, 'user', $user->id, ['remaining' => $left]);

            return true;
        }

        return false;
    }

    // ---------------------------------------------------------------- email fallback (L238.7)

    /** @return array{available: bool, reason: ?string, blocked_until: ?CarbonImmutable} */
    public static function emailFallback(User $user): array
    {
        if (blank($user->email)) {
            return ['available' => false, 'reason' => 'no_email', 'blocked_until' => null];
        }
        $until = $user->email_fallback_blocked_until;
        if ($until !== null && $until->isFuture()) {
            return ['available' => false, 'reason' => 'email_recently_changed', 'blocked_until' => $until->toImmutable()];
        }

        return ['available' => true, 'reason' => null, 'blocked_until' => null];
    }

    /** "j•••@g•••.com": enough to recognise the address, not to learn it. */
    public static function emailHint(?string $email): ?string
    {
        if (blank($email) || ! str_contains((string) $email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', (string) $email, 2);
        $dot = strrpos($domain, '.');
        $name = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld = $dot === false ? '' : substr($domain, $dot);

        return mb_substr($local, 0, 1).'•••@'.mb_substr($name, 0, 1).'•••'.$tld;
    }

    public static function hashEmailCode(#[\SensitiveParameter] string $code, int $challengeId): string
    {
        return hash_hmac('sha256', $code.'|'.$challengeId, 'email-code|'.config('app.key'));
    }

    /**
     * L238.7: someone other than the user changed the account's email. The email fallback stays off
     * for 72 hours, so "change the email, then use the email code" does not work, and the old
     * address is told (never the new one).
     */
    public static function emailChangedByOther(User $user, ?string $oldEmail, ?User $by): void
    {
        $until = now()->addHours(self::EMAIL_BLOCK_HOURS);
        $user->forceFill(['email_fallback_blocked_until' => $until])->save();
        if (filled($oldEmail)) {
            Notification::route('mail', $oldEmail)->notify(new EmailChangedNotification($user->name, $user->conference_id));
        }
        AuditLogger::record('auth.email_fallback_blocked', $user->conference_id, $by?->id, 'user', $user->id, [
            'until' => $until->toIso8601String(), 'old_address_told' => filled($oldEmail),
        ]);
    }

    // ---------------------------------------------------------------- the account's own changes

    /** Checks the account's current password, else `422 current_password_wrong` on $field. */
    public static function assertPassword(User $user, #[\SensitiveParameter] string $password, string $field = 'current_password'): void
    {
        if (! Hash::check($password, $user->password)) {
            throw AppException::invalid('current_password_wrong', $field);
        }
    }

    /**
     * Starts setting up an authenticator, or replacing one: a new secret, pending 15 minutes. A new
     * start replaces an earlier pending one.
     *
     * @return array{secret: string, expires_at: CarbonImmutable}
     */
    public static function startTotp(User $user): array
    {
        $secret = Base32::encode(Totp::newSecret(), pad: false);
        $until = CarbonImmutable::now()->addMinutes(self::PENDING_MINUTES);
        $user->forceFill(['totp_pending_secret' => $secret, 'totp_pending_until' => $until, 'totp_pending_attempts' => 0])->save();

        return ['secret' => $secret, 'expires_at' => $until];
    }

    /** @return array{expires_at: CarbonImmutable}|null the pending authenticator, while it can still be confirmed */
    public static function pending(User $user): ?array
    {
        $until = $user->totp_pending_until;
        if ($until === null || $until->isPast() || $user->totp_pending_attempts >= self::PENDING_ATTEMPTS) {
            return null;
        }

        return ['expires_at' => $until->toImmutable()];
    }

    /**
     * Confirms the pending authenticator with a code from it (L238.4): it becomes the account's,
     * ten new recovery codes replace the old ones, and every other token of the account is
     * revoked. Returns the codes, shown once.
     *
     * @return array{recovery_codes: list<string>, confirmed_at: CarbonImmutable}
     */
    public static function confirmTotp(User $user, #[\SensitiveParameter] string $code, ?int $keepTokenId): array
    {
        if (self::pending($user) === null || $user->totp_pending_secret === null) {
            throw AppException::conflict('second_step_no_pending');
        }
        $step = Totp::verify(Base32::decode($user->totp_pending_secret), self::digits($code), now()->getTimestamp());
        if ($step === null) {
            $attempts = $user->totp_pending_attempts + 1;
            $user->forceFill($attempts >= self::PENDING_ATTEMPTS
                ? ['totp_pending_secret' => null, 'totp_pending_until' => null, 'totp_pending_attempts' => 0]
                : ['totp_pending_attempts' => $attempts])->save();

            throw self::codeInvalid(max(0, self::PENDING_ATTEMPTS - $attempts));
        }

        $replaced = self::enabled($user);
        $codes = self::newRecoveryCodes();
        $confirmedAt = CarbonImmutable::now();
        $revoked = DB::transaction(function () use ($user, $step, $codes, $confirmedAt, $keepTokenId) {
            $user->forceFill([
                'totp_secret' => $user->totp_pending_secret,
                'totp_confirmed_at' => $confirmedAt,
                'totp_last_step' => $step,
                'totp_pending_secret' => null,
                'totp_pending_until' => null,
                'totp_pending_attempts' => 0,
                'recovery_codes' => self::hashes($codes),
            ])->save();
            $others = $user->tokens();
            if ($keepTokenId !== null) {
                $others->where('id', '!=', $keepTokenId);
            }

            return $others->delete();
        });
        AuditLogger::record('auth.second_step.enrolled', $user->conference_id, $user->id, 'user', $user->id, [
            'method' => 'totp', 'replaced' => $replaced, 'tokens_revoked' => (int) $revoked,
        ]);
        self::tell($user, 'enrolled');

        return ['recovery_codes' => $codes, 'confirmed_at' => $confirmedAt];
    }

    /**
     * New recovery codes for an enrolled account; the old ones stop working.
     *
     * @return list<string>
     */
    public static function regenerateRecoveryCodes(User $user): array
    {
        $codes = self::newRecoveryCodes();
        $user->forceFill(['recovery_codes' => self::hashes($codes)])->save();
        AuditLogger::record('auth.recovery_codes.regenerated', $user->conference_id, $user->id, 'user', $user->id, ['count' => count($codes)]);
        self::tell($user, 'recovery_codes_regenerated');

        return $codes;
    }

    /** Turns the second step off (only for an account that does not need it; the caller checks). */
    public static function disable(User $user): void
    {
        $user->forceFill(self::clearedColumns())->save();
        AuditLogger::record('auth.second_step.disabled', $user->conference_id, $user->id, 'user', $user->id);
        self::tell($user, 'disabled');
    }

    /**
     * L241.2: someone else resets the account's second step (a system owner at the console, or the
     * IT admin's `POST /admin/users/{id}/second-step/reset`). The authenticator and the recovery
     * codes go, every device is signed out and both locks are cleared (L257.3: a reset by someone
     * else clears the second-step lock too); the holder enrols again at the next sign-in. The caller
     * checks who may do it and that a second step is set.
     */
    public static function resetByOther(User $user, ?User $by, string $reason): void
    {
        DB::transaction(function () use ($user, $by, $reason) {
            $user->forceFill(self::clearedColumns())->save();
            RevokedTokens::revokeAll($user, 'second_step_reset');
            AuditLogger::record('auth.second_step.reset', $user->conference_id, $by?->id, 'user', $user->id, ['reason' => $reason]);
        });
        SignInLocks::clearFor($user);
        self::tell($user, 'reset');
    }

    /** @return array<string, mixed> the columns that hold no second step */
    public static function clearedColumns(): array
    {
        return [
            'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null,
            'totp_pending_secret' => null, 'totp_pending_until' => null, 'totp_pending_attempts' => 0,
            'recovery_codes' => null,
        ];
    }

    /**
     * L265.4: a code typed inside a session (replacing the authenticator, new recovery codes,
     * turning the second step off) counts towards the account's second-step lock as a sign-in's
     * does. While the lock lasts, `429 second_step_locked` before the code is read; a wrong code is
     * audited `auth.second_step.failed {context: session}`; a right one clears the count. A blank
     * code is refused without counting.
     */
    public static function assertSessionCode(User $user, #[\SensitiveParameter] ?string $code, bool $recoveryAllowed, string $action): void
    {
        $hash = SignInLocks::secondStepHash($user->id);
        $locked = SignInLocks::remaining(SignInLock::SECOND_STEP, $hash);
        if ($locked !== null) {
            throw self::lockedFor($locked);
        }
        if (blank($code)) {
            throw self::codeInvalid();
        }
        $ok = $recoveryAllowed ? self::checkTotpOrRecovery($user, (string) $code) : self::checkTotp($user, (string) $code);
        if ($ok) {
            RateLimiter::clear(SignInLocks::counterKey(SignInLock::SECOND_STEP, $hash));

            return;
        }
        AuditLogger::record('auth.second_step.failed', $user->conference_id, $user->id, 'user', $user->id, ['context' => 'session', 'action' => $action]);
        $lock = SignInLocks::fail(SignInLock::SECOND_STEP, $hash, SignInLocks::MAX_SECOND_STEP_FAILURES, $user, null);
        if ($lock !== null) {
            AuditLogger::record('auth.second_step.locked', $user->conference_id, $user->id, 'user', $user->id, $lock + ['context' => 'session']);
        }

        throw self::codeInvalid(null, $lock === null ? null : CarbonImmutable::now()->addMinutes($lock['minutes']));
    }

    /** `429 second_step_locked {minutes, locked_until}`, with `Retry-After`. */
    public static function lockedFor(int $seconds): AppException
    {
        return new AppException(429, 'second_step_locked', ['minutes' => (int) ceil($seconds / 60)],
            details: ['minutes' => (int) ceil($seconds / 60), 'locked_until' => CarbonImmutable::now()->addSeconds($seconds)->toIso8601String()],
            headers: ['Retry-After' => (string) $seconds]);
    }

    /**
     * `422 second_step_code_invalid` in the usual envelope: `details {field: "code", attempts_left?,
     * locked_until?}`; `locked_until` only when this failure locked the second step.
     */
    public static function codeInvalid(?int $attemptsLeft = null, ?CarbonImmutable $lockedUntil = null): AppException
    {
        return new AppException(422, 'second_step_code_invalid', details: array_filter(
            ['field' => 'code', 'attempts_left' => $attemptsLeft, 'locked_until' => $lockedUntil?->toIso8601String()], fn ($v) => $v !== null,
        ));
    }

    /** `security_second_step_changed`, in the app and by email when the account has one. */
    private static function tell(User $user, string $change): void
    {
        $replace = ['change' => $change, 'what' => __("cuc.security.second_step_change.{$change}")];
        NotificationService::notify([$user], $user->conference_id, 'security_second_step_changed', $replace, ['change' => $change]);
        if (filled($user->email)) {
            $user->notify(new SecurityNotification('security_second_step_changed', $replace));
        }
    }
}
