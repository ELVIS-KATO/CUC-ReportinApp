<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentConference;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * D101 (Q33, L341.8, L342.3): system owners read every report of the home conference, read-only,
 * as the officers do. On a reading route (GET or HEAD only, `owner.reading` in routes/api.php) a
 * global account whose `system_owner` role holds `reports.view.all` reads the home conference: the
 * tenant scope is set to it and the account answers it as its `conference_id` for this request
 * (User::readAs). The permission team stays 0, so its own global roles still decide what it may
 * see; the D2 guard and the giving audit apply as to any D2 role. Every other account, route and
 * method is untouched. It runs after ConferenceContext and before the route's models are bound.
 */
class OwnerReading
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $request->isMethodSafe() && ($home = $user->ownerReadingConferenceId()) !== null) {
            $user->readAs($home);
            app(CurrentConference::class)->set($home);
        }

        return $next($request);
    }
}
