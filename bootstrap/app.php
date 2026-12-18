<?php

use App\Exceptions\UserErrorException;
use App\Http\Middleware\Api\EnsureAnyPermission;
use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\Api\EnsureApiScope;
use App\Http\Middleware\Api\EnsureDangerousApiEnabled;
use App\Http\Middleware\Api\EnsureFirstPartySession;
use App\Http\Middleware\ApplySeoRobotsHeaders;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceTrustedHost;
use App\Http\Middleware\PreventDisabledUsers;
use App\Http\Middleware\RejectLegacyMilcomMutations;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UpdateLastActive;
use App\Support\Api\ApiError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withEvents(discover: false)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustHosts(
            at: static function (): array {
                $host = parse_url((string) config('app.url'), PHP_URL_HOST);

                return is_string($host) && $host !== ''
                    ? ['^'.preg_quote($host).'$']
                    : ['(?!)'];
            },
            subdomains: false,
        );
        $middleware->append(EnforceTrustedHost::class);
        $middleware->append(ApplySeoRobotsHeaders::class);
        $middleware->preventRequestsDuringMaintenance(except: [
            'api/internal/v1/build',
            'api/internal/v1/readiness',
            'api/internal/v1/health',
        ]);
        $middleware->statefulApi();
        $middleware->alias([
            'api.scope' => EnsureApiScope::class,
            'api.permission' => EnsureAnyPermission::class,
            'api.dangerous' => EnsureDangerousApiEnabled::class,
            'api.idempotent' => EnsureApiIdempotency::class,
            'api.session-only' => EnsureFirstPartySession::class,
        ]);
        $middleware->prependToGroup('web', [
            AssignRequestId::class,
        ]);
        $middleware->prependToGroup('api', [
            AssignRequestId::class,
        ]);
        $middleware->appendToGroup('web', [
            RejectLegacyMilcomMutations::class,
            UpdateLastActive::class,
            PreventDisabledUsers::class,
            SecurityHeaders::class,
        ]);
        $middleware->appendToGroup('api', [
            RejectLegacyMilcomMutations::class,
            PreventDisabledUsers::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash([
            'configuration',
            's3_access_key_id',
            's3_secret_access_key',
            'archive_password',
            'archive_password_confirmation',
        ]);

        $exceptions->render(function (QueryException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'The request could not be completed. Please try again.',
                    'state' => 'temporary_failure',
                ], 500);
            }

            return response()->view('errors.500', [], 500);
        });

        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (UserErrorException $exception, Request $request) {
            if (! $request->is('api/v1/*') || $request->is('api/v1/discord/*')) {
                return null;
            }

            return ApiError::response($exception->getMessage(), 'request_rejected', 422);
        });

        $isDiscordActorApi = static fn (Request $request): bool => $request->is('api/v1/discord/me/*')
            || $request->is('api/v1/discord/staff/*')
            || $request->is('api/v1/discord/applications/preview')
            || $request->is('api/v1/discord/applications/confirm')
            || $request->is('api/v1/discord/link/preview')
            || $request->is('api/v1/discord/link/confirm')
            || $request->is('api/v1/discord/war-counters/*')
            || $request->is('api/v1/discord/milcom/*')
            || $request->is('api/v1/discord/offshores/sweep-primary');
        $appName = trim((string) config('app.name', 'Laravel')) ?: 'Laravel';

        $exceptions->render(function (ValidationException $exception, Request $request) use ($isDiscordActorApi) {
            if (! $isDiscordActorApi($request)) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'validation_error',
                    'message' => 'The request failed validation.',
                    'details' => $exception->errors(),
                ],
                'meta' => ['contract_version' => 1],
            ], 422);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) use ($isDiscordActorApi) {
            if (! $isDiscordActorApi($request)) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'forbidden', 'message' => 'You do not have permission to perform this action.'],
                'meta' => ['contract_version' => 1],
            ], 403);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) use ($isDiscordActorApi) {
            if (! $isDiscordActorApi($request)) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'forbidden', 'message' => 'You do not have permission to perform this action.'],
                'meta' => ['contract_version' => 1],
            ], 403);
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) use ($isDiscordActorApi) {
            if (! $isDiscordActorApi($request)) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'not_found', 'message' => "The requested {$appName} record was not found."],
                'meta' => ['contract_version' => 1],
            ], 404);
        });

    })->create();
