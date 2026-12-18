<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;

/**
 * Builds the error body every public API endpoint uses.
 */
class ApiError
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public static function response(string $message, string $code, int $status, array $extra = []): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => $code,
            ...$extra,
        ], $status);
    }
}
