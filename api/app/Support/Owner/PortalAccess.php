<?php

namespace App\Support\Owner;

use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who may use the owner portal (L267.1): an approved account that holds `system.portal` in its own
 * team, has a confirmed authenticator and no temporary password. The session's fingerprint ends
 * every portal session of an account whose password, status or second step changes.
 */
final class PortalAccess
{
    /** Session keys of the portal. */
    public const SIGNED_IN_AT = 'owner.signed_in_at';

    public const LAST_SEEN_AT = 'owner.last_seen_at';

    public const FINGERPRINT = 'owner.fingerprint';

    public const CHALLENGE = 'owner.challenge';

    /** Does the account hold `system.portal`, read in its own team (system owners: team 0)? */
    public static function isOwner(User $user): bool
    {
        return self::can($user, 'system.portal');
    }

    /** Does the account hold the permission, read in its own team (system owners: team 0; L283.7)? */
    public static function can(User $user, string $permission): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($user->teamId());
        $user->unsetRelation('roles')->unsetRelation('permissions');
        try {
            return $user->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        } finally {
            $registrar->setPermissionsTeamId($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /** May the account be signed in to the portal now? */
    public static function canEnter(User $user): bool
    {
        return $user->status === 'approved'
            && ! $user->trashed()
            && ! $user->must_change_password
            && $user->totp_confirmed_at !== null
            && self::isOwner($user);
    }

    /**
     * What a portal session was opened with: the password, the status and the authenticator. Any
     * change of them ends the session at its next request (L267.3).
     */
    public static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', implode('|', [
            $user->id,
            (string) $user->getAuthPassword(),
            (string) $user->status,
            (string) $user->totp_confirmed_at?->getTimestamp(),
            (string) $user->deleted_at?->getTimestamp(),
        ]), (string) config('app.key'));
    }
}
