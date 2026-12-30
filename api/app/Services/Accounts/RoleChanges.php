<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Services\AuditLogger;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every grant and removal of a role, audited (L243.2): `role.grant` and `role.revoke`
 * `{role, via, posting_id?}`, on the account, by the person who caused it (null for a scheduled
 * task or the console). `via` is `posting` (roles follow postings, D31), `admin` (an
 * administrator's action) or `console` (`users:privileged`). Nothing is written when the account
 * already held, or did not hold, the role. Roles live in the account's team (its conference, or 0
 * for a system owner).
 */
final class RoleChanges
{
    public static function grant(User $user, string $role, string $via, ?User $actor = null, ?int $postingId = null, array $meta = []): bool
    {
        return self::inTeam($user, function () use ($user, $role, $via, $actor, $postingId, $meta) {
            $user->unsetRelation('roles');
            if ($user->hasRole($role)) {
                return false;
            }
            $user->assignRole($role);
            self::audit('role.grant', $user, $role, $via, $actor, $postingId, $meta);

            return true;
        });
    }

    public static function revoke(User $user, string $role, string $via, ?User $actor = null, ?int $postingId = null, array $meta = []): bool
    {
        return self::inTeam($user, function () use ($user, $role, $via, $actor, $postingId, $meta) {
            $user->unsetRelation('roles');
            if (! $user->hasRole($role)) {
                return false;
            }
            $user->removeRole($role);
            self::audit('role.revoke', $user, $role, $via, $actor, $postingId, $meta);

            return true;
        });
    }

    private static function audit(string $action, User $user, string $role, string $via, ?User $actor, ?int $postingId, array $meta): void
    {
        AuditLogger::record($action, $user->conference_id, $actor?->id, 'user', $user->id, array_filter(
            ['role' => $role, 'via' => $via, 'posting_id' => $postingId, ...$meta], fn ($v) => $v !== null,
        ));
    }

    private static function inTeam(User $user, callable $callback): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($user->teamId());
        try {
            return (bool) $callback();
        } finally {
            $registrar->setPermissionsTeamId($previous);
        }
    }
}
