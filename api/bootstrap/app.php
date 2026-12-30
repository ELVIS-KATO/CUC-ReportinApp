<?php

use App\Exceptions\AppException;
use App\Http\Middleware\ConferenceContext;
use App\Http\Middleware\EnsureApproved;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureSecondStep;
use App\Http\Middleware\MaintenanceAndUpdate;
use App\Http\Middleware\NoStoreGiving;
use App\Http\Middleware\Owner\OwnerPortalGate;
use App\Http\Middleware\OwnerReading;
use App\Http\Middleware\RequestLog;
use App\Http\Middleware\SecurityHeaders;
use App\Services\RevokedTokens;
use App\Support\IdleTokens;
use App\Support\Owner\OwnerErrors;
use App\Support\Owner\OwnerHost;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** One JSON error shape for the whole API: { error: { code, message, details } }. */
$error = fn (string $code, int $status, mixed $details = null) => response()->json(
    ['error' => ['code' => $code, 'message' => __("cuc.errors.{$code}"), 'details' => $details]],
    $status,
);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'conference' => ConferenceContext::class,
            'approved' => EnsureApproved::class,
            'password.changed' => EnsurePasswordChanged::class,
            'second.step' => EnsureSecondStep::class,
            'permission' => PermissionMiddleware::class,
            'owner.reading' => OwnerReading::class,
        ]);
        // Tenant scope must be in context before implicit route-model binding resolves
        // conference-scoped models ({form:key}, {submission}); auth has already run by then.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ConferenceContext::class,
        );
        // D76: a temporary-password account is refused before any model is looked up, so a route
        // with an id answers password_change_required whether or not the id exists.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsurePasswordChanged::class,
        );
        // L238.4: then an account that must set up the second step, also before any model lookup.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsureSecondStep::class,
        );
        // D101 (L342.3): a system owner's reading conference, after ConferenceContext and before
        // the route's models are bound, so {submission} and {district} resolve in it.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            OwnerReading::class,
        );
        // L240.3: nosniff, no framing, no referrer, and HSTS over HTTPS on every answer.
        $middleware->append(SecurityHeaders::class);
        // G1 (phase 8, D2): an answer that showed members' giving is never cached or revalidated.
        $middleware->api(append: [NoStoreGiving::class]);
        // L335.4: a draft save (PUT /submissions/{id}, the offline queue's replays too) keeps text
        // as typed; the send, its preview and an edit trim it (SubmissionService::trimText). Global
        // middleware runs before routing, so the request is matched by method and path. Every other
        // request is trimmed as before; empty strings still become null.
        $middleware->trimStrings(except: [
            fn (Request $request) => $request->isMethod('PUT') && preg_match('#^api/v1/submissions/\d+$#', $request->path()) === 1,
        ]);

        // ---- Phase 10.
        // L268.1, L269.3: every request's id and the API's request line, first of all.
        $middleware->prepend(RequestLog::class);
        // L266, L267: the owner host's session cookie, IP allow-list and headers.
        $middleware->append(OwnerPortalGate::class);
        // L274.3, L274.4: maintenance mode and the forced update.
        $middleware->api(append: [MaintenanceAndUpdate::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($error): void {
        // Phase 10 (L266.2): the owner portal's pages answer an error with a page, never JSON.
        $exceptions->render(fn (Throwable $e, Request $request) => OwnerHost::matches($request) ? OwnerErrors::render($e, $request) : null);
        // L283.2: an expected refusal is not an error. An AppException below 500, and the 503
        // maintenance answer, are never reported (not to the log, not to Sentry); any other 5xx is.
        $exceptions->dontReportWhen(fn (Throwable $e) => $e instanceof AppException
            && ($e->status < 500 || $e->errorCode === 'maintenance'));
        // L270.2: Sentry, when SENTRY_LARAVEL_DSN is set (the event is scrubbed in config/sentry.php).
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ValidationException $e, Request $request) {
            $details = collect($e->errors())->map(fn ($messages, $field) => ['field' => $field, 'message' => $messages[0]])->values();

            return response()->json(['error' => [
                'code' => 'validation_failed',
                'message' => $details[0]['message'] ?? __('cuc.errors.validation_failed'),
                'details' => $details,
            ]], 422);
        });
        // L207.1: a token deleted with its account (deactivated or rejected) says so, so the app wipes
        // that person's data; read only here, when authentication has already failed.
        // L262.3: an ended session says why (`idle` or `absolute`), so the app words its notice.
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($error) {
            $expired = $request->attributes->get(IdleTokens::EXPIRED_FLAG);
            if (in_array($expired, [IdleTokens::IDLE, IdleTokens::ABSOLUTE], true)) {
                return $error('session_expired', 401, ['reason' => $expired]);
            }

            return $error(RevokedTokens::codeFor($request) ?? 'unauthenticated', 401);
        });
        $exceptions->render(fn (AuthorizationException|UnauthorizedException|AccessDeniedHttpException $e) => $error('forbidden', 403));
        // L193: every other 403 (`abort(403, …)`) under the API uses the same envelope, with its own
        // message when it has one (L196: only under api/*, like the 404 one). A more specific code
        // (an AppException) renders itself before this.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($error) {
            if ($e->getStatusCode() !== 403 || ! $request->is('api/*')) {
                return null;
            }
            $response = $error('forbidden', 403);
            if ($e->getMessage() !== '') {
                $response->setData(['error' => ['code' => 'forbidden', 'message' => $e->getMessage(), 'details' => null]]);
            }

            return $response;
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($error) {
            return $request->is('api/*') ? $error('not_found', 404) : null;
        });
        $exceptions->render(fn (ModelNotFoundException $e) => $error('not_found', 404));
        $exceptions->render(fn (ThrottleRequestsException $e) => $error('too_many_requests', 429)
            ->withHeaders($e->getHeaders()));
    })->create();
