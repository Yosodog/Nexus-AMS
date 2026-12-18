<?php

namespace Tests\Feature\API\V1\Programs;

use App\Enums\GrantDecisionReason;
use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\BlockWhenPWDown;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Services\SettingService;
use Illuminate\Routing\Middleware\ThrottleRequests;

class GrantApiTest extends ProgramApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setCityAverage(15.0);
        SettingService::setCityAverageUpdatedAt(now());
        SettingService::setGrantApprovalsEnabled(true);
        config([
            'grants.rate_limits.nation_per_minute' => 100,
            'grants.rate_limits.ip_per_minute' => 100,
        ]);
    }

    public function test_members_see_the_enabled_grants_and_outsiders_see_none(): void
    {
        [$member] = $this->createMember();
        [$outsider] = $this->createMember(['alliance_id' => 4242]);
        $this->createGrant(['name' => 'Zeta Grant', 'slug' => 'zeta-grant']);
        $alpha = $this->createGrant(['name' => 'Alpha Grant', 'slug' => 'alpha-grant', 'money' => 250000, 'food' => 5000]);
        $this->createGrant(['name' => 'Hidden Grant', 'slug' => 'hidden-grant', 'is_enabled' => false]);

        $response = $this->withApiToken($member, ['grants:read'])
            ->getJson('/api/v1/grants')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonPath('data.0.slug', 'alpha-grant')
            ->assertJsonPath('data.0.payout.money', 250000)
            ->assertJsonPath('data.0.payout.food', 5000)
            ->assertJsonPath('data.1.slug', 'zeta-grant')
            ->assertJsonPath('meta.total', 2);

        $this->assertSame(
            ['id', 'slug', 'name', 'description', 'is_one_time', 'payout'],
            array_keys($response->json('data.0')),
        );

        $this->withApiToken($outsider, ['grants:read'])
            ->getJson('/api/v1/grants')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_one_grant_reports_requirements_and_the_callers_eligibility(): void
    {
        [$user] = $this->createMember(['num_cities' => 5]);
        $grant = $this->createGrant([
            'is_one_time' => true,
            'validation_rules' => [
                'group' => 'all',
                'rules' => [['field' => 'num_cities', 'operator' => 'gte', 'value' => 10, 'message' => '']],
            ],
        ]);
        $open = $this->createGrant(['name' => 'Open Grant', 'slug' => 'open-grant']);
        $token = $this->createApiToken($user, ['grants:read']);

        $response = $this->withPlainApiToken($token)
            ->getJson("/api/v1/grants/{$grant->slug}")
            ->assertOk()
            ->assertJsonPath('data.slug', 'growth-grant')
            ->assertJsonPath('data.is_one_time', true)
            ->assertJsonPath('data.eligibility.passes', false)
            ->assertJsonCount(1, 'data.eligibility.failures')
            ->assertJsonCount(1, 'data.requirements')
            ->assertJsonPath('data.already_received', false)
            ->assertJsonPath('data.application.can_apply', false);

        $this->assertSame($response->json('data.eligibility.failures'), $response->json('data.application.blocked_by'));

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/grants/{$open->slug}")
            ->assertOk()
            ->assertJsonPath('data.eligibility.passes', true)
            ->assertJsonPath('data.requirements', [])
            ->assertJsonPath('data.application.can_apply', true)
            ->assertJsonPath('data.application.blocked_by', []);
    }

    public function test_a_disabled_grant_looks_exactly_like_a_missing_grant(): void
    {
        [$user] = $this->createMember();
        $this->createGrant(['slug' => 'hidden-grant', 'is_enabled' => false]);
        $token = $this->createApiToken($user, ['grants:read']);

        $disabled = $this->withPlainApiToken($token)->getJson('/api/v1/grants/hidden-grant')->assertNotFound();
        $missing = $this->withPlainApiToken($token)->getJson('/api/v1/grants/absent-grant')->assertNotFound();

        $this->assertSame(
            str_replace('absent-grant', 'SLUG', $missing->json('message')),
            str_replace('hidden-grant', 'SLUG', $disabled->json('message')),
        );
    }

    public function test_grant_history_lists_only_the_callers_applications_without_staff_fields(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, $otherNation, $otherAccount] = $this->createMember();
        $grant = $this->createGrant(['money' => 250000]);
        $denied = GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'program_name_snapshot' => 'Growth Grant',
            'program_version_snapshot' => 2,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'denied',
            'decision_reason_code' => GrantDecisionReason::EligibilityNotMet,
            'decision_explanation' => 'Build more cities first.',
            'decision_internal_note' => 'Staff only: flagged for review.',
            'submitted_at' => now()->subDays(2),
            'denied_at' => now()->subDay(),
            'decided_at' => now()->subDay(),
            'money' => 250000,
        ]);
        GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'nation_id' => $otherNation->id,
            'account_id' => $otherAccount->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $response = $this->withApiToken($user, ['grants:read'])
            ->getJson('/api/v1/grants/applications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $denied->id)
            ->assertJsonPath('data.0.program_name', 'Growth Grant')
            ->assertJsonPath('data.0.program_version', 2)
            ->assertJsonPath('data.0.status', 'denied')
            ->assertJsonPath('data.0.account.name', 'Primary')
            ->assertJsonPath('data.0.payout_recorded', true)
            ->assertJsonPath('data.0.payout.money', 250000)
            ->assertJsonPath('data.0.decision.reason_code', 'eligibility_not_met')
            ->assertJsonPath('data.0.decision.reason', 'Eligibility requirements not met')
            ->assertJsonPath('data.0.decision.explanation', 'Build more cities first.')
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([
            'id', 'grant_id', 'program_name', 'program_version', 'status', 'account_id', 'account',
            'payout_recorded', 'payout', 'decision', 'submitted_at', 'decided_at', 'disbursed_at',
        ], array_keys($response->json('data.0')));
        $this->assertStringNotContainsString('Staff only', $response->getContent());
        $this->assertStringNotContainsString('reviewed_by', $response->getContent());
    }

    public function test_a_member_can_apply_for_a_grant(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $grant = $this->createGrant(['money' => 250000]);

        $this->withApiToken($user, ['grants:write'])
            ->postJson("/api/v1/grants/{$grant->slug}/applications", [
                'account_id' => $account->id,
            ], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.grant_id', $grant->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.program_name', 'Growth Grant')
            ->assertJsonPath('data.account.id', $account->id)
            ->assertJsonPath('data.payout.money', 250000)
            ->assertJsonPath('data.decision', null);

        $this->assertDatabaseHas('grant_applications', [
            'grant_id' => $grant->id,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);
    }

    public function test_grant_applications_are_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember();
        [$applicant, , $applicantAccount] = $this->createMember(['alliance_position' => 'APPLICANT', 'alliance_position_id' => 1]);
        $grant = $this->createGrant();
        $disabled = $this->createGrant(['name' => 'Disabled Grant', 'slug' => 'disabled-grant', 'is_enabled' => false]);
        $strict = $this->createGrant([
            'name' => 'Strict Grant',
            'slug' => 'strict-grant',
            'validation_rules' => [
                'group' => 'all',
                'rules' => [['field' => 'num_cities', 'operator' => 'gte', 'value' => 10, 'message' => '']],
            ],
        ]);
        $token = $this->createApiToken($user, ['grants:write']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$disabled->slug}/applications", ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'This grant is currently disabled.');

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$grant->slug}/applications", ['account_id' => $otherAccount->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'You do not own the selected account.');

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$grant->slug}/applications", [], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'Select an account for the grant disbursement.']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$strict->slug}/applications", ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('grant');

        $this->withApiToken($applicant, ['grants:write'])
            ->postJson("/api/v1/grants/{$grant->slug}/applications", ['account_id' => $applicantAccount->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance' => 'Applicants are not eligible for financial aid.']);

        $this->assertSame(0, GrantApplication::query()->count());

        GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$grant->slug}/applications", ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You already have a pending application for this grant.');

        $this->assertSame(1, GrantApplication::query()->count());
    }

    public function test_a_one_time_grant_cannot_be_received_twice(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $grant = $this->createGrant(['is_one_time' => true]);
        GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'approved',
        ]);
        $token = $this->createApiToken($user, ['grants:read', 'grants:write']);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/grants/{$grant->slug}")
            ->assertOk()
            ->assertJsonPath('data.already_received', true)
            ->assertJsonPath('data.application.can_apply', false)
            ->assertJsonPath('data.application.blocked_by.0', 'You have already received this grant.');

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/grants/{$grant->slug}/applications", ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You have already received this grant.');

        $this->assertSame(1, GrantApplication::query()->count());
    }

    public function test_grant_endpoints_need_their_scopes_and_an_idempotency_key(): void
    {
        [$user, , $account] = $this->createMember();
        $grant = $this->createGrant();
        $this->createCityGrant(6);

        foreach (['/api/v1/grants', "/api/v1/grants/{$grant->slug}", '/api/v1/grants/applications', '/api/v1/city-grants'] as $uri) {
            $this->withApiToken($user, ['loans:read'])
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'grants:read');
        }

        foreach (["/api/v1/grants/{$grant->slug}/applications", '/api/v1/city-grants/requests'] as $uri) {
            $this->withApiToken($user, ['grants:read'])
                ->postJson($uri, ['account_id' => $account->id], $this->idempotencyHeader())
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'grants:write');

            $this->withApiToken($user, ['grants:write'])
                ->postJson($uri, ['account_id' => $account->id])
                ->assertBadRequest()
                ->assertJsonPath('code', 'idempotency_key_required');
        }

        $this->assertSame(0, GrantApplication::query()->count());
        $this->assertSame(0, CityGrantRequest::query()->count());
    }

    public function test_the_city_grant_overview_shows_tiers_eligibility_and_past_requests(): void
    {
        [$user, $nation, $account] = $this->createMember(['num_cities' => 5]);
        [, $otherNation, $otherAccount] = $this->createMember();
        $next = $this->createCityGrant(6);
        $this->createCityGrant(7, ['requirements' => [
            'group' => 'all',
            'rules' => [['field' => 'num_cities', 'operator' => 'gte', 'value' => 6, 'message' => '']],
        ]]);
        $this->createCityGrant(8, ['enabled' => false]);
        $past = CityGrantRequest::query()->create([
            'city_number' => 5,
            'grant_amount' => 1000000,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'approved',
            'approved_at' => now()->subWeek(),
        ]);
        CityGrantRequest::query()->create([
            'city_number' => 6,
            'grant_amount' => 2000000,
            'nation_id' => $otherNation->id,
            'account_id' => $otherAccount->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $response = $this->withApiToken($user, ['grants:read'])
            ->getJson('/api/v1/city-grants')
            ->assertOk()
            ->assertJsonPath('data.next_city_number', 6)
            ->assertJsonPath('data.city_average', 15)
            ->assertJsonPath('data.has_pending_request', false)
            ->assertJsonPath('data.next_grant.id', $next->id)
            ->assertJsonPath('data.next_grant.city_number', 6)
            ->assertJsonPath('data.next_grant.grant_percent', 100)
            ->assertJsonPath('data.next_eligibility.passes', true)
            ->assertJsonCount(2, 'data.grants')
            ->assertJsonPath('data.grants.1.city_number', 7)
            ->assertJsonPath('data.grants.1.is_next', false)
            ->assertJsonCount(1, 'data.grants.1.requirements')
            ->assertJsonCount(1, 'data.requests')
            ->assertJsonPath('data.requests.0.id', $past->id)
            ->assertJsonPath('data.requests.0.status', 'approved')
            ->assertJsonPath('data.requests.0.grant_amount', 1000000);

        $this->assertIsNumeric($response->json('data.next_grant.estimated_amount'));
        $this->assertSame([
            'id', 'city_number', 'description', 'grant_percent', 'estimated_amount',
            'requirements_valid', 'requirements', 'is_next',
        ], array_keys($response->json('data.grants.0')));
        $this->assertSame([
            'id', 'city_number', 'grant_amount', 'status', 'account_id', 'requested_at', 'approved_at', 'denied_at',
        ], array_keys($response->json('data.requests.0')));
    }

    public function test_a_member_can_request_the_grant_for_their_next_city(): void
    {
        [$user, $nation, $account] = $this->createMember(['num_cities' => 5]);
        $this->createCityGrant(6);

        $this->withApiToken($user, ['grants:write'])
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.city_number', 6)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.account_id', $account->id);

        $this->assertDatabaseHas('city_grant_requests', [
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'city_number' => 6,
            'status' => 'pending',
            'pending_key' => 1,
        ]);
    }

    public function test_city_grant_requests_are_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember(['num_cities' => 5]);
        [, , $otherAccount] = $this->createMember();
        $token = $this->createApiToken($user, ['grants:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_grant_policy_limit');

        $this->createCityGrant(6);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $otherAccount->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'The selected account is unavailable or does not belong to your nation.']);

        $this->assertSame(0, CityGrantRequest::query()->count());

        CityGrantRequest::query()->create([
            'city_number' => 6,
            'grant_amount' => 2000000,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_grant_pending_request')
            ->assertJsonPath('message', 'You already have a city grant request awaiting review. Wait for a decision before submitting another request.');

        $this->withApiToken($user, ['grants:read'])
            ->getJson('/api/v1/city-grants')
            ->assertOk()
            ->assertJsonPath('data.has_pending_request', true);

        $this->assertSame(1, CityGrantRequest::query()->count());
    }

    public function test_a_city_grant_with_unmet_requirements_is_refused(): void
    {
        [$user, , $account] = $this->createMember(['num_cities' => 5]);
        $this->createCityGrant(6, ['requirements' => [
            'group' => 'all',
            'rules' => [['field' => 'num_cities', 'operator' => 'gte', 'value' => 20, 'message' => '']],
        ]]);
        $token = $this->createApiToken($user, ['grants:read', 'grants:write']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/city-grants')
            ->assertOk()
            ->assertJsonPath('data.next_eligibility.passes', false)
            ->assertJsonCount(1, 'data.next_eligibility.failures');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'city_grant_eligibility');

        $this->assertSame(0, CityGrantRequest::query()->count());
    }

    public function test_grant_requests_share_the_websites_rate_limit(): void
    {
        config(['grants.rate_limits.nation_per_minute' => 2]);
        [$user, , $account] = $this->createMember();
        $grant = $this->createGrant(['is_enabled' => false]);
        $token = $this->createApiToken($user, ['grants:write']);

        foreach (range(1, 2) as $attempt) {
            $this->withPlainApiToken($token)
                ->postJson("/api/v1/grants/{$grant->slug}/applications", ['account_id' => $account->id], $this->idempotencyHeader())
                ->assertUnprocessable();
        }

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/city-grants/requests', ['account_id' => $account->id], $this->idempotencyHeader())
            ->assertTooManyRequests();
    }

    public function test_grant_request_routes_keep_the_website_safeguards(): void
    {
        foreach (['api.v1.grants.applications.store', 'api.v1.city-grants.requests.store'] as $routeName) {
            $middleware = $this->routeMiddleware($routeName);

            $this->assertContains(BlockWhenPWDown::class, $middleware, $routeName);
            $this->assertContains(ThrottleRequests::class.':grant-requests', $middleware, $routeName);
            $this->assertContains(EnsureApiIdempotency::class.':required', $middleware, $routeName);
        }
    }

    public function test_grant_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.grants.', 'api.v1.city-grants.');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createGrant(array $overrides = []): Grants
    {
        $grant = new Grants;
        $grant->name = $overrides['name'] ?? 'Growth Grant';
        $grant->slug = $overrides['slug'] ?? 'growth-grant';
        $grant->description = $overrides['description'] ?? 'Support for growth.';
        $grant->money = $overrides['money'] ?? 100000;
        $grant->food = $overrides['food'] ?? 0;
        $grant->validation_rules = $overrides['validation_rules'] ?? [];
        $grant->is_enabled = $overrides['is_enabled'] ?? true;
        $grant->is_one_time = $overrides['is_one_time'] ?? false;
        $grant->save();

        return $grant;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCityGrant(int $cityNumber, array $overrides = []): CityGrant
    {
        return CityGrant::query()->create([
            'description' => 'Growth support',
            'enabled' => true,
            'grant_amount' => 100,
            'city_number' => $cityNumber,
            'requirements' => [],
            ...$overrides,
        ]);
    }
}
