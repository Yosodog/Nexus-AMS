<?php

namespace App\Http\Middleware\Api;

use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires at least one of the listed role permissions. Usage: `api.permission:view-loans,manage-loans`.
 * Use `can:` when a route needs exactly one permission.
 */
class EnsureAnyPermission
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if (! $request->user()?->canAny($permissions)) {
            return ApiError::response(
                'You do not have permission to perform this action.',
                'forbidden',
                Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
