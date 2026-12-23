<?php

namespace App\Http\Middleware;

use App\Exceptions\AppException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * D76: an account holding a temporary password (set by the IT admin) can do nothing but change it
 * or sign out. Every route behind this middleware answers 403 password_change_required until then;
 * only GET /me (minimal), POST /auth/password and POST /auth/logout sit outside it.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            throw AppException::forbidden('password_change_required');
        }

        return $next($request);
    }
}
