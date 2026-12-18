<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\DiscordAccountService;
use App\Services\SettingService;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DiscordVerifiedMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! SettingService::isDiscordVerificationRequired()) {
            return $next($request);
        }

        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user || ! $user->isVerified()) {
            return $next($request);
        }

        $discordAccount = DiscordAccountService::getActiveAccount($user);

        if ($discordAccount) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return ApiError::response(
                'Link your Discord account before using the API.',
                'discord_unverified',
                Response::HTTP_FORBIDDEN,
            );
        }

        return redirect()->route('discord.verify.show');
    }

    /**
     * Determine if the request should skip Discord verification enforcement.
     */
    protected function shouldBypass(Request $request): bool
    {
        if (! Auth::check()) {
            return true;
        }

        return false;
    }
}
