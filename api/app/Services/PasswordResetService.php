<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

/**
 * Self-service password reset by email (D46, D61), on Laravel's password broker: hashed,
 * single-use tokens that expire (config auth.passwords.users), one link a minute per account.
 * No SMS is ever sent.
 *
 * Timing: the broker's own 200 ms timebox is shorter than a real account's path (token hashing,
 * inserts, the queued mail, the audit write), so each whole method here runs in a second, outer
 * timebox (TIMEBOX_MICROSECONDS) that outlasts the slowest path. An unknown, pending, ambiguous
 * or real email, and any rejected token, all answer after the same budget. Only a completed
 * reset returns early: it proves nothing the caller did not already know (they held the token).
 * Bcrypt of the new password runs only on that early-returning success path.
 *
 * Only an approved account can reset. Emails are unique per conference, not globally; when one
 * email belongs to approved accounts in two conferences the reset is refused, because the
 * broker's token table is keyed by email and could not tell the two apart (sign-in refuses the
 * same ambiguity, see LoginService).
 */
final class PasswordResetService
{
    /** Minimum duration of every forgot/reset answer; comfortably above the slowest real path. */
    public const TIMEBOX_MICROSECONDS = 1_000_000;

    public function __construct(private readonly Timebox $timebox) {}

    /** Sends a reset link when the email names exactly one approved account; silent otherwise. */
    public function sendLink(string $email): void
    {
        // Never returns early: every answer, account or not, takes the whole budget.
        $this->timebox->dontReturnEarly()->call(function () use ($email) {
            $email = self::normalise($email);
            $user = self::soleApprovedUser($email);

            // Through the broker even with no account, so the work done is as alike as possible.
            $status = Password::broker()->sendResetLink(['email' => $email, self::only($user)]);
            if ($user && $status === Password::RESET_LINK_SENT) {
                AuditLogger::record('auth.password_reset_requested', $user->conference_id, $user->id, 'user', $user->id);
            }
        }, self::TIMEBOX_MICROSECONDS);
    }

    /** Resets the password, signs the account out everywhere and audits it; 422 on a bad token. */
    public function reset(string $email, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        // A bad token, or an unknown email, throws inside the timebox and so waits out the whole budget.
        $this->timebox->dontReturnEarly()->call(function (Timebox $timebox) use ($email, $token, $password) {
            $email = self::normalise($email);
            $user = self::soleApprovedUser($email);

            $status = Password::broker()->reset(
                ['email' => $email, 'token' => $token, 'password' => $password, self::only($user)],
                function (User $user, string $password) {
                    DB::transaction(function () use ($user, $password) {
                        $user->forceFill([
                            'password' => $password, // hashed by the model cast
                            'remember_token' => Str::random(60),
                            'must_change_password' => false,
                            'password_temporary_until' => null,
                        ])->save();
                        $user->tokens()->delete();
                        AuditLogger::record('auth.password_reset', $user->conference_id, $user->id, 'user', $user->id, [
                            'tokens_revoked' => true,
                        ]);
                    });
                    RateLimiter::clear(LoginService::identifierKey($user->email));
                    event(new PasswordReset($user));
                },
            );

            if ($status !== Password::PASSWORD_RESET) {
                throw AppException::invalid('invalid_reset_token', 'token');
            }

            // Only the holder of a valid token gets here; answering sooner reveals nothing new.
            $timebox->returnEarly();
        }, self::TIMEBOX_MICROSECONDS);
    }

    private static function normalise(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function soleApprovedUser(string $email): ?User
    {
        $users = User::query()->where('email', $email)->where('status', 'approved')->limit(2)->get();

        return $users->count() === 1 ? $users->first() : null;
    }

    /** Broker credential constraint: the lookup returns this one account, or nothing when there is none. */
    private static function only(?User $user): \Closure
    {
        return $user
            ? fn (Builder $query) => $query->whereKey($user->getKey())->where('status', 'approved')
            : fn (Builder $query) => $query->whereRaw('1 = 0');
    }
}
