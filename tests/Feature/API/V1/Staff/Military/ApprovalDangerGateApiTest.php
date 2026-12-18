<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Models\Account;
use App\Models\RebuildingRequest;
use App\Models\RebuildingTier;
use App\Models\WarAidRequest;
use App\Services\Settings\ApiAccessSettings;
use App\Services\SettingService;

/**
 * Approving war aid or rebuilding lets the approver choose the amount credited, so both
 * endpoints are dangerous: they need the site setting and the payouts scope on top of the usual checks.
 */
class ApprovalDangerGateApiTest extends StaffMilitaryApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setWarAidEnabled(true);
        SettingService::setRebuildingEnabled(true);
        SettingService::setRebuildingCycleId(3);
    }

    public function test_war_aid_approval_needs_the_site_setting_and_the_payouts_scope(): void
    {
        [$request, $account] = $this->warAidRequest();
        $admin = $this->staff(['manage-war-aid']);
        $uri = "/api/v1/admin/war-aid/{$request->id}/approve";

        $this->assertFalse(app(ApiAccessSettings::class)->dangerousEndpointsEnabled());

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('setting-off'))
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->enableDangerousEndpoints();

        $this->withApiToken($admin, [self::WRITE])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('no-payouts-scope'))
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::PAYOUTS);

        $this->withApiToken($admin, [self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('no-write-scope'))
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->withApiToken($this->staff(['view-war-aid']), [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('no-permission'))
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('allowed'))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.resources.money', 250000);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('allowed'))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['money' => 250000], $this->idempotencyKey('second-approval'))
            ->assertUnprocessable();

        $this->assertSame(250000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_rebuilding_approval_needs_the_site_setting_and_the_payouts_scope(): void
    {
        [$request, $account] = $this->rebuildingRequest();
        $admin = $this->staff(['manage-rebuilding']);
        $uri = "/api/v1/admin/rebuilding/requests/{$request->id}/approve";

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('setting-off'))
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->enableDangerousEndpoints();

        $this->withApiToken($admin, [self::WRITE])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('no-payouts-scope'))
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::PAYOUTS);

        $this->withApiToken($admin, [self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('no-write-scope'))
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->withApiToken($this->staff(['view-rebuilding']), [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('no-permission'))
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('allowed'))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approved_amount', 225000);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('allowed'))
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson($uri, ['approved_amount' => 225000], $this->idempotencyKey('second-approval'))
            ->assertUnprocessable();

        $this->assertSame(225000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_denying_needs_neither_the_site_setting_nor_the_payouts_scope(): void
    {
        [$warAid, $warAidAccount] = $this->warAidRequest();
        [$rebuilding, $rebuildingAccount] = $this->rebuildingRequest();

        $this->assertFalse(app(ApiAccessSettings::class)->dangerousEndpointsEnabled());

        $this->withApiToken($this->staff(['manage-war-aid']), [self::WRITE])
            ->postJson("/api/v1/admin/war-aid/{$warAid->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->withApiToken($this->staff(['manage-rebuilding']), [self::WRITE])
            ->postJson("/api/v1/admin/rebuilding/requests/{$rebuilding->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertSame(0.0, (float) $warAidAccount->fresh()->money);
        $this->assertSame(0.0, (float) $rebuildingAccount->fresh()->money);
    }

    /**
     * @return array{0: WarAidRequest, 1: Account}
     */
    private function warAidRequest(): array
    {
        $nation = $this->memberNation();
        $account = $this->account($nation);

        $request = WarAidRequest::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'note' => 'Support needed',
            'money' => 1000,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        return [$request, $account];
    }

    /**
     * @return array{0: RebuildingRequest, 1: Account}
     */
    private function rebuildingRequest(): array
    {
        $nation = $this->memberNation();
        $account = $this->account($nation);
        $tier = RebuildingTier::query()->create([
            'name' => 'Standard',
            'min_city_count' => 1,
            'max_city_count' => 10,
            'target_infrastructure' => 1700,
            'is_active' => true,
            'requirements' => [],
        ]);

        $request = RebuildingRequest::query()->create([
            'cycle_id' => 3,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'tier_id' => $tier->id,
            'city_count_snapshot' => 5,
            'target_infrastructure_snapshot' => 1700,
            'estimated_amount' => 180000,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        return [$request, $account];
    }
}
