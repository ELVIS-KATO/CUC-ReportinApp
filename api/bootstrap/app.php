<?php

use App\Http\Middleware\ConferenceContext;
use App\Http\Middleware\EnsureApproved;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Support\IdleTokens;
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
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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
            'permission' => PermissionMiddleware::class,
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
    })
    ->withExceptions(function (Exceptions $exceptions) use ($error): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ValidationException $e, Request $request) {
            $details = collect($e->errors())->map(fn ($messages, $field) => ['field' => $field, 'message' => $messages[0]])->values();

            return response()->json(['error' => [
                'code' => 'validation_failed',
                'message' => $details[0]['message'] ?? __('cuc.errors.validation_failed'),
                'details' => $details,
            ]], 422);
        });
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $error(
            $request->attributes->get(IdleTokens::EXPIRED_FLAG) ? 'session_expired' : 'unauthenticated',
            401,
        ));
        $exceptions->render(fn (AuthorizationException|UnauthorizedException|AccessDeniedHttpException $e) => $error('forbidden', 403));
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($error) {
            return $request->is('api/*') ? $error('not_found', 404) : null;
        });
        $exceptions->render(fn (ModelNotFoundException $e) => $error('not_found', 404));
        $exceptions->render(fn (ThrottleRequestsException $e) => $error('too_many_requests', 429)
            ->withHeaders($e->getHeaders()));
    })->create();
