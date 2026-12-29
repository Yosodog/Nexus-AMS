<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class PreventDisabledUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && Auth::user()->disabled) {
            if ($request->is('api/*')) {
                return ApiError::response('This account has been disabled.', 'account_disabled', Response::HTTP_FORBIDDEN);
            }

            Auth::logout();

            return redirect()->route('login')->withErrors([
                Fortify::username() => 'Your account has been disabled.',
            ]);
        }

        return $next($request);
    }
}
