<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Models\Account;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\Nation;
use App\Notifications\CityGrantNotification;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffCityGrantsApiTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const REQUIREMENTS = [
        'group' => 'all',
        'rules' => [[
            'field' => 'num_cities',
            'operator' => 'gte',
            'value' => 5,
            'message' => '',
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
        $this->allowDangerousEndpoints();
    }

    public function test_staff_can_list_city_grants_with_estimates_and_pending_counts(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(7);
        $grant = $this->createCityGrant(6, ['requirements' => self::REQUIREMENTS]);
        $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['view-city-grants']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/city-grants')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $grant->id)
            ->assertJsonPath('data.0.city_number', 6)
            ->assertJsonPath('data.0.grant_percent', 100)
            ->assertJsonPath('data.0.enabled', true)
            ->assertJsonPath('data.0.description', 'Growth support')
            ->assertJsonPath('data.0.requirements.rules.0.field', 'num_cities')
            ->assertJsonCount(1, 'data.0.requirement_summary')
            ->assertJsonPath('data.0.pending_requests', 1)
            ->assertJsonPath('data.1.city_number', 7)
            ->assertJsonPath('data.1.pending_requests', 0)
            ->assertJsonPath('data.1.requirements', null);

        $this->assertGreaterThan(0, $response->json('data.0.estimated_amount'));
        $this->assertSame(
            ['id', 'city_number', 'grant_percent', 'estimated_amount', 'enabled', 'description', 'requirements', 'requirement_summary', 'pending_requests', 'created_at', 'updated_at'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_staff_can_create_and_update_a_city_grant(): void
    {
        $staff = $this->createStaff(['manage-city-grants']);

        $created = $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/city-grants', [
                'city_number' => 6,
                'grant_amount' => 100,
                'enabled' => true,
                'description' => 'Growth support',
                'requirements' => self::REQUIREMENTS,
            ])
            ->assertCreated()
            ->assertJsonPath('data.city_number', 6)
            ->assertJsonPath('data.grant_percent', 100)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.requirements.rules.0.field', 'num_cities');

        $grant = CityGrant::query()->sole();
        $this->assertSame($created->json('data.id'), $grant->id);
        $this->assertSame(self::REQUIREMENTS, $grant->requirements);
        $this->assertDatabaseHas('audit_logs', ['action' => 'city_grant_created', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson("/api/v1/admin/city-grants/{$grant->id}", [
                'city_number' => 6,
                'grant_amount' => 90,
                'enabled' => false,
                'description' => 'Updated support',
            ])
            ->assertOk()
            ->assertJsonPath('data.grant_percent', 90)
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.description', 'Updated support')
            ->assertJsonPath('data.requirements', null);

        $this->assertNull($grant->fresh()->requirements);
        $this->assertDatabaseHas('audit_logs', ['action' => 'city_grant_updated', 'actor_id' => $staff->id]);
    }

    public function test_city_grant_validation_matches_the_admin_form(): void
    {
        $this->createCityGrant(6);
        $other = $this->createCityGrant(7);
        $staff = $this->createStaff(['manage-city-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/city-grants', [
                'city_number' => 6,
                'grant_amount' => 5000,
                'requirements_json' => '{invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_number', 'grant_amount', 'enabled', 'requirements']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson("/api/v1/admin/city-grants/{$other->id}", [
                'city_number' => 6,
                'grant_amount' => 100,
                'enabled' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_number']);

        $this->assertDatabaseCount('city_grants', 2);
    }

    public function test_request_list_is_paginated_and_filterable(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        [, $otherNation, $otherAccount] = $this->createMemberWithAccount(777002);
        $pending = $this->createCityGrantRequest($nation, $account, 6);
        $this->createCityGrantRequest($otherNation, $otherAccount, 6, ['status' => 'approved', 'pending_key' => null, 'approved_at' => now()]);
        $staff = $this->createStaff(['view-city-grants']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/city-grant-requests?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.approvals_enabled', true)
            ->assertJsonPath('meta.pending_count', 1)
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.city_number', 6)
            ->assertJsonPath('data.0.grant_amount', 320000)
            ->assertJsonPath('data.0.nation.id', $nation->id)
            ->assertJsonPath('data.0.account_id', $account->id)
            ->assertJsonPath('data.0.approved_at', null);

        $this->assertSame(
            ['id', 'status', 'city_number', 'grant_amount', 'nation_id', 'nation', 'account_id', 'approved_at', 'denied_at', 'created_at'],
            array_keys($response->json('data.0')),
        );

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/city-grant-requests?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/city-grant-requests?status=lost')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_approving_pays_the_member_once_and_a_second_approve_pays_nothing(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);
        $headers = $this->idempotencyHeaders();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(320000.0, (float) $account->fresh()->money);
        $this->assertNull($request->fresh()->pending_key);
        $this->assertDatabaseHas('audit_logs', ['action' => 'city_grant_approved', 'actor_id' => $staff->id]);
        Notification::assertSentTo($nation, CityGrantNotification::class);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $headers)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'not_pending');

        $this->assertSame(320000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_approving_requires_an_idempotency_key(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve")
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_approving_is_dangerous_and_denying_is_not(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);
        $url = "/api/v1/admin/city-grant-requests/{$request->id}";

        $this->allowDangerousEndpoints(false);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("{$url}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("{$url}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-finance:payouts');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
        Notification::assertNothingSent();

        $this->allowDangerousEndpoints(false);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("{$url}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approving_is_refused_while_approvals_are_paused_or_the_tier_is_disabled(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $grant = $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);

        SettingService::setGrantApprovalsEnabled(false);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Grant approvals are currently paused.');

        SettingService::setGrantApprovalsEnabled(true);
        $grant->update(['enabled' => false]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This city grant is currently disabled.');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        Notification::assertNothingSent();
    }

    public function test_approving_rechecks_the_tier_requirements(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(6, ['requirements' => [
            'group' => 'all',
            'rules' => [[
                'field' => 'num_cities',
                'operator' => 'gte',
                'value' => 30,
                'message' => '',
            ]],
        ]]);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_staff_cannot_decide_their_own_request_without_the_bypass_permission(): void
    {
        [$staff, $nation, $account] = $this->createMemberWithAccount(777050, admin: true);
        $staff = $this->grantPermissions($staff, ['manage-city-grants']);
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve your own city grant request.');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/deny")
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        $staff = $this->grantPermissions($staff, ['bypass-self-restrictions']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_an_approval_that_ends_in_a_denial_is_reported_as_not_approved(): void
    {
        [, $nation] = $this->createMemberWithAccount();
        [, , $foreignAccount] = $this->createMemberWithAccount(777002);
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $foreignAccount, 6);
        $staff = $this->createStaff(['manage-city-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/approve", [], $this->idempotencyHeaders())
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_approved')
            ->assertJsonPath('status', 'denied');

        $this->assertSame(0.0, (float) $foreignAccount->fresh()->money);
    }

    public function test_staff_can_deny_a_pending_request_once(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->createCityGrant(6);
        $request = $this->createCityGrantRequest($nation, $account, 6);
        $staff = $this->createStaff(['manage-city-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertNull($request->fresh()->pending_key);
        $this->assertNotNull($request->fresh()->denied_at);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'city_grant_denied', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/city-grant-requests/{$request->id}/deny")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'not_pending');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/city-grant-requests/999999/deny')
            ->assertNotFound();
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCityGrantRequest(Nation $nation, Account $account, int $cityNumber, array $overrides = []): CityGrantRequest
    {
        return CityGrantRequest::query()->create([
            'city_number' => $cityNumber,
            'grant_amount' => 320000,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'pending',
            'pending_key' => 1,
            ...$overrides,
        ]);
    }
}
