<?php

namespace App\Http\Controllers\API\V1;

use App\Services\Settings\ApiAccessSettings;
use App\Support\Api\ApiScopes;
use App\Support\Api\Docs\OpenApiGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Endpoints that describe the API itself. They need a valid token but no scope.
 */
class MetaController extends ApiController
{
    /**
     * What the current token is and what it may do.
     */
    public function token(Request $request, ApiAccessSettings $settings): JsonResponse
    {
        $user = $this->apiUser($request);
        $token = $user->currentAccessToken();
        $isPersonalToken = $token instanceof PersonalAccessToken;

        return $this->ok([
            'type' => $isPersonalToken ? 'personal_access_token' : 'session',
            'name' => $isPersonalToken ? $token->name : null,
            'scopes' => ApiScopes::describeToken($token),
            'legacy' => ApiScopes::isLegacyWildcard($token),
            'created_at' => $isPersonalToken ? $token->created_at?->toIso8601String() : null,
            'expires_at' => $isPersonalToken ? $token->expires_at?->toIso8601String() : null,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'nation_id' => $user->nation_id,
                'is_admin' => (bool) $user->is_admin,
            ],
            'site' => [
                'token_access' => $settings->tokenAccessMode(),
                'dangerous_endpoints_enabled' => $settings->dangerousEndpointsEnabled(),
            ],
        ]);
    }

    /**
     * The whole API as an OpenAPI 3.1 document.
     */
    public function openApi(OpenApiGenerator $generator): JsonResponse
    {
        return response()->json($generator->generate());
    }
}
