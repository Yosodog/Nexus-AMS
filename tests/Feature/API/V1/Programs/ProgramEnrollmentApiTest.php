<?php

namespace Tests\Feature\API\V1\Programs;

use App\Http\Middleware\BlockWhenPWDown;
use App\Jobs\AssignTaxBracket;
use App\Jobs\FinalizeDirectDepositDisenrollment;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositLog;
use App\Models\DirectDepositTaxBracket;
use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use App\Models\MMRAssistantPurchase;
use App\Models\MMRConfig;
use App\Models\MMRSetting;
use App\Models\Nation;
use App\Models\TradePrice;
use App\Services\PWHelperService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Queue;

class ProgramEnrollmentApiTest extends ProgramApiTestCase
{
    private const DIRECT_DEPOSIT_TAX_ID = 555;

    private const DIRECT_DEPOSIT_FALLBACK_TAX_ID = 556;

    private const GROWTH_CIRCLES_TAX_ID = 601;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pw.alliance_id' => self::ALLIANCE_ID,
            'services.pw.api_key' => 'primary-api-key',
            'services.pw.mutation_key' => 'primary-mutation-key',
        ]);
        Alliance::factory()->create(['id' => self::ALLIANCE_ID]);
        SettingService::setDirectDepositId(self::DIRECT_DEPOSIT_TAX_ID);
        SettingService::setDirectDepositFallbackId(self::DIRECT_DEPOSIT_FALLBACK_TAX_ID);
        SettingService::setGrowthCirclesTaxId(self::GROWTH_CIRCLES_TAX_ID);
        SettingService::setMMRAssistantEnabled(true);
    }

    public function test_direct_deposit_status_shows_enrollment_and_tax_bracket(): void
    {
        [$user, $nation, $account] = $this->createMember(['num_cities' => 5]);
        DirectDepositTaxBracket::query()->create(['city_number' => 0, 'money' => 100, 'food' => 50]);
        $token = $this->createApiToken($user, ['programs:read']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/direct-deposit')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.unavailable_reason', null)
            ->assertJsonPath('data.enrolled', false)
            ->assertJsonPath('data.disenrollment_pending', false)
            ->assertJsonPath('data.growth_circles_enrolled', false)
            ->assertJsonPath('data.enrollment', null)
            ->assertJsonPath('data.tax_bracket.city_number', 0)
            ->assertJsonPath('data.tax_bracket.rates.money', 100)
            ->assertJsonPath('data.tax_bracket.rates.food', 50);

        $this->enrollInDirectDeposit($nation, $account);

        $response = $this->withPlainApiToken($token)
            ->getJson('/api/v1/direct-deposit')
            ->assertOk()
            ->assertJsonPath('data.enrolled', true)
            ->assertJsonPath('data.enrollment.account.id', $account->id)
            ->assertJsonPath('data.enrollment.account.name', 'Primary')
            ->assertJsonPath('data.enrollment.disenrollment_requested_at', null);

        $this->assertSame([
            'available', 'unavailable_reason', 'enrolled', 'disenrollment_pending',
            'growth_circles_enrolled', 'enrollment', 'tax_bracket',
        ], array_keys($response->json('data')));
        $this->assertStringNotContainsString('tax_id', $response->getContent());
    }

    public function test_a_member_can_enroll_in_direct_deposit(): void
    {
        [$user, $nation, $account] = $this->createMember(['tax_id' => 12]);

        $this->withApiToken($user, ['programs:write'])
            ->postJson('/api/v1/direct-deposit/enrollment', ['account_id' => $account->id])
            ->assertCreated()
            ->assertJsonPath('data.enrolled', true)
            ->assertJsonPath('data.enrollment.account.id', $account->id);

        $this->assertDatabaseHas('direct_deposit_enrollments', [
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'direct_deposit_tax_id' => self::DIRECT_DEPOSIT_TAX_ID,
            'previous_tax_id' => 12,
        ]);
        Queue::assertPushed(AssignTaxBracket::class, 1);
    }

    public function test_direct_deposit_enrollment_is_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember();
        $frozen = $this->createAccount($nation, ['name' => 'Frozen', 'frozen' => true]);
        $token = $this->createApiToken($user, ['programs:write']);

        foreach ([$otherAccount->id, $frozen->id, 999999, null] as $accountId) {
            $this->withPlainApiToken($token)
                ->postJson('/api/v1/direct-deposit/enrollment', ['account_id' => $accountId])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('account_id');
        }

        GrowthCircleEnrollment::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 12,
            'enrolled_at' => now(),
        ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/direct-deposit/enrollment', ['account_id' => $account->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'You are currently enrolled in Growth Circles. Contact an admin to disenroll before joining DirectDeposit.');

        GrowthCircleEnrollment::query()->delete();
        SettingService::setDirectDepositId(0);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/direct-deposit/enrollment', ['account_id' => $account->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'Direct Deposit tax IDs are incomplete.');

        $this->withApiToken($user, ['programs:read'])
            ->getJson('/api/v1/direct-deposit')
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.unavailable_reason', 'Direct Deposit tax IDs are incomplete.');

        $this->assertSame(0, DirectDepositEnrollment::query()->count());
        Queue::assertNotPushed(AssignTaxBracket::class);
    }

    public function test_a_member_can_leave_direct_deposit_and_leaving_twice_changes_nothing(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $this->enrollInDirectDeposit($nation, $account);
        $token = $this->createApiToken($user, ['programs:write']);

        $this->withPlainApiToken($token)
            ->deleteJson('/api/v1/direct-deposit/enrollment')
            ->assertOk()
            ->assertJsonPath('meta.disenrollment_queued', true)
            ->assertJsonPath('data.disenrollment_pending', true)
            ->assertJsonPath('data.enrolled', true);

        $this->assertNotNull(DirectDepositEnrollment::query()->where('nation_id', $nation->id)->value('disenrollment_requested_at'));
        Queue::assertPushed(FinalizeDirectDepositDisenrollment::class, 1);

        $this->withPlainApiToken($token)
            ->deleteJson('/api/v1/direct-deposit/enrollment')
            ->assertOk()
            ->assertJsonPath('meta.disenrollment_queued', false);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/direct-deposit/enrollment', ['account_id' => $account->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Your Direct Deposit disenrollment is still pending.');

        Queue::assertPushed(FinalizeDirectDepositDisenrollment::class, 1);
    }

    public function test_leaving_direct_deposit_when_not_enrolled_is_reported_not_an_error(): void
    {
        [$user] = $this->createMember();

        $this->withApiToken($user, ['programs:write'])
            ->deleteJson('/api/v1/direct-deposit/enrollment')
            ->assertOk()
            ->assertJsonPath('meta.disenrollment_queued', false)
            ->assertJsonPath('meta.message', 'You are not enrolled in Direct Deposit.')
            ->assertJsonPath('data.enrolled', false);

        Queue::assertNotPushed(FinalizeDirectDepositDisenrollment::class);
    }

    public function test_growth_circles_status_shows_eligibility_and_recent_distributions(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, $otherNation, $otherAccount] = $this->createMember();
        $token = $this->createApiToken($user, ['programs:read']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/growth-circles')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.enrolled', false)
            ->assertJsonPath('data.paused', false)
            ->assertJsonPath('data.eligibility.eligible', true)
            ->assertJsonPath('data.eligibility.reason', null)
            ->assertJsonPath('data.enrollment', null)
            ->assertJsonPath('data.recent_distributions', []);

        $enrollment = $this->enrollInGrowthCircles($nation, $account);
        $otherEnrollment = $this->enrollInGrowthCircles($otherNation, $otherAccount);
        GrowthCircleDistribution::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'enrollment_id' => $enrollment->id,
            'food' => 1500,
            'uranium' => 12.5,
            'cycle_date' => '2026-12-16',
        ]);
        GrowthCircleDistribution::query()->create([
            'nation_id' => $otherNation->id,
            'account_id' => $otherAccount->id,
            'enrollment_id' => $otherEnrollment->id,
            'food' => 9999,
            'cycle_date' => '2026-12-16',
        ]);

        $response = $this->withPlainApiToken($token)
            ->getJson('/api/v1/growth-circles')
            ->assertOk()
            ->assertJsonPath('data.enrolled', true)
            ->assertJsonPath('data.enrollment.account.id', $account->id)
            ->assertJsonCount(1, 'data.recent_distributions')
            ->assertJsonPath('data.recent_distributions.0.cycle_date', '2026-12-16')
            ->assertJsonPath('data.recent_distributions.0.resources.food', 1500)
            ->assertJsonPath('data.recent_distributions.0.resources.uranium', 12.5);

        $this->assertSame([
            'configured', 'enrolled', 'paused', 'eligibility', 'direct_deposit_enrolled', 'enrollment', 'recent_distributions',
        ], array_keys($response->json('data')));
    }

    public function test_a_member_can_enroll_in_growth_circles_and_is_moved_off_direct_deposit(): void
    {
        [$user, $nation, $account] = $this->createMember(['tax_id' => 12]);
        $this->enrollInDirectDeposit($nation, $account, previousTaxId: 34);

        $this->withApiToken($user, ['programs:write'])
            ->postJson('/api/v1/growth-circles/enrollment', ['account_id' => $account->id])
            ->assertCreated()
            ->assertJsonPath('data.enrolled', true)
            ->assertJsonPath('data.direct_deposit_enrolled', false)
            ->assertJsonPath('data.enrollment.account.id', $account->id);

        $this->assertDatabaseHas('growth_circle_enrollments', [
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 34,
        ]);
        $this->assertSame(0, DirectDepositEnrollment::query()->count());
        Queue::assertPushed(AssignTaxBracket::class, 1);
    }

    public function test_growth_circles_enrollment_is_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, , $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember();
        [$beige, , $beigeAccount] = $this->createMember(['color' => 'beige']);
        [$applicant, , $applicantAccount] = $this->createMember(['alliance_position' => 'APPLICANT', 'alliance_position_id' => 1]);

        $this->withApiToken($user, ['programs:write'])
            ->postJson('/api/v1/growth-circles/enrollment', ['account_id' => $otherAccount->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('account_id');

        $this->withApiToken($beige, ['programs:write'])
            ->postJson('/api/v1/growth-circles/enrollment', ['account_id' => $beigeAccount->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'Not available while in beige.');

        $this->withApiToken($applicant, ['programs:write'])
            ->postJson('/api/v1/growth-circles/enrollment', ['account_id' => $applicantAccount->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Applicants are not eligible for Growth Circles.');

        SettingService::setGrowthCirclesTaxId(0);

        $this->withApiToken($user, ['programs:write'])
            ->postJson('/api/v1/growth-circles/enrollment', ['account_id' => $account->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Growth Circles is not configured. Contact an admin.');

        $this->withApiToken($user, ['programs:read'])
            ->getJson('/api/v1/growth-circles')
            ->assertOk()
            ->assertJsonPath('data.configured', false);

        $this->assertSame(0, GrowthCircleEnrollment::query()->count());
        Queue::assertNotPushed(AssignTaxBracket::class);
    }

    public function test_mmr_assistant_status_shows_preferences_prices_and_recent_purchases(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember();
        $this->seedTradePrices(100);
        MMRSetting::query()->create(['resource' => 'coal', 'enabled' => true, 'surcharge_pct' => 10]);
        MMRSetting::query()->create(['resource' => 'food', 'enabled' => false, 'surcharge_pct' => 0]);
        DirectDepositLog::query()->create(['nation_id' => $nation->id, 'account_id' => $account->id, 'bank_record_id' => 1, 'money' => 250000]);
        $purchase = MMRAssistantPurchase::query()->create([
            'account_id' => $account->id,
            'total_spent' => 1100,
            'allocation_mode' => MMRAssistantPurchase::ALLOCATION_MODE_MANUAL,
            'coal' => 10,
            'coal_ppu' => 110,
        ]);
        MMRAssistantPurchase::query()->create([
            'account_id' => $otherAccount->id,
            'total_spent' => 999,
            'allocation_mode' => MMRAssistantPurchase::ALLOCATION_MODE_MANUAL,
            'oil' => 9,
            'oil_ppu' => 111,
        ]);
        $token = $this->createApiToken($user, ['programs:read']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/mmr-assistant')
            ->assertOk()
            ->assertJsonPath('data.program_enabled', true)
            ->assertJsonPath('data.preferences', null)
            ->assertJsonPath('data.automatic_plan', null);

        MMRConfig::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'enabled' => true,
            'auto_cover_resource_deficits' => false,
            'coal_pct' => 25,
        ]);

        $response = $this->withPlainApiToken($token)
            ->getJson('/api/v1/mmr-assistant')
            ->assertOk()
            ->assertJsonPath('data.preferences.enabled', true)
            ->assertJsonPath('data.preferences.auto_cover_resource_deficits', false)
            ->assertJsonPath('data.preferences.account.id', $account->id)
            ->assertJsonPath('data.preferences.allocations.coal', 25)
            ->assertJsonPath('data.preferences.allocations.oil', 0)
            ->assertJsonPath('data.latest_after_tax_income', 250000)
            ->assertJsonPath('data.automatic_plan.status', 'projection_unavailable')
            ->assertJsonCount(1, 'data.recent_purchases')
            ->assertJsonPath('data.recent_purchases.0.id', $purchase->id)
            ->assertJsonPath('data.recent_purchases.0.total_spent', 1100)
            ->assertJsonPath('data.recent_purchases.0.resources.coal.quantity', 10)
            ->assertJsonPath('data.recent_purchases.0.resources.coal.price', 110);

        $coal = collect($response->json('data.resources'))->firstWhere('resource', 'coal');
        $food = collect($response->json('data.resources'))->firstWhere('resource', 'food');

        $this->assertSame(['resource' => 'coal', 'purchasable' => true, 'surcharge_percent' => 10, 'price' => 110], $coal);
        $this->assertFalse($food['purchasable']);
        $this->assertCount(count(PWHelperService::resources(false)), $response->json('data.resources'));
        $this->assertSame([
            'program_enabled', 'preferences', 'resources', 'latest_after_tax_income', 'automatic_plan', 'recent_purchases',
        ], array_keys($response->json('data')));
    }

    public function test_a_member_can_save_mmr_assistant_preferences_and_omitted_values_are_kept(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $this->seedTradePrices(100);
        $token = $this->createApiToken($user, ['programs:write']);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/mmr-assistant', [
                'enabled' => true,
                'account_id' => $account->id,
                'coal_pct' => 25,
                'oil_pct' => 15,
            ])
            ->assertOk()
            ->assertJsonPath('data.preferences.enabled', true)
            ->assertJsonPath('data.preferences.allocations.coal', 25)
            ->assertJsonPath('data.preferences.allocations.oil', 15);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/mmr-assistant', [
                'auto_cover_resource_deficits' => true,
                'account_id' => $account->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.preferences.enabled', true)
            ->assertJsonPath('data.preferences.auto_cover_resource_deficits', true)
            ->assertJsonPath('data.preferences.allocations.coal', 25);

        $config = MMRConfig::query()->where('nation_id', $nation->id)->sole();

        $this->assertTrue($config->enabled);
        $this->assertTrue($config->auto_cover_resource_deficits);
        $this->assertSame(25.0, $config->coal_pct);
        $this->assertSame(15.0, $config->oil_pct);
    }

    public function test_mmr_assistant_preferences_are_validated_like_the_website_form(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember();
        $frozen = $this->createAccount($nation, ['name' => 'Frozen', 'frozen' => true]);
        $token = $this->createApiToken($user, ['programs:write']);

        foreach ([$otherAccount->id, $frozen->id, null] as $accountId) {
            $this->withPlainApiToken($token)
                ->putJson('/api/v1/mmr-assistant', ['enabled' => true, 'account_id' => $accountId])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('account_id');
        }

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/mmr-assistant', ['account_id' => $account->id, 'coal_pct' => 60, 'oil_pct' => 50])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['allocation_total' => 'Total manual allocation cannot exceed 100%.']);

        $this->withPlainApiToken($token)
            ->putJson('/api/v1/mmr-assistant', ['account_id' => $account->id, 'coal_pct' => 140])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('coal_pct');

        $this->assertSame(0, MMRConfig::query()->count());
    }

    public function test_program_endpoints_need_their_scopes(): void
    {
        [$user, , $account] = $this->createMember();

        foreach (['/api/v1/direct-deposit', '/api/v1/growth-circles', '/api/v1/mmr-assistant'] as $uri) {
            $this->withApiToken($user, ['grants:read'])
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'programs:read');
        }

        $readOnly = $this->createApiToken($user, ['programs:read']);
        $writes = [
            ['POST', '/api/v1/direct-deposit/enrollment'],
            ['DELETE', '/api/v1/direct-deposit/enrollment'],
            ['POST', '/api/v1/growth-circles/enrollment'],
            ['PUT', '/api/v1/mmr-assistant'],
        ];

        foreach ($writes as [$method, $uri]) {
            $this->withPlainApiToken($readOnly)
                ->json($method, $uri, ['account_id' => $account->id, 'enabled' => true])
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'programs:write');
        }

        $this->assertSame(0, DirectDepositEnrollment::query()->count());
        $this->assertSame(0, GrowthCircleEnrollment::query()->count());
        $this->assertSame(0, MMRConfig::query()->count());
    }

    public function test_a_user_whose_nation_is_not_synced_is_refused(): void
    {
        $user = $this->createVerifiedUser(['nation_id' => 999999]);

        foreach (['/api/v1/direct-deposit', '/api/v1/growth-circles', '/api/v1/mmr-assistant'] as $uri) {
            $this->withApiToken($user, ['programs:read'])->getJson($uri)->assertForbidden();
        }
    }

    public function test_enrollment_routes_stop_while_the_game_api_is_down_like_the_website(): void
    {
        $routes = [
            'api.v1.direct-deposit.enrollment.store',
            'api.v1.direct-deposit.enrollment.destroy',
            'api.v1.growth-circles.enrollment.store',
        ];

        foreach ($routes as $routeName) {
            $this->assertContains(BlockWhenPWDown::class, $this->routeMiddleware($routeName), $routeName);
        }
    }

    public function test_program_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.direct-deposit.', 'api.v1.growth-circles.', 'api.v1.mmr-assistant.');
    }

    private function enrollInDirectDeposit(Nation $nation, Account $account, int $previousTaxId = 12): DirectDepositEnrollment
    {
        return DirectDepositEnrollment::query()->create([
            'nation_id' => $nation->id,
            'alliance_id' => self::ALLIANCE_ID,
            'account_id' => $account->id,
            'direct_deposit_tax_id' => self::DIRECT_DEPOSIT_TAX_ID,
            'fallback_tax_id' => self::DIRECT_DEPOSIT_FALLBACK_TAX_ID,
            'previous_tax_id' => $previousTaxId,
            'enrolled_at' => now(),
        ]);
    }

    private function enrollInGrowthCircles(Nation $nation, Account $account): GrowthCircleEnrollment
    {
        return GrowthCircleEnrollment::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 12,
            'enrolled_at' => now(),
        ]);
    }

    private function seedTradePrices(int $price): void
    {
        TradePrice::query()->create([
            'date' => '2026-12-16',
            ...array_fill_keys(PWHelperService::resources(false), $price),
            'credits' => $price,
        ]);
    }
}
