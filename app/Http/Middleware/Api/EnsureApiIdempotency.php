<?php

namespace App\Http\Middleware\Api;

use App\Support\Api\ApiError;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a write safe to retry. A repeated request with the same Idempotency-Key
 * returns the first successful response instead of running twice. Refusals are not
 * remembered, so a caller can fix the problem and retry with the same key.
 *
 * Usage: `api.idempotent` (key optional) or `api.idempotent:required`.
 */
class EnsureApiIdempotency
{
    public const HEADER = 'Idempotency-Key';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $key = trim((string) $request->header(self::HEADER, ''));

        if ($key === '') {
            if ($mode === 'required') {
                return ApiError::response(
                    'Send an Idempotency-Key header with this request so it is safe to retry.',
                    'idempotency_key_required',
                    Response::HTTP_BAD_REQUEST,
                );
            }

            return $next($request);
        }

        if (strlen($key) > 255 || preg_match('/\A[\x21-\x7E]+\z/', $key) !== 1) {
            return ApiError::response(
                'The Idempotency-Key header must be 1 to 255 printable characters without spaces.',
                'idempotency_key_invalid',
                Response::HTTP_BAD_REQUEST,
            );
        }

        $cacheKey = 'api:idempotency:'.hash('sha256', implode('|', [
            (string) $request->user()?->getAuthIdentifier(),
            $request->method(),
            $request->path(),
            $key,
        ]));
        $fingerprint = hash('sha256', (string) $request->getContent().'|'.http_build_query($request->query()));

        try {
            return Cache::lock($cacheKey.':lock', 30)->block(5, function () use ($request, $next, $cacheKey, $fingerprint): Response {
                $stored = Cache::get($cacheKey);

                if (is_array($stored)) {
                    if (($stored['fingerprint'] ?? null) !== $fingerprint) {
                        return ApiError::response(
                            'This Idempotency-Key was already used with a different request.',
                            'idempotency_key_reused',
                            Response::HTTP_UNPROCESSABLE_ENTITY,
                        );
                    }

                    return (new JsonResponse($stored['body'], (int) $stored['status']))
                        ->header('Idempotent-Replayed', 'true');
                }

                $response = $next($request);

                if ($response instanceof JsonResponse && $response->isSuccessful()) {
                    Cache::put($cacheKey, [
                        'fingerprint' => $fingerprint,
                        'status' => $response->getStatusCode(),
                        'body' => $response->getData(true),
                    ], now()->addHours((int) config('api.idempotency.ttl_hours', 24)));
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            return ApiError::response(
                'A request with this Idempotency-Key is still being processed.',
                'idempotency_in_progress',
                Response::HTTP_CONFLICT,
            );
        }
    }
}
