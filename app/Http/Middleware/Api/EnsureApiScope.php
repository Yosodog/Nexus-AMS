<?php

namespace App\Http\Middleware\Api;

use App\Support\Api\ApiError;
use App\Support\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the personal access token to carry a scope. Usage: `api.scope:accounts:read`,
 * or `api.scope:accounts:rw` to pick the read or write scope from the HTTP method.
 */
class EnsureApiScope
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $scope = self::resolve($scope, $request->method());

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

    /**
     * `staff-military:rw` means the read scope for GET and HEAD requests and the write scope otherwise.
     */
    public static function resolve(string $scope, string $method): string
    {
        if (! str_ends_with($scope, ':rw')) {
            return $scope;
        }

        $base = substr($scope, 0, -3);

        return in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true) ? $base.':read' : $base.':write';
    }
}
