<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base class for public API controllers. Keeps every endpoint on one response shape:
 * `{"data": ..., "meta": {...}}` on success and `{"message": ..., "code": ...}` on failure.
 */
abstract class ApiController extends Controller
{
    /**
     * @param  array<string, mixed>  $meta
     */
    protected function ok(mixed $data = null, array $meta = [], int $status = Response::HTTP_OK): JsonResponse
    {
        $body = ['data' => $data];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function created(mixed $data = null, array $meta = []): JsonResponse
    {
        return $this->ok($data, $meta, Response::HTTP_CREATED);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function fail(
        string $message,
        string $code = 'request_rejected',
        int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        array $extra = [],
    ): JsonResponse {
        return ApiError::response($message, $code, $status, $extra);
    }

    /**
     * Page size from `?per_page=`, clamped to the documented maximum.
     */
    protected function perPage(Request $request): int
    {
        $default = (int) config('api.pagination.default_per_page', 25);
        $max = (int) config('api.pagination.max_per_page', 100);
        $requested = $request->integer('per_page', $default);

        return max(1, min($max, $requested));
    }

    protected function apiUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /**
     * The caller's nation ID. Members without a linked nation cannot use nation-scoped endpoints.
     */
    protected function nationId(Request $request): int
    {
        $nationId = $this->apiUser($request)->nation_id;

        abort_if($nationId === null, Response::HTTP_FORBIDDEN, 'Your account is not linked to a nation.');

        return (int) $nationId;
    }
}
