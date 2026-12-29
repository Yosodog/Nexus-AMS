<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsVerified
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check() && ! Auth::user()->isVerified()) {
            if ($request->is('api/*')) {
                return ApiError::response(
                    'Verify your nation before using the API.',
                    'account_unverified',
                    Response::HTTP_FORBIDDEN,
                );
            }

            return redirect('/notverified');
        }

        return $next($request);
    }
}
