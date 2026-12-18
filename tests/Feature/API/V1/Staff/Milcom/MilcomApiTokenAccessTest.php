<?php

namespace Tests\Feature\API\V1\Staff\Milcom;

use App\Models\Alliance;
use App\Models\MilcomEvent;
use App\Models\MilcomObjectiveRecommendation;
use App\Models\MilcomOperation;
use App\Models\Nation;
use App\Models\User;
use App\Models\WarPlan;
use App\Support\Api\Docs\ApiDocRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\Feature\Milcom\Concerns\BuildsMilcomFixtures;
use Tests\FeatureTestCase;

class MilcomApiTokenAccessTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsMilcomFixtures;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const READ = 'staff-military:read';

    private const WRITE = 'staff-military:write';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('milcom.v2_enabled', true);
    }

    public function test_a_read_token_can_read_but_cannot_write(): void
    {
        $manager = $this->createMilcomManager();
        $operation = $this->createMilcomOperation(['name' => 'Coalition Dawn']);
        $token = $this->createApiToken($manager, [self::READ]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data' => ['summary', 'exceptions', 'operations'], 'meta' => ['generated_at'], 'links']);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/milcom/operations/{$operation->id}")
            ->assertOk()
            ->assertJsonPath('data.operation.id', $operation->id)
            ->assertJsonPath('data.operation.name', 'Coalition Dawn')
            ->assertJsonPath('data.operation.generation_version', 1);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Refused plan'])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/milcom/operations/{$operation->id}/archive", ['generation_version' => 1])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->assertDatabaseCount('milcom_operations', 1);
        $this->assertNull($operation->fresh()->archived_at);
    }

    public function test_a_write_token_can_create_a_plan_but_cannot_read(): void
    {
        $manager = $this->createMilcomManager();
        $token = $this->createApiToken($manager, [self::WRITE]);

        $response = $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Coalition Dawn'])
            ->assertCreated()
            ->assertJsonPath('data.operation.name', 'Coalition Dawn')
            ->assertJsonPath('data.operation.type', 'plan')
            ->assertJsonPath('data.operation.status', 'draft')
            ->assertJsonPath('data.operation.current_stage', 'scope')
            ->assertJsonPath('data.operation.created_by', $manager->id)
            ->assertJsonPath('meta.generation_version', 1)
            ->assertJsonPath('message', 'Mass war plan created.');

        $operation = MilcomOperation::query()->sole();
        $this->assertSame($operation->id, $response->json('data.operation.id'));

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/milcom/operations/{$operation->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::READ);
    }

    public function test_a_token_without_military_scopes_is_refused(): void
    {
        $manager = $this->createMilcomManager();
        $token = $this->createApiToken($manager, ['profile:read', 'staff-finance:read', 'staff-finance:write']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::READ);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Refused plan'])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->assertDatabaseCount('milcom_operations', 0);
    }

    public function test_a_member_is_refused_even_with_military_scopes(): void
    {
        $member = $this->grantPermissions($this->createVerifiedUser(), ['manage-war-room']);
        $this->attachDiscordAccount($member);
        $token = $this->createApiToken($member, [self::READ, self::WRITE]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertForbidden()
            ->assertJsonPath('message', 'You must be an administrator to view this page.')
            ->assertJsonMissingPath('data');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Refused plan'])
            ->assertForbidden();

        $this->assertDatabaseCount('milcom_operations', 0);
    }

    public function test_an_administrator_without_manage_war_room_is_refused(): void
    {
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['view-members']);
        $this->attachDiscordAccount($admin);
        $operation = $this->createMilcomOperation();
        $token = $this->createApiToken($admin, [self::READ, self::WRITE]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertForbidden()
            ->assertJsonPath('message', 'This action is unauthorized.')
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('data');

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/milcom/operations/{$operation->id}")
            ->assertForbidden();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Refused plan'])
            ->assertForbidden();

        $this->assertDatabaseCount('milcom_operations', 1);
    }

    public function test_a_legacy_wildcard_token_still_reaches_the_named_military_routes(): void
    {
        $manager = $this->createMilcomManager();
        $token = $this->createApiToken($manager, ['*']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data' => ['summary', 'exceptions', 'operations']]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/operations')
            ->assertOk()
            ->assertJsonPath('data.operations', []);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Legacy token plan'])
            ->assertCreated();

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_the_group_is_unavailable_to_tokens_while_military_operations_are_off(): void
    {
        $manager = $this->createMilcomManager();
        $token = $this->createApiToken($manager, [self::READ, self::WRITE]);
        config()->set('milcom.v2_requested', false);
        config()->set('milcom.v2_enabled', false);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/milcom/dashboard')
            ->assertServiceUnavailable()
            ->assertJsonPath('error.code', 'milcom_v2_disabled');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/milcom/operations', ['name' => 'Refused plan'])
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('milcom_operations', 0);
    }

    public function test_a_token_cannot_change_an_operation_held_by_federation(): void
    {
        $manager = $this->createMilcomManager();
        $operation = $this->createMilcomOperation(['federation_action_required' => true]);
        $token = $this->createApiToken($manager, [self::READ, self::WRITE]);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/milcom/operations/{$operation->id}")
            ->assertOk();

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/milcom/operations/{$operation->id}/complete", ['generation_version' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('errors.federation_error.0', 'federation_action_required');

        $this->assertNull($operation->fresh()->completed_at);
    }

    public function test_previous_war_room_reads_follow_the_same_scope_and_permission_rules(): void
    {
        config()->set('milcom.v1_enabled', true);
        $manager = $this->createMilcomManager();
        $adminWithoutPermission = $this->createVerifiedAdmin();
        $this->attachDiscordAccount($adminWithoutPermission);
        $plan = WarPlan::query()->create(['name' => 'Winter offensive']);
        $uri = "/api/v1/war-plans/{$plan->id}/targets";

        $this->withApiToken($manager, [self::READ])
            ->getJson($uri)
            ->assertOk()
            ->assertJsonPath('targets', [])
            ->assertJsonStructure(['targets', 'preferred_assignments_per_target']);

        $this->withApiToken($manager, ['*'])->getJson($uri)->assertOk();

        $this->withApiToken($manager, [self::WRITE])
            ->getJson($uri)
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::READ);

        $this->withApiToken($adminWithoutPermission, [self::READ])->getJson($uri)->assertForbidden();

        $member = $this->createVerifiedUser();
        $this->attachDiscordAccount($member);
        $this->withApiToken($member, [self::READ])->getJson($uri)->assertForbidden();
    }

    public function test_previous_war_room_reads_are_gone_once_it_is_retired(): void
    {
        config()->set('milcom.v1_enabled', false);
        $manager = $this->createMilcomManager();
        $plan = WarPlan::query()->create(['name' => 'Winter offensive']);

        $this->withApiToken($manager, [self::READ])
            ->getJson("/api/v1/war-plans/{$plan->id}/targets")
            ->assertGone()
            ->assertJsonPath('error.code', 'legacy_milcom_gone');
    }

    public function test_every_military_route_is_named_scoped_and_permission_checked(): void
    {
        $registry = app(ApiDocRegistry::class);
        $routes = collect($registry->publicRoutes())
            ->filter(fn ($route, string $name): bool => str_starts_with($name, 'api.milcom.') || str_starts_with($name, 'api.admin.war-plans.'));

        $this->assertCount(38, $routes);
        $this->assertSame([], array_values(array_filter(
            $registry->unnamedPublicRouteUris(),
            static fn (string $uri): bool => str_contains($uri, 'api/v1/milcom') || str_contains($uri, 'api/v1/war-plans'),
        )));

        foreach ($routes as $name => $route) {
            $isRead = in_array('GET', $route->methods(), true);

            $this->assertSame($isRead ? self::READ : self::WRITE, $registry->scopeFor($route), "Route [{$name}] has the wrong scope.");
            $this->assertTrue($registry->isStaff($route), "Route [{$name}] is not administrator-only.");
            $this->assertFalse($registry->isDangerous($route), "Route [{$name}] must not be marked dangerous.");

            if (str_starts_with($name, 'api.milcom.')) {
                $this->assertSame(['manage-war-room'], $registry->permissionsFor($route), "Route [{$name}] does not require manage-war-room.");
            }
        }
    }

    public function test_every_military_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.milcom.', 'api.admin.war-plans.');
    }

    public function test_documented_military_endpoints_give_runnable_examples(): void
    {
        $endpoints = collect(app(ApiDocRegistry::class)->endpoints())
            ->filter(fn (array $endpoint): bool => str_starts_with($endpoint['name'], 'api.milcom.') || str_starts_with($endpoint['name'], 'api.admin.war-plans.'));

        $this->assertCount(38, $endpoints);

        foreach ($endpoints as $endpoint) {
            $this->assertNotSame($endpoint['name'], $endpoint['summary'], "Endpoint [{$endpoint['name']}] has no summary.");
            $this->assertNotNull($endpoint['response'], "Endpoint [{$endpoint['name']}] has no example response.");

            foreach ($endpoint['path_params'] as $parameter => $definition) {
                $this->assertArrayHasKey('example', $definition, "Path parameter [{$parameter}] of [{$endpoint['name']}] has no example.");
            }

            foreach ($endpoint['body'] as $field => $definition) {
                if ($definition['required']) {
                    $this->assertArrayHasKey('example', $definition, "Required field [{$field}] of [{$endpoint['name']}] has no example.");
                }
            }
        }
    }

    public function test_documented_read_examples_have_the_same_fields_as_the_real_responses(): void
    {
        $manager = $this->createMilcomManager();
        $friendlyAlliance = Alliance::factory()->create(['name' => 'Rose Guard', 'acronym' => 'RG']);
        $enemyAlliance = Alliance::factory()->create();
        $friendly = Nation::factory()->create(['alliance_id' => $friendlyAlliance->id, 'alliance_position' => 'MEMBER']);
        $target = Nation::factory()->create(['alliance_id' => $enemyAlliance->id]);
        $operation = $this->createMilcomOperation();
        $objective = $this->createMilcomObjective($operation, $target);
        $run = $this->attachSuccessfulRecommendation($objective, [$friendly]);
        $this->createAssignment($objective, $friendly, ['recommendation_run_id' => $run->id]);
        MilcomObjectiveRecommendation::query()->create([
            'recommendation_run_id' => $run->id,
            'objective_id' => $objective->id,
            'team_score' => 88,
            'confidence' => 100,
            'proposed_team' => ['nation_ids' => [$friendly->id], 'score' => 88, 'partial' => false],
            'alternatives' => [],
            'blocker_summary' => [],
            'factor_explanations' => ['members' => [], 'warnings' => []],
        ]);
        MilcomEvent::query()->create([
            'source' => 'officer',
            'event_type' => 'operation.created',
            'operation_id' => $operation->id,
            'occurred_at' => now(),
        ]);
        $token = $this->createApiToken($manager, [self::READ]);

        $cases = [
            ['api.milcom.dashboard', '/api/v1/milcom/dashboard', 'data.summary'],
            ['api.milcom.dashboard', '/api/v1/milcom/dashboard', 'data.operations.0'],
            ['api.milcom.alliances.index', '/api/v1/milcom/alliances?q=Rose', 'data.alliances.0'],
            ['api.milcom.operations.index', '/api/v1/milcom/operations', 'data.operations.0'],
            ['api.milcom.operations.index', '/api/v1/milcom/operations', 'meta'],
            ['api.milcom.operations.show', "/api/v1/milcom/operations/{$operation->id}", 'data.operation'],
            ['api.milcom.operations.show', "/api/v1/milcom/operations/{$operation->id}", 'data.summary'],
            ['api.milcom.operations.objectives.index', "/api/v1/milcom/operations/{$operation->id}/objectives?filter=all", 'data.objectives.0'],
            ['api.milcom.operations.objectives.index', "/api/v1/milcom/operations/{$operation->id}/objectives?filter=all", 'data.objectives.0.target'],
            ['api.milcom.operations.objectives.index', "/api/v1/milcom/operations/{$operation->id}/objectives?filter=all", 'data.objectives.0.assigned_nations.0'],
            ['api.milcom.operations.assignments.index', "/api/v1/milcom/operations/{$operation->id}/assignments", 'data.assignments.0'],
            ['api.milcom.objectives.show', "/api/v1/milcom/objectives/{$objective->id}", 'data.objective'],
            ['api.milcom.objectives.show', "/api/v1/milcom/objectives/{$objective->id}", 'data.objective.assignments.0'],
            ['api.milcom.objectives.show', "/api/v1/milcom/objectives/{$objective->id}", 'data.objective.recommendation'],
            ['api.milcom.recommendation-runs.show', "/api/v1/milcom/recommendation-runs/{$run->id}", 'data.recommendation_run'],
            ['api.milcom.events.index', "/api/v1/milcom/events?operation_id={$operation->id}", 'data.events.0'],
        ];
        $examples = collect(app(ApiDocRegistry::class)->endpoints())->keyBy('name');

        foreach ($cases as [$routeName, $uri, $path]) {
            $actual = $this->withPlainApiToken($token)->getJson($uri)->assertOk()->json($path);
            $documented = data_get($examples[$routeName]['response'], $path);

            $this->assertIsArray($actual, "[{$routeName}] returned nothing at [{$path}].");
            $this->assertIsArray($documented, "[{$routeName}] documents nothing at [{$path}].");
            $this->assertEqualsCanonicalizing(
                array_keys($actual),
                array_keys($documented),
                "The documented example of [{$routeName}] at [{$path}] does not match the real response.",
            );
        }
    }

    public function test_a_session_without_a_token_is_not_limited_by_scopes(): void
    {
        /** @var User $manager */
        $manager = $this->createMilcomManager();

        $this->actingAs($manager, 'web')
            ->getJson('/api/v1/milcom/dashboard')
            ->assertOk();
    }
}
