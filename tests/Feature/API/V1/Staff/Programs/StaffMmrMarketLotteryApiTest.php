<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Models\LotteryDrawing;
use App\Models\MarketResource;
use App\Models\MarketTransaction;
use App\Models\MMRTier;
use App\Models\Nation;
use App\Models\NationSignIn;
use App\Models\TradePrice;
use App\Services\PWHelperService;
use App\Services\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffMmrMarketLotteryApiTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const WEIGHTS = [
        'money' => 40,
        'steel' => 10,
        'aluminum' => 10,
        'munitions' => 10,
        'gasoline' => 10,
        'uranium' => 10,
        'food' => 10,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_mmr_overview_lists_tiers_weights_and_member_compliance(): void
    {
        [, $nation] = $this->createMemberWithAccount();
        $this->createMemberWithAccount(777002);
        $tier = $this->createTier(5, ['money' => 1000, 'steel' => 100]);
        $this->createTier(0);
        $this->signIn($nation, ['money' => 5000, 'steel' => 250]);
        SettingService::setMMRResourceWeights(self::WEIGHTS);
        $staff = $this->createStaff(['view-mmr']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/mmr')
            ->assertOk()
            ->assertJsonCount(2, 'data.tiers')
            ->assertJsonPath('data.tiers.0.city_count', 0)
            ->assertJsonPath('data.tiers.0.is_fallback', true)
            ->assertJsonPath('data.tiers.1.id', $tier->id)
            ->assertJsonPath('data.tiers.1.city_count', 5)
            ->assertJsonPath('data.tiers.1.money', 1000)
            ->assertJsonPath('data.tiers.1.steel', 100)
            ->assertJsonPath('data.weights.money', 40)
            ->assertJsonCount(1, 'data.members')
            ->assertJsonPath('data.members.0.nation_id', $nation->id)
            ->assertJsonPath('data.members.0.num_cities', 5)
            ->assertJsonPath('data.members.0.tier_city_count', 5)
            ->assertJsonPath('data.members.0.mmr_score', 95)
            ->assertJsonPath('data.members.0.meets_resource_requirements', false)
            ->assertJsonPath('data.members.0.resources.money.required', 5000)
            ->assertJsonPath('data.members.0.resources.money.have', 5000)
            ->assertJsonPath('data.members.0.resources.money.met', true)
            ->assertJsonPath('data.members.0.resources.steel.required', 500)
            ->assertJsonPath('data.members.0.resources.steel.met', false);

        $this->assertSame(
            ['id', 'city_count', 'is_fallback', ...UpdateAllMMRTiersRequest::FIELDS],
            array_keys($response->json('data.tiers.0')),
        );
        $this->assertSame(
            ['nation_id', 'leader_name', 'nation_name', 'num_cities', 'tier_city_count', 'mmr_score', 'meets_unit_requirements', 'meets_resource_requirements', 'resources', 'signed_in_at'],
            array_keys($response->json('data.members.0')),
        );
    }

    public function test_staff_can_create_and_delete_tiers_but_not_the_fallback_tier(): void
    {
        $fallback = $this->createTier(0);
        $staff = $this->createStaff(['manage-mmr']);

        $created = $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/mmr/tiers', ['city_count' => 12])
            ->assertCreated()
            ->assertJsonPath('data.city_count', 12)
            ->assertJsonPath('data.money', 0)
            ->assertJsonPath('data.spies', 0);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/mmr/tiers', ['city_count' => 12])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_count']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/mmr/tiers', ['city_count' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_count']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->deleteJson('/api/v1/admin/mmr/tiers', ['tier_id' => $fallback->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_tier');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->deleteJson('/api/v1/admin/mmr/tiers', ['tier_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_tier');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->deleteJson('/api/v1/admin/mmr/tiers', ['tier_id' => $created->json('data.id')])
            ->assertOk()
            ->assertJsonCount(1, 'data.tiers')
            ->assertJsonPath('data.tiers.0.id', $fallback->id);
    }

    public function test_updating_all_tiers_follows_the_admin_bulk_rules(): void
    {
        $tier = $this->createTier(5, ['spies' => 30]);
        $staff = $this->createStaff(['manage-mmr']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/tiers', [
                'tiers' => [
                    $tier->id => ['money' => 5000, 'steel' => 25],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.tiers.0.money', 5000)
            ->assertJsonPath('data.tiers.0.steel', 25)
            ->assertJsonPath('data.tiers.0.spies', 0);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/tiers', [
                'tiers' => [
                    $tier->id => ['money' => 9000],
                    999999 => ['money' => 9000],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tiers.999999']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/tiers', ['tiers' => [$tier->id => ['money' => -1, 'credits' => 5]]])
            ->assertUnprocessable();

        $this->assertSame(5000, $tier->fresh()->money);
    }

    public function test_weights_must_cover_every_resource_and_total_one_hundred(): void
    {
        $staff = $this->createStaff(['manage-mmr']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/weights', ['weights' => self::WEIGHTS])
            ->assertOk()
            ->assertJsonPath('data.weights.money', 40)
            ->assertJsonPath('data.weights.food', 10);

        $this->assertEquals(self::WEIGHTS, SettingService::getMMRResourceWeights());
        $this->assertDatabaseHas('audit_logs', ['action' => 'mmr_resource_weights_updated', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/weights', ['weights' => [...self::WEIGHTS, 'money' => 50]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['weights']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/weights', ['weights' => ['money' => 100]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['weights.steel']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson('/api/v1/admin/mmr/weights', ['weights' => [...self::WEIGHTS, 'food' => -10]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['weights.food']);

        $this->assertEquals(self::WEIGHTS, SettingService::getMMRResourceWeights());
    }

    public function test_market_overview_lists_resources_prices_and_recent_sales(): void
    {
        [$seller, $nation, $account] = $this->createMemberWithAccount();
        $this->createTradePrice();
        MarketResource::query()->create(['resource' => 'steel', 'is_enabled' => true, 'adjustment_percent' => -10, 'buy_cap_remaining' => 5000]);
        MarketTransaction::query()->create([
            'user_id' => $seller->id,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'resource' => 'steel',
            'amount' => 100,
            'adjustment_percent' => -10,
            'final_price' => 90,
            'money_paid' => 9000,
        ]);
        $staff = $this->createStaff(['view-market']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/market')
            ->assertOk()
            ->assertJsonCount(count(PWHelperService::resources(false)), 'data.resources')
            ->assertJsonPath('data.limits.min_adjustment_percent', MarketResource::MIN_ADJUSTMENT_PERCENT)
            ->assertJsonPath('data.limits.max_adjustment_percent', 100)
            ->assertJsonPath('data.stats_30_days.volume', 100)
            ->assertJsonPath('data.stats_30_days.total_paid', 9000)
            ->assertJsonPath('data.stats_30_days.top_resource', 'steel')
            ->assertJsonCount(1, 'data.recent_transactions')
            ->assertJsonPath('data.recent_transactions.0.resource', 'steel')
            ->assertJsonPath('data.recent_transactions.0.amount', 100)
            ->assertJsonPath('data.recent_transactions.0.final_price', 90)
            ->assertJsonPath('data.recent_transactions.0.money_paid', 9000)
            ->assertJsonPath('data.recent_transactions.0.seller.id', $seller->id)
            ->assertJsonPath('data.recent_transactions.0.nation.id', $nation->id)
            ->assertJsonPath('data.recent_transactions.0.account.name', 'Primary')
            ->assertJsonMissingPath('data.recent_transactions.0.seller.email');

        $steel = collect($response->json('data.resources'))->firstWhere('resource', 'steel');

        $this->assertSame(
            ['id', 'resource', 'is_enabled', 'adjustment_percent', 'buy_cap_remaining', 'base_price', 'final_price'],
            array_keys($steel),
        );
        $this->assertTrue($steel['is_enabled']);
        $this->assertEquals(-10, $steel['adjustment_percent']);
        $this->assertEquals(5000, $steel['buy_cap_remaining']);
        $this->assertEquals(100, $steel['base_price']);
        $this->assertEquals(90, $steel['final_price']);
    }

    public function test_staff_can_toggle_and_update_a_market_resource(): void
    {
        $this->createTradePrice();
        $resource = MarketResource::query()->create(['resource' => 'steel', 'is_enabled' => false, 'adjustment_percent' => 0, 'buy_cap_remaining' => 0]);
        $staff = $this->createStaff(['manage-market']);
        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/market/resources/{$resource->id}/toggle", [], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.id', $resource->id)
            ->assertJsonPath('data.resource', 'steel')
            ->assertJsonPath('data.is_enabled', true);

        $this->assertDatabaseHas('audit_logs', ['action' => 'resource_toggled', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/market/resources/{$resource->id}", [
                'adjustment_percent' => -12.5,
                'buy_cap_remaining' => 25000,
            ], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.adjustment_percent', -12.5)
            ->assertJsonPath('data.buy_cap_remaining', 25000)
            ->assertJsonPath('data.base_price', 100)
            ->assertJsonPath('data.final_price', 87.5);

        $this->assertDatabaseHas('audit_logs', ['action' => 'resource_updated', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/market/resources/{$resource->id}", [
                'adjustment_percent' => -100,
                'buy_cap_remaining' => MarketResource::MAX_BUY_CAP_REMAINING + 1,
            ], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['adjustment_percent', 'buy_cap_remaining']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson('/api/v1/admin/market/resources/999999/toggle', [], $this->idempotencyHeaders())
            ->assertNotFound();

        $this->assertSame('-12.50', $resource->fresh()->adjustment_percent);
    }

    public function test_lottery_overview_shows_the_open_drawing_and_next_drawing_configuration(): void
    {
        CarbonImmutable::setTestNow('2026-07-15 12:00:00 UTC');
        $this->travelTo(CarbonImmutable::parse('2026-07-15 12:00:00 UTC'));
        $drawing = LotteryDrawing::factory()->create([
            'starts_at' => CarbonImmutable::parse('2026-07-12 00:00:00 UTC'),
            'ends_at' => CarbonImmutable::parse('2026-07-19 00:00:00 UTC'),
            'sales_enabled' => true,
            'ticket_price' => 50000,
            'jackpot_basis_points' => 9000,
            'jackpot_contribution_per_ticket' => 45000,
            'max_tickets_per_purchase' => 100,
            'max_tickets_per_nation' => 10000,
            'ticket_count' => 12,
            'jackpot_amount' => 540000,
            'rollover_amount' => 0,
        ]);
        $viewer = $this->createStaff(['view-lottery'], 777098);
        $manager = $this->createStaff(['manage-lottery'], 777097);

        $response = $this->withApiToken($viewer, ['staff-programs:read'])
            ->getJson('/api/v1/admin/lottery')
            ->assertOk()
            ->assertJsonPath('data.current_drawing.id', $drawing->id)
            ->assertJsonPath('data.current_drawing.status', 'open')
            ->assertJsonPath('data.current_drawing.sales_enabled', true)
            ->assertJsonPath('data.current_drawing.ticket_price', 50000)
            ->assertJsonPath('data.current_drawing.ticket_count', 12)
            ->assertJsonPath('data.current_drawing.jackpot_amount', 540000)
            ->assertJsonPath('data.current_drawing.jackpot_percentage', 90)
            ->assertJsonPath('data.current_drawing.max_spend_per_nation', 500000000)
            ->assertJsonPath('data.next_drawing.sales_enabled', SettingService::getLotterySettings()['sales_enabled'])
            ->assertJsonPath('data.next_drawing.max_tickets_per_purchase', SettingService::getLotterySettings()['max_tickets_per_purchase']);

        $this->assertSame(
            ['id', 'status', 'starts_at', 'ends_at', 'sales_enabled', 'ticket_price', 'ticket_count', 'jackpot_amount', 'rollover_amount', 'jackpot_percentage', 'jackpot_contribution_per_ticket', 'max_tickets_per_purchase', 'max_tickets_per_nation', 'max_spend_per_nation'],
            array_keys($response->json('data.current_drawing')),
        );
        $this->assertSame(
            ['sales_enabled', 'ticket_price', 'jackpot_percentage', 'jackpot_contribution_per_ticket', 'max_tickets_per_purchase', 'max_tickets_per_nation', 'max_spend_per_nation'],
            array_keys($response->json('data.next_drawing')),
        );
        $this->assertStringNotContainsString('allocation_seed', $response->getContent());
        $this->assertStringNotContainsString($drawing->allocation_seed, $response->getContent());

        $this->withApiToken($manager, ['staff-programs:read'])
            ->getJson('/api/v1/admin/lottery')
            ->assertOk();
    }

    public function test_lottery_overview_has_no_drawing_when_none_is_open(): void
    {
        $viewer = $this->createStaff(['view-lottery']);

        $this->withApiToken($viewer, ['staff-programs:read'])
            ->getJson('/api/v1/admin/lottery')
            ->assertOk()
            ->assertJsonPath('data.current_drawing', null);
    }

    /**
     * @param  array<string, int>  $overrides
     */
    private function createTier(int $cityCount, array $overrides = []): MMRTier
    {
        return MMRTier::query()->create([
            ...array_fill_keys(UpdateAllMMRTiersRequest::FIELDS, 0),
            ...$overrides,
            'city_count' => $cityCount,
        ]);
    }

    /**
     * @param  array<string, int|float>  $overrides
     */
    private function signIn(Nation $nation, array $overrides): NationSignIn
    {
        $attributes = collect((new NationSignIn)->getFillable())
            ->reject(fn (string $attribute): bool => in_array($attribute, ['mmr_score', 'created_at'], true))
            ->mapWithKeys(fn (string $attribute): array => [$attribute => 0])
            ->all();

        return NationSignIn::query()->create([
            ...$attributes,
            ...$overrides,
            'nation_id' => $nation->id,
            'num_cities' => $nation->num_cities,
            'created_at' => now(),
        ]);
    }

    private function createTradePrice(): void
    {
        TradePrice::query()->create([
            'date' => now()->toDateString(),
            ...array_fill_keys(PWHelperService::resources(false, true), 100),
        ]);
    }
}
