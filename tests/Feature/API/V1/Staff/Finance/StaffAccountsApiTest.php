<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Models\Nation;
use App\Models\Offshore;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffAccountsApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useAlliance();
    }

    public function test_every_staff_bank_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(
            'api.v1.staff.accounts.',
            'api.v1.staff.transactions.',
            'api.v1.staff.withdrawals.',
            'api.v1.staff.offshores.',
            'api.v1.staff.manual-disbursements.',
            'api.v1.staff.taxes.',
            'api.v1.staff.finance.',
            'api.v1.staff.payroll.',
            'api.v1.staff.member-transfers.',
        );
    }

    public function test_account_list_returns_alliance_accounts_with_the_exact_shape(): void
    {
        [$owner, $nation, $account] = $this->memberWithAccount(['money' => 1500.5, 'steel' => 20]);
        $outsider = Nation::factory()->create(['id' => 779_900]);
        $this->createAccount($outsider, ['money' => 5]);

        $response = $this->withApiToken($this->staff(['view-accounts']), [self::READ])
            ->getJson('/api/v1/admin/accounts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('meta.alliance_liquidity');

        $this->assertSame([
            'id' => $account->id,
            'name' => 'Primary',
            'nation_id' => $nation->id,
            'frozen' => false,
            'balances' => [
                'money' => 1500.5,
                'coal' => 0,
                'oil' => 0,
                'uranium' => 0,
                'iron' => 0,
                'bauxite' => 0,
                'lead' => 0,
                'gasoline' => 0,
                'munitions' => 0,
                'steel' => 20,
                'aluminum' => 0,
                'food' => 0,
            ],
            'nation' => [
                'id' => $nation->id,
                'nation_name' => $nation->nation_name,
                'leader_name' => $nation->leader_name,
                'alliance_id' => self::ALLIANCE_ID,
            ],
            'owner' => ['id' => $owner->id, 'name' => $owner->name],
            'created_at' => $account->created_at->toIso8601String(),
            'updated_at' => $account->updated_at->toIso8601String(),
        ], $response->json('data.0'));
    }

    public function test_account_list_is_open_to_account_managers_as_on_the_dashboard(): void
    {
        $this->memberWithAccount();

        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->getJson('/api/v1/admin/accounts')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_account_viewer_never_fetches_or_sees_alliance_liquidity(): void
    {
        $mainBank = Mockery::mock(MainBankService::class);
        $mainBank->shouldNotReceive('getCachedSnapshot');
        $this->app->instance(MainBankService::class, $mainBank);

        $offshores = Mockery::mock(OffshoreService::class);
        $offshores->shouldNotReceive('all');
        $offshores->shouldNotReceive('getCachedSnapshot');
        $this->app->instance(OffshoreService::class, $offshores);

        $this->withApiToken($this->staff(['view-accounts']), [self::READ])
            ->getJson('/api/v1/admin/accounts')
            ->assertOk()
            ->assertJsonMissingPath('meta.alliance_liquidity');
    }

    public function test_offshore_or_financial_report_viewers_get_alliance_liquidity(): void
    {
        $offshore = new Offshore;
        $offshore->forceFill(['id' => 91, 'name' => 'Vault']);

        $mainBank = Mockery::mock(MainBankService::class);
        $mainBank->shouldReceive('getCachedSnapshot')->twice()->andReturn([
            'balances' => ['money' => 87_654_321],
            'cached_at' => now(),
        ]);
        $this->app->instance(MainBankService::class, $mainBank);

        $offshores = Mockery::mock(OffshoreService::class);
        $offshores->shouldReceive('all')->twice()->andReturn(collect([$offshore]));
        $offshores->shouldReceive('getCachedSnapshot')->twice()->with($offshore)->andReturn([
            'balances' => ['money' => 12_345_678],
            'cached_at' => now(),
        ]);
        $this->app->instance(OffshoreService::class, $offshores);

        foreach (['view-offshores', 'view-financial-reports'] as $permission) {
            $this->withApiToken($this->staff(['view-accounts', $permission]), [self::READ])
                ->getJson('/api/v1/admin/accounts')
                ->assertOk()
                ->assertJsonPath('meta.alliance_liquidity.main_bank.balances.money', 87_654_321)
                ->assertJsonPath('meta.alliance_liquidity.offshores.0.id', 91)
                ->assertJsonPath('meta.alliance_liquidity.offshores.0.name', 'Vault')
                ->assertJsonPath('meta.alliance_liquidity.offshores.0.balances.money', 12_345_678);
        }
    }

    public function test_account_detail_lists_stuck_withdrawals_and_needs_the_view_permission(): void
    {
        [, , $account] = $this->memberWithAccount(['money' => 50]);
        $stuck = $this->createWithdrawal($account, ['money' => 75]);

        $this->withApiToken($this->staff(['view-accounts']), [self::READ])
            ->getJson("/api/v1/admin/accounts/{$account->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $account->id)
            ->assertJsonPath('data.balances.money', 50)
            ->assertJsonPath('data.owner.id', $account->user->id)
            ->assertJsonCount(1, 'data.stuck_withdrawals')
            ->assertJsonPath('data.stuck_withdrawals.0.id', $stuck->id)
            ->assertJsonPath('data.stuck_withdrawals.0.state', 'queued')
            ->assertJsonPath('data.stuck_withdrawals.0.resources.money', 75);

        // The dashboard is open to account managers, the single account page is not.
        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->getJson("/api/v1/admin/accounts/{$account->id}")
            ->assertForbidden();

        $this->withApiToken($this->staff(['view-accounts']), [self::READ])
            ->getJson('/api/v1/admin/accounts/999999')
            ->assertNotFound();
    }

    public function test_account_transactions_and_adjustments_are_paginated(): void
    {
        [, , $account] = $this->memberWithAccount(['money' => 500]);
        $first = $this->createWithdrawal($account, ['money' => 10]);
        $first->is_pending = false;
        $first->sent_at = now();
        $first->save();
        $second = $this->createWithdrawal($account, ['money' => 20]);
        $viewer = $this->staff(['view-accounts']);

        $this->withApiToken($viewer, [self::READ])
            ->getJson("/api/v1/admin/accounts/{$account->id}/transactions?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonStructure(['data' => [[
                'id', 'type', 'state', 'nation_id', 'nation', 'from_account_id', 'from_account', 'to_account_id',
                'to_account', 'resources', 'note', 'is_pending', 'requires_admin_approval', 'pending_reason',
                'approved_at', 'denied_at', 'refunded_at', 'sent_at', 'requires_reconciliation', 'payroll_grade',
                'created_at',
            ]]]);

        $this->withApiToken($viewer, [self::READ])
            ->getJson("/api/v1/admin/accounts/{$account->id}/adjustments")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertNotSame($first->id, $second->id);
    }

    public function test_decision_and_bank_send_details_are_only_shown_to_account_managers(): void
    {
        [, , $account] = $this->memberWithAccount();
        $approver = $this->staff([]);
        $withdrawal = $this->createWithdrawal($account, ['money' => 10]);
        $withdrawal->forceFill([
            'is_pending' => false,
            'approved_at' => now(),
            'approved_by' => $approver->id,
            'denied_at' => now(),
            'denied_by' => $approver->id,
            'denial_reason' => 'Suspected multi account',
            'bank_record_id' => 876543,
            'bank_attempt_status' => 'reconciled_sent',
            'bank_attempt_count' => 2,
            'bank_attempted_at' => now(),
            'bank_correlation_id' => 'NXS-WD-SECRET',
        ])->save();
        $managerOnly = ['approved_by', 'denied_by', 'denial_reason', 'bank_record_id', 'bank_attempt', 'legacy_refund_credit_status_required'];
        $uri = "/api/v1/admin/accounts/{$account->id}/transactions";

        $viewerResponse = $this->withApiToken($this->staff(['view-accounts', 'view-offshores', 'view-financial-reports']), [self::READ])
            ->getJson($uri)
            ->assertOk()
            ->assertJsonPath('data.0.id', $withdrawal->id)
            ->assertJsonPath('data.0.state', 'denied')
            ->assertJsonPath('data.0.resources.money', 10);

        $this->assertSame([], array_values(array_intersect($managerOnly, array_keys($viewerResponse->json('data.0')))));
        $this->assertStringNotContainsString('Suspected multi account', $viewerResponse->getContent());
        $this->assertStringNotContainsString('NXS-WD-SECRET', $viewerResponse->getContent());
        $this->assertStringNotContainsString('876543', $viewerResponse->getContent());

        $this->withApiToken($this->staff(['view-accounts', 'manage-accounts']), [self::READ])
            ->getJson($uri)
            ->assertOk()
            ->assertJsonPath('data.0.approved_by', $approver->id)
            ->assertJsonPath('data.0.denied_by', $approver->id)
            ->assertJsonPath('data.0.denial_reason', 'Suspected multi account')
            ->assertJsonPath('data.0.bank_record_id', 876543)
            ->assertJsonPath('data.0.bank_attempt.status', 'reconciled_sent')
            ->assertJsonPath('data.0.bank_attempt.count', 2)
            ->assertJsonPath('data.0.bank_attempt.correlation_id', 'NXS-WD-SECRET')
            ->assertJsonPath('data.0.legacy_refund_credit_status_required', false);

        $stuck = $this->createWithdrawal($this->memberWithAccount()[2]);
        $stuck->forceFill(['bank_correlation_id' => 'NXS-WD-STUCK', 'bank_attempt_count' => 1])->save();

        $detail = $this->withApiToken($this->staff(['view-accounts']), [self::READ])
            ->getJson("/api/v1/admin/accounts/{$stuck->from_account_id}")
            ->assertOk()
            ->assertJsonPath('data.stuck_withdrawals.0.id', $stuck->id);

        $this->assertSame([], array_values(array_intersect($managerOnly, array_keys($detail->json('data.stuck_withdrawals.0')))));
        $this->assertStringNotContainsString('NXS-WD-STUCK', $detail->getContent());
    }

    public function test_freeze_and_unfreeze_change_the_account_and_write_the_same_audit_entry_as_the_website(): void
    {
        [, $nation, $account] = $this->memberWithAccount();
        $manager = $this->staff(['manage-accounts']);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/accounts/{$account->id}/freeze")
            ->assertOk()
            ->assertJsonPath('data.changed', true)
            ->assertJsonPath('data.account.frozen', true);

        $this->assertTrue((bool) $account->fresh()->frozen);
        $this->assertDatabaseHas('audit_logs', [
            'category' => 'finance',
            'action' => 'account_frozen',
            'actor_id' => $manager->id,
            'subject_id' => (string) $account->id,
        ]);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/accounts/{$account->id}/unfreeze")
            ->assertOk()
            ->assertJsonPath('data.account.frozen', false);

        $this->assertFalse((bool) $account->fresh()->frozen);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_unfrozen', 'actor_id' => $manager->id]);
        $this->assertSame($nation->id, $account->fresh()->nation_id);
    }

    public function test_freezing_needs_the_write_scope_and_the_manage_permission(): void
    {
        [, , $account] = $this->memberWithAccount();

        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->postJson("/api/v1/admin/accounts/{$account->id}/freeze")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->withApiToken($this->staff(['view-accounts']), [self::WRITE])
            ->postJson("/api/v1/admin/accounts/{$account->id}/freeze")
            ->assertForbidden();

        $this->assertFalse((bool) $account->fresh()->frozen);
    }

    public function test_reading_accounts_needs_the_read_scope_a_permission_and_an_administrator(): void
    {
        [$member, , $account] = $this->memberWithAccount();

        foreach (['/api/v1/admin/accounts', "/api/v1/admin/accounts/{$account->id}", "/api/v1/admin/accounts/{$account->id}/transactions"] as $uri) {
            $this->withApiToken($this->staff(['view-accounts']), [self::WRITE])
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', self::READ);

            $this->withApiToken($this->staff([]), [self::READ])->getJson($uri)->assertForbidden();
            $this->withApiToken($member, [self::READ])->getJson($uri)->assertForbidden();
        }
    }
}
