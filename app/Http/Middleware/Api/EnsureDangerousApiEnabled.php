<?php

namespace App\Http\Middleware\Api;

use App\Services\Settings\ApiAccessSettings;
use App\Support\Api\ApiError;
use App\Support\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks token access to dangerous endpoints (bank payouts, balance changes)
 * unless an administrator has enabled them and the token carries the dangerous scope.
 */
class EnsureDangerousApiEnabled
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

        if (! $this->settings->dangerousEndpointsEnabled()) {
            return ApiError::response(
                'Dangerous API endpoints are turned off for this site. An administrator can enable them in admin settings.',
                'dangerous_endpoints_disabled',
                Response::HTTP_FORBIDDEN,
            );
        }

        $scope = ApiScopes::dangerousScope();

        if (! ApiScopes::allows($request, $scope)) {
            return ApiError::response(
                "This token is missing the {$scope} scope.",
                'scope_missing',
                Response::HTTP_FORBIDDEN,
                ['required_scope' => $scope],
            );
        }

        return $next($request);
    }
}
