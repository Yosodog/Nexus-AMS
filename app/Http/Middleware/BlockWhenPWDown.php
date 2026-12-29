<?php

namespace App\Http\Middleware;

use App\Services\PWHealthService;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

readonly class BlockWhenPWDown
{
    public function __construct(private PWHealthService $status) {}

    /**
     * @return RedirectResponse|mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if ($this->status->isDown()) {
            if ($request->is('api/*')) {
                return ApiError::response(
                    'This action is unavailable while the Politics & War API is having issues. Please try again soon.',
                    'game_api_unavailable',
                    503,
                );
            }

            return redirect()
                ->back()
                ->with([
                    'alert-message' => 'This action is currently restricted due to PW API issues. Please try again soon.',
                    'alert-type' => 'error',
                ]);
        }

        return $next($request);
    }
}
