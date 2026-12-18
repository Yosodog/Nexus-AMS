<?php

namespace App\Support\Api\Docs;

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\Api\EnsureAnyPermission;
use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\Api\EnsureApiScope;
use App\Http\Middleware\Api\EnsureDangerousApiEnabled;
use App\Http\Middleware\Api\EnsureFirstPartySession;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Builds the API reference from two sources:
 *
 *  - the route itself, for everything that is enforced (method, path, scope,
 *    permission, rate limit, dangerous flag), so the docs cannot disagree with the code;
 *  - the files in resources/api-docs, for the human explanation and examples.
 *
 * Each file in resources/api-docs returns one section:
 *
 *   return [
 *       'key' => 'accounts',              // unique slug
 *       'title' => 'Accounts',
 *       'audience' => 'member',           // member | staff
 *       'order' => 20,
 *       'summary' => 'One or two sentences.',
 *       'endpoints' => [
 *           'api.v1.accounts.show' => [   // the route name
 *               'summary' => 'Get one account',
 *               'description' => 'Optional longer text.',
 *               'path' => ['account' => ['type' => 'integer', 'description' => 'Account ID.', 'example' => 12]],
 *               'query' => ['per_page' => ['type' => 'integer', 'description' => 'Rows per page.', 'default' => 25]],
 *               'body' => ['amount' => ['type' => 'number', 'required' => true, 'description' => '...', 'example' => 5000]],
 *               'response' => ['data' => ['id' => 12]],
 *               'response_status' => 200,
 *               'errors' => ['422' => 'Why this can be refused.'],
 *               'notes' => ['Anything a tool author must know.'],
 *           ],
 *       ],
 *   ];
 *
 * A parameter may also be written as a plain string, which becomes its description.
 */
class ApiDocRegistry
{
    private const PREFIX = 'api/v1';

    /** @var list<array<string, mixed>>|null */
    private ?array $sections = null;

    public function __construct(private readonly Router $router) {}

    /**
     * Routes that are part of the public, token-accessible API.
     *
     * @return array<string, Route> keyed by route name
     */
    public function publicRoutes(): array
    {
        $routes = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), self::PREFIX.'/')) {
                continue;
            }

            $name = (string) $route->getName();
            $isPublic = ($this->scopeFor($route) !== null || str_starts_with($name, 'api.v1.meta.'))
                && ! $this->isSessionOnly($route);

            if (! $isPublic) {
                continue;
            }

            if ($name === '' || str_starts_with($name, 'generated::')) {
                continue;
            }

            $routes[$name] = $route;
        }

        return $routes;
    }

    /**
     * Token-accessible routes that were left without a name, so they cannot be documented.
     * This must stay empty; a contract test enforces it.
     *
     * @return list<string>
     */
    public function unnamedPublicRouteUris(): array
    {
        $uris = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (
                str_starts_with($route->uri(), self::PREFIX.'/')
                && $this->scopeFor($route) !== null
                && ! $this->isSessionOnly($route)
                && ($name === '' || str_starts_with($name, 'generated::'))
            ) {
                $uris[] = $this->method($route).' '.$route->uri();
            }
        }

        return $uris;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }

        $routes = $this->publicRoutes();
        $sections = [];

        foreach (glob(resource_path('api-docs/*.php')) ?: [] as $file) {
            /** @var array<string, mixed> $definition */
            $definition = require $file;
            $endpoints = [];

            foreach ((array) ($definition['endpoints'] ?? []) as $routeName => $doc) {
                if (! isset($routes[$routeName])) {
                    throw new RuntimeException("API docs entry [{$routeName}] in [".basename($file).'] does not match a public API route.');
                }

                $endpoints[] = $this->describe((string) $routeName, $routes[$routeName], (array) $doc);
            }

            $sections[] = [
                'key' => (string) $definition['key'],
                'title' => (string) $definition['title'],
                'audience' => (string) ($definition['audience'] ?? 'member'),
                'order' => (int) ($definition['order'] ?? 100),
                'summary' => (string) ($definition['summary'] ?? ''),
                'endpoints' => $endpoints,
            ];
        }

        usort($sections, static fn (array $a, array $b): int => [$a['audience'] === 'staff', $a['order'], $a['title']]
            <=> [$b['audience'] === 'staff', $b['order'], $b['title']]);

        return $this->sections = $sections;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function endpoints(): array
    {
        return array_merge(...array_map(static fn (array $section): array => $section['endpoints'], $this->sections()), ...[[]]);
    }

    /**
     * @return list<string>
     */
    public function documentedRouteNames(): array
    {
        return array_map(static fn (array $endpoint): string => $endpoint['name'], $this->endpoints());
    }

    public function scopeFor(Route $route): ?string
    {
        $scope = $this->middlewareParameter($route, EnsureApiScope::class);

        return $scope === null ? null : EnsureApiScope::resolve($scope, $this->method($route));
    }

    /**
     * Every role permission the route names, as a flat list. Use permissionRequirementsFor()
     * to know which of them are required together.
     *
     * @return list<string>
     */
    public function permissionsFor(Route $route): array
    {
        $permissions = [];

        foreach ($this->middleware($route) as $middleware) {
            [$class, $parameters] = array_pad(explode(':', $middleware, 2), 2, null);

            if ($class === Authorize::class && $parameters !== null) {
                $permissions[] = explode(',', $parameters)[0];
            }

            if ($class === EnsureAnyPermission::class && $parameters !== null) {
                array_push($permissions, ...explode(',', $parameters));
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * The same permissions as requirements: every group must be satisfied, and a group is
     * satisfied by any one of its permissions. Each `can:` is its own group; an
     * `api.permission:a,b` is one group of alternatives.
     *
     * @return list<list<string>>
     */
    public function permissionRequirementsFor(Route $route): array
    {
        $groups = [];

        foreach ($this->middleware($route) as $middleware) {
            [$class, $parameters] = array_pad(explode(':', $middleware, 2), 2, null);

            if ($class === Authorize::class && $parameters !== null) {
                $groups[] = [explode(',', $parameters)[0]];
            }

            if ($class === EnsureAnyPermission::class && $parameters !== null) {
                $groups[] = explode(',', $parameters);
            }
        }

        return $groups;
    }

    /**
     * True for endpoints kept for the website's own pages; tokens are refused, so they are not documented.
     */
    public function isSessionOnly(Route $route): bool
    {
        return in_array(EnsureFirstPartySession::class, $this->middleware($route), true);
    }

    public function isStaff(Route $route): bool
    {
        return in_array(AdminMiddleware::class, $this->middleware($route), true);
    }

    public function isDangerous(Route $route): bool
    {
        return in_array(EnsureDangerousApiEnabled::class, $this->middleware($route), true);
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function describe(string $name, Route $route, array $doc): array
    {
        $method = $this->method($route);
        $path = '/'.ltrim(Str::after($route->uri(), self::PREFIX), '/');
        $pathParameters = $this->parameters((array) ($doc['path'] ?? []));

        foreach ($route->parameterNames() as $parameter) {
            $pathParameters[$parameter] ??= ['type' => 'string', 'description' => '', 'required' => true];
            $pathParameters[$parameter]['required'] = ! str_contains($route->uri(), '{'.$parameter.'?}');
        }

        $idempotency = $this->middlewareParameter($route, EnsureApiIdempotency::class, 'optional');

        return [
            'id' => Str::slug(str_replace('.', '-', $name)),
            'name' => $name,
            'method' => $method,
            'path' => $path,
            'summary' => (string) ($doc['summary'] ?? $name),
            'description' => (string) ($doc['description'] ?? ''),
            'scope' => $this->scopeFor($route),
            'permissions' => $this->permissionsFor($route),
            'permission_requirements' => $this->permissionRequirementsFor($route),
            'staff' => $this->isStaff($route),
            'dangerous' => $this->isDangerous($route),
            'idempotency' => $method === 'GET' ? null : $idempotency,
            'requires_game_api' => in_array(BlockWhenPWDown::class, $this->middleware($route), true),
            'rate_limits' => $this->rateLimits($route),
            'path_params' => $pathParameters,
            'query' => $this->parameters((array) ($doc['query'] ?? [])),
            'body' => $this->parameters((array) ($doc['body'] ?? [])),
            'response' => $doc['response'] ?? null,
            'response_status' => (int) ($doc['response_status'] ?? ($method === 'POST' ? 201 : 200)),
            'errors' => array_map(strval(...), (array) ($doc['errors'] ?? [])),
            'notes' => array_values(array_map(strval(...), (array) ($doc['notes'] ?? []))),
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, array<string, mixed>>
     */
    private function parameters(array $parameters): array
    {
        $normalized = [];

        foreach ($parameters as $name => $parameter) {
            $parameter = is_array($parameter) ? $parameter : ['description' => (string) $parameter];

            $normalized[(string) $name] = [
                'type' => (string) ($parameter['type'] ?? 'string'),
                'description' => (string) ($parameter['description'] ?? ''),
                'required' => (bool) ($parameter['required'] ?? false),
                ...array_intersect_key($parameter, array_flip(['example', 'default', 'enum'])),
            ];
        }

        return $normalized;
    }

    /**
     * Extra limits on top of the API-wide limit, in plain words.
     *
     * @return list<string>
     */
    private function rateLimits(Route $route): array
    {
        $limits = [];

        foreach ($this->middleware($route) as $middleware) {
            [$class, $parameters] = array_pad(explode(':', $middleware, 2), 2, null);

            if ($class !== ThrottleRequests::class || $parameters === null || $parameters === 'api') {
                continue;
            }

            $parts = explode(',', $parameters);

            $limits[] = is_numeric($parts[0])
                ? $parts[0].' requests per '.(($parts[1] ?? '1') === '1' ? 'minute' : ($parts[1].' minutes'))
                : 'Extra limit: '.str_replace('-', ' ', $parts[0]);
        }

        return $limits;
    }

    private function method(Route $route): string
    {
        return (string) collect($route->methods())->first(static fn (string $method): bool => $method !== 'HEAD');
    }

    /**
     * @return list<string>
     */
    private function middleware(Route $route): array
    {
        return array_values(array_filter($this->router->gatherRouteMiddleware($route), is_string(...)));
    }

    private function middlewareParameter(Route $route, string $class, ?string $default = null): ?string
    {
        foreach ($this->middleware($route) as $middleware) {
            if ($middleware === $class) {
                return $default;
            }

            if (str_starts_with($middleware, $class.':')) {
                return substr($middleware, strlen($class) + 1);
            }
        }

        return null;
    }
}
