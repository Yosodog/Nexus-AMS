<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\BlockWhenPWDown;
use App\Models\Account;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Loan;
use App\Models\MarketResource;
use App\Models\Nation;
use App\Support\Api\Docs\ApiDocRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

/**
 * Every staff aid-program endpoint must refuse members, administrators without the role
 * permission and tokens without the scope, and must carry the same guards as its admin page.
 */
class StaffProgramsAccessTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const NAME_PREFIXES = [
        'api.v1.staff.grants.',
        'api.v1.staff.grant-applications.',
        'api.v1.staff.city-grants.',
        'api.v1.staff.city-grant-requests.',
        'api.v1.staff.loans.',
        'api.v1.staff.direct-deposit.',
        'api.v1.staff.growth-circles.',
        'api.v1.staff.mmr.',
        'api.v1.staff.market.',
        'api.v1.staff.lottery.',
    ];

    /**
     * Route name => [method, path, scope, permissions every caller needs, permissions of which one is enough].
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: list<string>, 4?: list<string>}>
     */
    public static function endpoints(): array
    {
        $read = 'staff-programs:read';
        $write = 'staff-programs:write';

        return [
            'grants.index' => ['GET', '/grants', $read, ['view-grants']],
            'grants.show' => ['GET', '/grants/{grant}', $read, ['view-grants']],
            'grants.store' => ['POST', '/grants', $write, ['manage-grants']],
            'grants.update' => ['PUT', '/grants/{grant}', $write, ['manage-grants']],
            'grants.toggle' => ['POST', '/grants/{grant}/toggle', $write, ['manage-grants']],
            'grant-applications.index' => ['GET', '/grant-applications', $read, ['view-grants']],
            'grant-applications.approve' => ['POST', '/grant-applications/{application}/approve', $write, ['manage-grants']],
            'grant-applications.deny' => ['POST', '/grant-applications/{application}/deny', $write, ['manage-grants']],
            'city-grants.index' => ['GET', '/city-grants', $read, ['view-city-grants']],
            'city-grants.store' => ['POST', '/city-grants', $write, ['manage-city-grants']],
            'city-grants.update' => ['PUT', '/city-grants/{city_grant}', $write, ['manage-city-grants']],
            'city-grant-requests.index' => ['GET', '/city-grant-requests', $read, ['view-city-grants']],
            'city-grant-requests.approve' => ['POST', '/city-grant-requests/{CityGrantRequest}/approve', $write, ['manage-city-grants']],
            'city-grant-requests.deny' => ['POST', '/city-grant-requests/{CityGrantRequest}/deny', $write, ['manage-city-grants']],
            'loans.index' => ['GET', '/loans', $read, ['view-loans']],
            'loans.show' => ['GET', '/loans/{loan}', $read, ['view-loans']],
            'loans.approve' => ['POST', '/loans/{loan}/approve', $write, ['manage-loans']],
            'loans.deny' => ['POST', '/loans/{loan}/deny', $write, ['manage-loans']],
            'loans.update' => ['PUT', '/loans/{loan}', $write, ['manage-loans']],
            'loans.mark-paid' => ['POST', '/loans/{loan}/mark-paid', $write, ['manage-loans']],
            'direct-deposit.show' => ['GET', '/direct-deposit', $read, ['view-dd'], ['view-accounts', 'manage-accounts']],
            'direct-deposit.brackets.store' => ['POST', '/direct-deposit/brackets', $write, ['manage-dd']],
            'direct-deposit.brackets.update' => ['PUT', '/direct-deposit/brackets', $write, ['manage-dd']],
            'direct-deposit.brackets.destroy' => ['DELETE', '/direct-deposit/brackets', $write, ['manage-dd']],
            'growth-circles.index' => ['GET', '/growth-circles', $read, ['view-growth-circles']],
            'growth-circles.history' => ['GET', '/growth-circles/history', $read, ['view-growth-circles']],
            'growth-circles.enrollments.disenroll' => ['POST', '/growth-circles/enrollments/{nation}/disenroll', $write, ['manage-growth-circles']],
            'growth-circles.enrollments.reapply-bracket' => ['POST', '/growth-circles/enrollments/{nation}/reapply-bracket', $write, ['manage-growth-circles', 'view-diagnostic-info']],
            'mmr.show' => ['GET', '/mmr', $read, ['view-mmr']],
            'mmr.tiers.store' => ['POST', '/mmr/tiers', $write, ['manage-mmr']],
            'mmr.tiers.update' => ['PUT', '/mmr/tiers', $write, ['manage-mmr']],
            'mmr.tiers.destroy' => ['DELETE', '/mmr/tiers', $write, ['manage-mmr']],
            'mmr.weights.update' => ['PUT', '/mmr/weights', $write, ['manage-mmr']],
            'market.show' => ['GET', '/market', $read, ['view-market']],
            'market.resources.toggle' => ['POST', '/market/resources/{marketResource}/toggle', $write, ['manage-market']],
            'market.resources.update' => ['PUT', '/market/resources/{marketResource}', $write, ['manage-market']],
            'lottery.show' => ['GET', '/lottery', $read, [], ['view-lottery', 'manage-lottery']],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
    }

    public function test_every_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(...self::NAME_PREFIXES);
    }

    public function test_the_access_matrix_covers_every_route_with_the_scope_and_permissions_it_declares(): void
    {
        $registry = app(ApiDocRegistry::class);
        $routes = $this->programRoutes();
        $matrix = self::endpoints();

        $this->assertEqualsCanonicalizing(
            array_map(static fn (string $name): string => 'api.v1.staff.'.$name, array_keys($matrix)),
            array_keys($routes),
        );

        foreach ($matrix as $name => $endpoint) {
            $route = $routes['api.v1.staff.'.$name];

            $this->assertSame([$endpoint[0]], array_values(array_diff($route->methods(), ['HEAD'])), $name);
            $this->assertSame('api/v1/admin'.$endpoint[1], $route->uri(), $name);
            $this->assertSame($endpoint[2], $registry->scopeFor($route), $name);
            $this->assertEqualsCanonicalizing([...$endpoint[3], ...($endpoint[4] ?? [])], $registry->permissionsFor($route), $name);
        }
    }

    public function test_money_routes_are_dangerous_need_an_idempotency_key_and_carry_the_admin_pages_game_api_guard(): void
    {
        $registry = app(ApiDocRegistry::class);
        $router = app(Router::class);
        $routes = $this->programRoutes();
        $guards = [];

        foreach ($routes as $name => $route) {
            $middleware = $router->gatherRouteMiddleware($route);
            $guards[substr($name, strlen('api.v1.staff.'))] = [
                'dangerous' => $registry->isDangerous($route),
                'idempotency_key' => in_array(EnsureApiIdempotency::class.':required', $middleware, true),
                'game_api' => in_array(BlockWhenPWDown::class, $middleware, true),
            ];
        }

        $expected = [
            'grant-applications.approve' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => true],
            'grant-applications.deny' => ['dangerous' => false, 'idempotency_key' => false, 'game_api' => true],
            'city-grant-requests.approve' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'loans.approve' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => true],
            'loans.deny' => ['dangerous' => false, 'idempotency_key' => false, 'game_api' => true],
            'loans.update' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'loans.mark-paid' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => true],
            'direct-deposit.brackets.store' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'direct-deposit.brackets.update' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'direct-deposit.brackets.destroy' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'growth-circles.enrollments.disenroll' => ['dangerous' => false, 'idempotency_key' => false, 'game_api' => true],
            'growth-circles.enrollments.reapply-bracket' => ['dangerous' => false, 'idempotency_key' => false, 'game_api' => true],
            'market.resources.toggle' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
            'market.resources.update' => ['dangerous' => true, 'idempotency_key' => true, 'game_api' => false],
        ];

        $this->assertEquals($expected, array_filter($guards, static fn (array $guard): bool => in_array(true, $guard, true)));
    }

    /**
     * The routes that credit an account, change what a member owes or set what members are paid.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function dangerousEndpoints(): array
    {
        return [
            'grant-applications.approve' => ['POST', '/grant-applications/{application}/approve', 'manage-grants'],
            'city-grant-requests.approve' => ['POST', '/city-grant-requests/{CityGrantRequest}/approve', 'manage-city-grants'],
            'loans.approve' => ['POST', '/loans/{loan}/approve', 'manage-loans'],
            'loans.update' => ['PUT', '/loans/{loan}', 'manage-loans'],
            'loans.mark-paid' => ['POST', '/loans/{loan}/mark-paid', 'manage-loans'],
            'direct-deposit.brackets.store' => ['POST', '/direct-deposit/brackets', 'manage-dd'],
            'direct-deposit.brackets.update' => ['PUT', '/direct-deposit/brackets', 'manage-dd'],
            'direct-deposit.brackets.destroy' => ['DELETE', '/direct-deposit/brackets', 'manage-dd'],
            'market.resources.toggle' => ['POST', '/market/resources/{marketResource}/toggle', 'manage-market'],
            'market.resources.update' => ['PUT', '/market/resources/{marketResource}', 'manage-market'],
        ];
    }

    #[DataProvider('dangerousEndpoints')]
    public function test_dangerous_endpoint_needs_the_site_switch_the_payouts_scope_and_an_idempotency_key(
        string $method,
        string $path,
        string $permission,
    ): void {
        [, $nation, $account] = $this->createMemberWithAccount(777010);
        $url = '/api/v1/admin'.strtr($path, $this->existingRecordIds($nation, $account));
        $staff = $this->createStaff([$permission], 777040);

        $this->withApiToken($staff, $this->payoutScopes())
            ->json($method, $url, [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, ['staff-programs:write'])
            ->json($method, $url, [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-finance:payouts');

        $this->withApiToken($staff, ['staff-finance:payouts'])
            ->json($method, $url, [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-programs:write');

        $this->withApiToken($staff, $this->payoutScopes())
            ->json($method, $url)
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertSame(1, Loan::query()->where('status', 'pending')->where('pending_key', 1)->count());
        $this->assertSame(1, GrantApplication::query()->where('status', 'pending')->count());
        $this->assertSame(1, CityGrantRequest::query()->where('status', 'pending')->count());
    }

    /**
     * @param  list<string>  $required
     * @param  list<string>  $anyOf
     */
    #[DataProvider('endpoints')]
    public function test_endpoint_refuses_members_missing_permissions_and_missing_scopes(
        string $method,
        string $path,
        string $scope,
        array $required,
        array $anyOf = [],
    ): void {
        [$member, $nation, $account] = $this->createMemberWithAccount(777010);
        $url = '/api/v1/admin'.strtr($path, $this->existingRecordIds($nation, $account));
        $headers = $this->idempotencyHeaders();
        $everyPermission = [...$required, ...array_slice($anyOf, 0, 1)];

        $this->withApiToken($member, [$scope])
            ->json($method, $url, [], $headers)
            ->assertForbidden();

        $this->withApiToken($this->createStaff([], 777011), [$scope])
            ->json($method, $url, [], $headers)
            ->assertForbidden();

        foreach ($required as $index => $permission) {
            $withoutOne = array_values(array_diff($everyPermission, [$permission]));

            $this->withApiToken($this->createStaff($withoutOne, 777020 + $index), [$scope])
                ->json($method, $url, [], $headers)
                ->assertForbidden();
        }

        if ($anyOf !== []) {
            $this->withApiToken($this->createStaff($required, 777030), [$scope])
                ->json($method, $url, [], $headers)
                ->assertForbidden();
        }

        $otherScope = str_ends_with($scope, ':read') ? 'staff-programs:write' : 'staff-programs:read';

        $this->withApiToken($this->createStaff($everyPermission, 777040), [$otherScope, 'staff-finance:read', 'grants:write', 'loans:write'])
            ->json($method, $url, [], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', $scope);

        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_documented_examples_use_the_field_names_the_endpoints_really_return(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount(777010);
        $this->existingRecordIds($nation, $account);
        $staff = $this->createStaff([
            'view-grants', 'manage-grants', 'view-city-grants', 'view-loans', 'view-accounts', 'view-dd',
            'view-growth-circles', 'view-mmr', 'view-market', 'view-lottery',
        ], 777040);
        $examples = collect(app(ApiDocRegistry::class)->endpoints())->keyBy('name');

        // Route name => [path, path of the documented item, path of the real item].
        $comparisons = [
            'grants.index' => ['/grants', 'data.0', 'data.0'],
            'grant-applications.index' => ['/grant-applications', 'data.0', 'data.0'],
            'grant-applications.index decision' => ['/grant-applications', 'data.0.decision', 'data.0.decision'],
            'city-grants.index' => ['/city-grants', 'data.0', 'data.0'],
            'city-grant-requests.index' => ['/city-grant-requests', 'data.0', 'data.0'],
            'loans.index' => ['/loans', 'data.1', 'data.0'],
            'direct-deposit.show' => ['/direct-deposit', 'data', 'data'],
            'growth-circles.index' => ['/growth-circles', 'data', 'data'],
            'mmr.show' => ['/mmr', 'data', 'data'],
            'market.show' => ['/market', 'data', 'data'],
            'market.show resource' => ['/market', 'data.resources.0', 'data.resources.0'],
            'market.show stats' => ['/market', 'data.stats_30_days', 'data.stats_30_days'],
            'lottery.show' => ['/lottery', 'data', 'data'],
            'lottery.show next drawing' => ['/lottery', 'data.next_drawing', 'data.next_drawing'],
        ];

        foreach ($comparisons as $label => [$path, $documentedPath, $realPath]) {
            $name = 'api.v1.staff.'.explode(' ', $label)[0];
            $response = $this->withApiToken($staff, ['staff-programs:read'])
                ->getJson('/api/v1/admin'.$path)
                ->assertOk();

            $this->assertSame(
                array_keys((array) data_get($examples[$name]['response'], $documentedPath)),
                array_keys((array) $response->json($realPath)),
                "The documented example for [{$label}] does not match the response.",
            );
        }
    }

    public function test_requests_without_a_token_are_rejected(): void
    {
        $this->getJson('/api/v1/admin/grants')->assertUnauthorized();
        $this->postJson('/api/v1/admin/loans/1/approve')->assertUnauthorized();
    }

    /**
     * Real records for every path parameter, so a refusal is about access and not a missing record.
     *
     * @return array<string, string>
     */
    private function existingRecordIds(Nation $nation, Account $account): array
    {
        $grant = $this->createGrant();
        $pendingRequest = ['nation_id' => $nation->id, 'account_id' => $account->id, 'status' => 'pending', 'pending_key' => 1];

        return array_map(strval(...), [
            '{grant}' => $grant->id,
            '{application}' => GrantApplication::query()->create([...$pendingRequest, 'grant_id' => $grant->id])->id,
            '{city_grant}' => CityGrant::query()->create(['city_number' => 6, 'grant_amount' => 100, 'enabled' => true, 'description' => '', 'requirements' => []])->id,
            '{CityGrantRequest}' => CityGrantRequest::query()->create([...$pendingRequest, 'city_number' => 6, 'grant_amount' => 320000])->id,
            '{loan}' => Loan::query()->create([
                ...$pendingRequest,
                'amount' => 250000,
                'term_weeks' => 12,
                'remaining_balance' => 250000,
                'weekly_interest_paid' => 0,
                'scheduled_weekly_payment' => 0,
                'past_due_amount' => 0,
                'accrued_interest_due' => 0,
            ])->id,
            '{nation}' => $nation->id,
            '{marketResource}' => MarketResource::query()->create(['resource' => 'steel', 'is_enabled' => false])->id,
        ]);
    }

    /**
     * @return array<string, Route>
     */
    private function programRoutes(): array
    {
        return array_filter(
            app(ApiDocRegistry::class)->publicRoutes(),
            static fn (string $name): bool => collect(self::NAME_PREFIXES)->contains(
                static fn (string $prefix): bool => str_starts_with($name, $prefix),
            ),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
