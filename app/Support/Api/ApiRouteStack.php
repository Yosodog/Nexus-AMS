<?php

namespace App\Support\Api;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\Api\EnsureApiTokenAccessAllowed;
use App\Http\Middleware\Api\ForceJsonResponse;
use App\Http\Middleware\DiscordVerifiedMiddleware;
use App\Http\Middleware\EnsureMfaConfigured;
use App\Http\Middleware\EnsureUserIsVerified;

/**
 * The middleware every public API endpoint shares, so member and staff route
 * files cannot drift apart.
 */
class ApiRouteStack
{
    /**
     * Endpoints any verified member can call.
     *
     * @return list<string>
     */
    public static function member(): array
    {
        return [
            ForceJsonResponse::class,
            'auth:sanctum',
            EnsureUserIsVerified::class,
            DiscordVerifiedMiddleware::class,
            EnsureMfaConfigured::class,
            EnsureApiTokenAccessAllowed::class,
            'throttle:api',
        ];
    }

    /**
     * Endpoints for administrators. Each route also names the permission it needs with `can:`.
     *
     * @return list<string>
     */
    public static function staff(): array
    {
        return [
            ...self::member(),
            AdminMiddleware::class,
        ];
    }
}
