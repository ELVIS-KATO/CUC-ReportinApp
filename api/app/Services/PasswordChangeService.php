<?php

namespace App\Services;

use App\Exceptions\AppException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A signed-in user changes their own password (profile screen, or the forced change after the IT
 * admin set a temporary one, D76). The new password is the user's own: the temporary flag and its
 * expiry are cleared, every other device is signed out, and the change is audited.
 */
final class PasswordChangeService
{
    public function change(User $user, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $password, ?int $keepTokenId): void
    {
        if (! Hash::check($current, $user->password)) {
            throw AppException::invalid('current_password_wrong', 'current_password');
        }
        if (hash_equals($current, $password)) {
            throw AppException::invalid('password_unchanged', 'password');
        }

        $wasTemporary = (bool) $user->must_change_password;
        DB::transaction(function () use ($user, $password, $keepTokenId, $wasTemporary) {
            $user->forceFill([
                'password' => $password, // hashed by the model cast
                'must_change_password' => false,
                'password_temporary_until' => null,
            ])->save();
            // Every other device is signed out; this one keeps its token.
            $tokens = $user->tokens();
            if ($keepTokenId !== null) {
                $tokens->where('id', '!=', $keepTokenId);
            }
            $tokens->delete();
            AuditLogger::record('auth.password_changed', $user->conference_id, $user->id, 'user', $user->id, [
                'was_temporary' => $wasTemporary,
                'tokens_revoked' => true,
            ]);
        });
        foreach (array_filter([$user->email, $user->phone]) as $identifier) {
            RateLimiter::clear(LoginService::identifierKey($identifier));
        }
    }
}
