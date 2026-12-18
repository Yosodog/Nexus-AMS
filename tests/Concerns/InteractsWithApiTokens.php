<?php

namespace Tests\Concerns;

use App\Models\User;

/**
 * Helpers for calling the public API with a real personal access token, so the
 * token guard, scopes and account checks all run exactly as they do in production.
 */
trait InteractsWithApiTokens
{
    /**
     * @param  list<string>  $scopes
     */
    protected function createApiToken(User $user, array $scopes = []): string
    {
        return $user->createToken('test-token', $scopes)->plainTextToken;
    }

    /**
     * Authenticate the next requests with a token carrying the given scopes.
     *
     * @param  list<string>  $scopes
     */
    protected function withApiToken(User $user, array $scopes = []): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->createApiToken($user, $scopes));
    }

    protected function withPlainApiToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
