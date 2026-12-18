<?php

namespace App\Http\Middleware\Api;

use App\Support\Api\ApiError;
use App\Support\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an endpoint for the website's own pages only: a personal access token is refused.
 * Used for settings that must never be changed through the API.
 */
class EnsureFirstPartySession
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (ApiScopes::usesPersonalAccessToken($request->user())) {
            return ApiError::response(
                'This action is only available on the website.',
                'website_only',
                Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
