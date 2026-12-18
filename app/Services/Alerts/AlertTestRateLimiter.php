<?php

namespace App\Services\Alerts;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits how often one user may send themselves a test alert, across every surface
 * (web alert center, Discord bot, public API) because they all share one key.
 */
class AlertTestRateLimiter
{
    public const MAX_ATTEMPTS = 3;

    public const DECAY_SECONDS = 60;

    /**
     * Record a test attempt. Returns false when the user has used up their attempts.
     */
    public function attempt(User $user): bool
    {
        return RateLimiter::attempt(
            $this->key($user),
            self::MAX_ATTEMPTS,
            fn (): bool => true,
            self::DECAY_SECONDS,
        ) !== false;
    }

    public function retryAfterSeconds(User $user): int
    {
        return RateLimiter::availableIn($this->key($user));
    }

    private function key(User $user): string
    {
        return 'alert-test:user:'.$user->id;
    }
}
