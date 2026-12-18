<?php

namespace App\Support\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;

/**
 * Registry of personal access token scopes and the checks that enforce them.
 */
class ApiScopes
{
    /**
     * An ability no scope ever uses. Only a legacy "*" token can do it.
     */
    private const WILDCARD_PROBE = 'nexus:legacy-wildcard-probe';

    /**
     * @return array<string, array{audience: string, label: string, description: string, dangerous?: bool}>
     */
    public static function all(): array
    {
        return (array) config('api.scopes', []);
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $scope): bool
    {
        return array_key_exists($scope, self::all());
    }

    public static function isStaff(string $scope): bool
    {
        return (self::all()[$scope]['audience'] ?? null) === 'staff';
    }

    public static function isDangerous(string $scope): bool
    {
        return (bool) (self::all()[$scope]['dangerous'] ?? false);
    }

    public static function dangerousScope(): string
    {
        return (string) config('api.dangerous_scope');
    }

    /**
     * Scopes the user may put on a new token. Staff scopes need an administrator.
     *
     * @return array<string, array{audience: string, label: string, description: string, dangerous?: bool}>
     */
    public static function grantableTo(User $user): array
    {
        return array_filter(
            self::all(),
            static fn (array $scope): bool => $scope['audience'] !== 'staff' || (bool) $user->is_admin,
        );
    }

    /**
     * True when the request is authenticated with a personal access token
     * instead of a first-party browser session.
     */
    public static function usesPersonalAccessToken(?User $user): bool
    {
        $token = $user?->currentAccessToken();

        return $token !== null && ! $token instanceof TransientToken;
    }

    public static function isLegacyWildcard(?HasAbilities $token): bool
    {
        return $token !== null
            && ! $token instanceof TransientToken
            && $token->can(self::WILDCARD_PROBE);
    }

    /**
     * Decide whether the authenticated request may use an endpoint that needs the scope.
     *
     * Browser sessions are not limited by scopes: they already act as the signed-in user.
     * The Sanctum guard always attaches a token object: a TransientToken for a session and a
     * PersonalAccessToken for a bearer token. No token at all only happens when a test sets
     * the user on the guard directly, which is treated like a session.
     * Legacy "*" tokens only reach the endpoints that existed before scopes were added.
     */
    public static function allows(Request $request, string $scope): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        $token = $user->currentAccessToken();

        if ($token === null || $token instanceof TransientToken) {
            return true;
        }

        if (self::isLegacyWildcard($token)) {
            return ! self::isDangerous($scope)
                && Str::is((array) config('api.legacy_wildcard_routes', []), (string) $request->route()?->getName());
        }

        return $token->can($scope);
    }

    /**
     * The scopes a token effectively carries, for display and introspection.
     *
     * @return list<string>
     */
    public static function describeToken(?HasAbilities $token): array
    {
        if ($token === null || $token instanceof TransientToken) {
            return [];
        }

        $abilities = (array) ($token->abilities ?? []);

        if (in_array('*', $abilities, true)) {
            return ['legacy'];
        }

        return array_values(array_filter($abilities, static fn (mixed $ability): bool => is_string($ability) && self::exists($ability)));
    }
}
