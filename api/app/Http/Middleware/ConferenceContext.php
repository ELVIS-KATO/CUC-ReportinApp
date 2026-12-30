<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentConference;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/** Puts the signed-in user's conference in context for tenant scopes and spatie role lookups. */
class ConferenceContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $conferenceId = $user?->conference_id;
        app(CurrentConference::class)->set($conferenceId);
        // The team of the account's own roles: its stored conference, 0 for a system owner (global).
        app(PermissionRegistrar::class)->setPermissionsTeamId($user instanceof User ? $user->teamId() : 0);

        return $next($request);
    }
}
