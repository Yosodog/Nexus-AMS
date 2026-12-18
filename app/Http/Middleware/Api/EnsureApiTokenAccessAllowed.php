<?php

namespace App\Http\Middleware\Api;

use App\Services\Settings\ApiAccessSettings;
use App\Support\Api\ApiError;
use App\Support\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets administrators switch personal access tokens off or to read-only for the whole site.
 */
class EnsureApiTokenAccessAllowed
{
    public function __construct(private readonly ApiAccessSettings $settings) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! ApiScopes::usesPersonalAccessToken($request->user())) {
            return $next($request);
        }

        $mode = $this->settings->tokenAccessMode();

        if ($mode === ApiAccessSettings::MODE_DISABLED) {
            return ApiError::response(
                'API tokens are turned off for this site.',
                'api_disabled',
                Response::HTTP_FORBIDDEN,
            );
        }

        if ($mode === ApiAccessSettings::MODE_READ_ONLY && ! $request->isMethodSafe()) {
            return ApiError::response(
                'API tokens are read-only for this site right now.',
                'api_read_only',
                Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
