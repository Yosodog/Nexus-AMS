<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Models\AutoWithdrawSetting;
use App\Services\Settings\FinancePolicySettings;

class AutoWithdrawEndpointsTest extends AccountsApiTestCase
{
    private const RESOURCES_WITHOUT_MONEY = [
        'coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        app(FinancePolicySettings::class)->setAutoWithdrawEnabled(true);
    }

    public function test_a_member_reads_their_settings_with_defaults_for_unset_resources(): void
    {
        [$user, $account] = $this->createMember(930001);
        AutoWithdrawSetting::query()->create([
            'nation_id' => 930001,
            'account_id' => $account->id,
            'resource' => 'food',
            'threshold' => 5000,
            'withdraw_amount' => 2500,
            'enabled' => true,
        ]);

        $response = $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/accounts/auto-withdraw')
            ->assertOk()
            ->assertJsonPath('data.feature_enabled', true)
            ->assertJsonPath('data.settings.food', [
                'enabled' => true,
                'account_id' => $account->id,
                'account_name' => 'Primary',
                'threshold' => 5000,
                'withdraw_amount' => 2500,
                'last_withdraw_at' => null,
            ])
            ->assertJsonPath('data.settings.coal', [
                'enabled' => false,
                'account_id' => null,
                'account_name' => null,
                'threshold' => 0,
                'withdraw_amount' => 0,
                'last_withdraw_at' => null,
            ]);

        $this->assertSame(self::RESOURCES_WITHOUT_MONEY, array_keys($response->json('data.settings')));
    }

    public function test_a_member_replaces_their_settings(): void
    {
        [$user, $account] = $this->createMember(930002);
        $reserve = $this->createAccount(930002, 'Reserve');
        $settings = $this->settingsPayload($account->id);
        $settings['steel'] = ['account_id' => $reserve->id, 'threshold' => 1000, 'withdraw_amount' => 400, 'enabled' => true];

        $this->withApiToken($user, ['accounts:write'])
            ->putJson('/api/v1/accounts/auto-withdraw', ['settings' => $settings])
            ->assertOk()
            ->assertJsonPath('data.settings.steel.enabled', true)
            ->assertJsonPath('data.settings.steel.account_id', $reserve->id)
            ->assertJsonPath('data.settings.steel.account_name', 'Reserve')
            ->assertJsonPath('data.settings.steel.threshold', 1000)
            ->assertJsonPath('data.settings.steel.withdraw_amount', 400)
            ->assertJsonPath('data.settings.coal.enabled', false)
            ->assertJsonPath('data.settings.coal.account_id', $account->id);

        $this->assertSame(11, AutoWithdrawSetting::query()->where('nation_id', 930002)->count());
        $this->assertDatabaseHas('auto_withdraw_settings', [
            'nation_id' => 930002,
            'resource' => 'steel',
            'account_id' => $reserve->id,
            'threshold' => 1000,
            'withdraw_amount' => 400,
            'enabled' => 1,
        ]);
    }

    public function test_settings_may_only_point_at_the_callers_own_accounts(): void
    {
        [$user, $account] = $this->createMember(930003);
        [, $foreign] = $this->createMember(930004);
        $settings = $this->settingsPayload($account->id);
        $settings['food']['account_id'] = $foreign->id;

        $this->withApiToken($user, ['accounts:write'])
            ->putJson('/api/v1/accounts/auto-withdraw', ['settings' => $settings])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('settings.food.account_id');

        $this->assertSame(0, AutoWithdrawSetting::query()->count());
    }

    public function test_every_resource_is_required_and_amounts_must_be_whole_and_not_negative(): void
    {
        [$user, $account] = $this->createMember(930005);
        $settings = $this->settingsPayload($account->id);
        unset($settings['coal']);
        $settings['oil']['threshold'] = -1;
        $settings['iron']['withdraw_amount'] = 1.5;
        $token = $this->createApiToken($user, ['accounts:write']);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/accounts/auto-withdraw', ['settings' => $settings])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'settings.coal.account_id',
                'settings.coal.threshold',
                'settings.coal.withdraw_amount',
                'settings.oil.threshold',
                'settings.iron.withdraw_amount',
            ]);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/accounts/auto-withdraw', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('settings');

        $this->assertSame(0, AutoWithdrawSetting::query()->count());
    }

    public function test_settings_are_read_only_while_administrators_have_the_feature_off(): void
    {
        app(FinancePolicySettings::class)->setAutoWithdrawEnabled(false);
        [$user, $account] = $this->createMember(930006);
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/accounts/auto-withdraw')
            ->assertOk()
            ->assertJsonPath('data.feature_enabled', false);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/accounts/auto-withdraw', ['settings' => $this->settingsPayload($account->id)])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auto_withdraw_disabled');

        $this->assertSame(0, AutoWithdrawSetting::query()->count());
    }

    public function test_scopes_are_enforced(): void
    {
        [$user, $account] = $this->createMember(930007);

        $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/accounts/auto-withdraw')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:read');

        $this->withApiToken($user, ['accounts:read'])
            ->putJson('/api/v1/accounts/auto-withdraw', ['settings' => $this->settingsPayload($account->id)])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:write');

        $this->assertSame(0, AutoWithdrawSetting::query()->count());
    }

    /**
     * @return array<string, array{account_id: int, threshold: int, withdraw_amount: int, enabled: bool}>
     */
    private function settingsPayload(int $accountId): array
    {
        return array_fill_keys(self::RESOURCES_WITHOUT_MONEY, [
            'account_id' => $accountId,
            'threshold' => 0,
            'withdraw_amount' => 0,
            'enabled' => false,
        ]);
    }
}
