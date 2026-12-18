<?php

namespace Tests\Feature\API\V1\Foundation;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\Api\EnsureApiTokenAccessAllowed;
use App\Support\Api\ApiScopes;
use App\Support\Api\Docs\ApiDocRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

/**
 * Guards the rules every token-accessible endpoint must follow, so a new route
 * cannot ship without a scope, a permission, a rate limit or documentation.
 */
class ApiContractTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    public function test_every_token_accessible_route_is_named_and_documented(): void
    {
        $registry = app(ApiDocRegistry::class);
        $routes = array_keys($registry->publicRoutes());
        $documented = $registry->documentedRouteNames();

        $this->assertSame([], $registry->unnamedPublicRouteUris(), 'These API routes need a name.');
        $this->assertSame([], array_values(array_diff($routes, $documented)), 'These API routes have no entry in resources/api-docs.');
        $this->assertSame($documented, array_values(array_unique($documented)), 'An API route is documented twice.');
    }

    public function test_every_route_uses_a_scope_that_exists(): void
    {
        $registry = app(ApiDocRegistry::class);

        foreach ($registry->publicRoutes() as $name => $route) {
            if (str_starts_with($name, 'api.v1.meta.')) {
                continue;
            }

            $scope = $registry->scopeFor($route);

            $this->assertTrue(ApiScopes::exists((string) $scope), "Route [{$name}] uses unknown scope [{$scope}].");
            $this->assertFalse(ApiScopes::isDangerous((string) $scope), "Route [{$name}] must use api.dangerous instead of the dangerous scope.");
        }
    }

    public function test_every_route_shares_the_token_access_switch_and_the_api_rate_limit(): void
    {
        $registry = app(ApiDocRegistry::class);
        $router = app(Router::class);

        foreach ($registry->publicRoutes() as $name => $route) {
            $middleware = $router->gatherRouteMiddleware($route);

            $this->assertContains(EnsureApiTokenAccessAllowed::class, $middleware, "Route [{$name}] skips the token access switch.");
            $this->assertContains(ThrottleRequests::class.':api', $middleware, "Route [{$name}] skips the API rate limit.");
        }
    }

    public function test_every_staff_route_checks_a_role_permission_and_uses_a_staff_scope(): void
    {
        $registry = app(ApiDocRegistry::class);

        foreach ($registry->publicRoutes() as $name => $route) {
            $underStaffPrefix = str_starts_with($route->uri(), 'api/v1/admin/');

            if ($underStaffPrefix) {
                $this->assertTrue($registry->isStaff($route), "Route [{$name}] is under /admin without the staff stack.");
            }

            if (! $registry->isStaff($route) || str_starts_with($name, 'api.milcom.') || str_starts_with($name, 'api.admin.war-plans.')) {
                continue;
            }

            $this->assertNotSame([], $registry->permissionsFor($route), "Staff route [{$name}] has no can: or api.permission: middleware.");
            $this->assertTrue(ApiScopes::isStaff((string) $registry->scopeFor($route)), "Staff route [{$name}] uses a member scope.");
        }
    }

    public function test_member_routes_never_use_staff_scopes(): void
    {
        $registry = app(ApiDocRegistry::class);

        foreach ($registry->publicRoutes() as $name => $route) {
            if ($registry->isStaff($route) || str_starts_with($name, 'api.v1.meta.')) {
                continue;
            }

            $this->assertFalse(ApiScopes::isStaff((string) $registry->scopeFor($route)), "Member route [{$name}] uses a staff scope.");
        }
    }

    public function test_dangerous_routes_are_staff_only_and_require_an_idempotency_key(): void
    {
        $registry = app(ApiDocRegistry::class);
        $router = app(Router::class);

        foreach ($registry->publicRoutes() as $name => $route) {
            if (! $registry->isDangerous($route)) {
                continue;
            }

            $this->assertTrue($registry->isStaff($route), "Dangerous route [{$name}] is not staff-only.");
            $this->assertContains(
                EnsureApiIdempotency::class.':required',
                $router->gatherRouteMiddleware($route),
                "Dangerous route [{$name}] does not require an Idempotency-Key.",
            );
        }
    }

    public function test_no_token_route_reaches_areas_that_must_stay_on_the_website(): void
    {
        $neverOnTheApi = ['settings', 'api-tokens', 'mfa', 'two-factor', 'password', 'backups', 'software', 'federation'];
        $readOnlyOnTheApi = ['users', 'roles'];

        foreach (app(ApiDocRegistry::class)->publicRoutes() as $name => $route) {
            if (! str_starts_with($route->uri(), 'api/v1/admin/')) {
                continue;
            }

            $area = explode('/', $route->uri())[3] ?? '';
            $isWrite = array_diff($route->methods(), ['GET', 'HEAD']) !== [];

            $this->assertNotContains($area, $neverOnTheApi, "Route [{$name}] exposes [{$area}] to tokens.");
            $this->assertFalse(
                $isWrite && in_array($area, $readOnlyOnTheApi, true),
                "Route [{$name}] lets a token change [{$area}].",
            );
        }
    }

    public function test_the_docs_page_and_openapi_document_render(): void
    {
        $member = $this->createVerifiedUser();
        $admin = $this->createVerifiedAdmin();

        $this->actingAs($member, 'web')
            ->get(route('user.settings.api-docs'))
            ->assertOk()
            ->assertSee('Quick start')
            ->assertSee('/me')
            ->assertDontSee('Staff tools');

        $this->actingAs($admin, 'web')->get(route('user.settings.api-docs'))->assertOk();

        $this->actingAs($member, 'web')
            ->get(route('user.settings.api-docs.openapi'))
            ->assertOk()
            ->assertJsonPath('openapi', '3.1.0')
            ->assertJsonPath('paths./me.get.x-scope', 'profile:read');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withApiToken($member, [])
            ->getJson('/api/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('components.securitySchemes.bearerAuth.scheme', 'bearer');
    }
}
