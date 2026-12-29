<?php

namespace Tests\Feature\API\V1\Staff\Oversight;

use App\Jobs\RefreshBuildRecommendationBatchJob;
use App\Jobs\RefreshNationBuildRecommendationJob;
use App\Models\City;
use App\Models\MarketPriceSnapshot;
use App\Models\Nation;
use App\Models\NationBuildRecommendation;
use App\Models\RadiationSnapshot;
use App\Models\User;
use App\Services\Economy\EconomyRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class CityBuildAuditsApiTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::forever('alliances:membership:ids', [777]);
        Queue::fake();
    }

    public function test_the_list_compares_each_members_first_city_with_its_recommendation(): void
    {
        $viewer = $this->admin(['view-audits']);
        $nation = $this->memberNation(['num_cities' => 2]);
        $firstCity = $this->city($nation, ['infrastructure' => 1900, 'land' => 1400, 'powered' => false]);
        $this->city($nation, ['name' => 'Second City', 'nuclear_power' => 1]);
        $recommendation = $this->recommendation($nation);
        $this->memberNation(['nation_name' => 'No Recommendation Yet', 'leader_name' => 'Waiting']);
        $this->memberNation(['nation_name' => 'Unconfirmed Nation', 'alliance_position' => 'NOALLIANCE']);

        $response = $this->withApiToken($viewer, ['staff-oversight:read'])
            ->getJson('/api/v1/admin/audits/city-builds?search=Knights')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.summary', [
                'members' => 1,
                'cities' => 2,
                'matching_cities' => 1,
                'cities_needing_changes' => 1,
                'members_with_mixed_builds' => 1,
                'missing_recommendations' => 0,
            ]);

        $audit = $response->json('data.0');

        $this->assertSame(
            ['id' => $nation->id, 'nation_name' => 'Knights Paradise', 'leader_name' => 'Test Leader', 'num_cities' => 2],
            $audit['nation'],
        );
        $this->assertSame('needs_changes', $audit['status']);
        $this->assertSame('ready', $audit['recommendation_status']);
        $this->assertSame(2, $audit['city_count']);
        $this->assertSame(1, $audit['matching_city_count']);
        $this->assertSame(1, $audit['cities_needing_changes']);
        $this->assertSame(4, $audit['total_changes']);
        $this->assertTrue($audit['has_different_city_builds']);
        $this->assertSame(1, $audit['different_city_build_count']);
        $this->assertEquals([
            'calculated_at' => $recommendation->calculated_at->toIso8601String(),
            'infra_needed' => 2000.0,
            'land_used' => 1500.0,
            'converted_profit_per_day' => 125000.0,
            'build' => ['infra_needed' => 2000, 'imp_total' => 1, 'imp_nuclearpower' => 1],
        ], $audit['recommendation']);
        $this->assertSame(1, $audit['expected_build']['nuclear_power']);
        $this->assertEquals([
            'id' => $firstCity->id,
            'name' => 'Paradise City',
            'infrastructure' => 1900.0,
            'land' => 1400.0,
            'powered' => false,
            'matches' => false,
            'infrastructure_shortfall' => 100.0,
            'land_shortfall' => 100.0,
            'change_count' => 4,
            'differences' => [[
                'field' => 'nuclear_power',
                'label' => 'Nuclear Power',
                'actual' => 0,
                'recommended' => 1,
                'delta' => 1,
            ]],
        ], $audit['first_city']);

        $this->withApiToken($viewer, ['staff-oversight:read'])
            ->getJson('/api/v1/admin/audits/city-builds')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.nation.nation_name', 'No Recommendation Yet')
            ->assertJsonPath('data.1.status', 'missing')
            ->assertJsonPath('data.1.recommendation', null)
            ->assertJsonPath('data.1.expected_build', null)
            ->assertJsonPath('data.1.first_city', null)
            ->assertJsonPath('meta.summary.missing_recommendations', 1);

        $this->withApiToken($viewer, ['staff-oversight:read'])
            ->getJson('/api/v1/admin/audits/city-builds?search[]=x')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }

    public function test_a_manager_queues_one_members_build_recommendation(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $nation = $this->memberNation();
        $marketSnapshot = $this->calculationInputs();

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson("/api/v1/admin/audits/city-builds/{$nation->id}/recommendation")
            ->assertAccepted()
            ->assertExactJson(['data' => [
                'queued' => true,
                'nation_id' => $nation->id,
                'message' => 'Build recommendation queued for Knights Paradise.',
            ]]);

        Queue::assertPushed(
            RefreshNationBuildRecommendationJob::class,
            fn (RefreshNationBuildRecommendationJob $job): bool => $job->nationId === $nation->id
                && $job->marketPriceSnapshotId === $marketSnapshot->id
                && $job->radiationSnapshotId !== null,
        );
    }

    public function test_a_nation_that_is_not_an_eligible_member_cannot_be_queued(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $outsider = $this->memberNation(['alliance_position' => 'NOALLIANCE']);
        $this->calculationInputs();

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson("/api/v1/admin/audits/city-builds/{$outsider->id}/recommendation")
            ->assertNotFound();

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson('/api/v1/admin/audits/city-builds/999999/recommendation')
            ->assertNotFound();

        Queue::assertNotPushed(RefreshNationBuildRecommendationJob::class);
    }

    public function test_queueing_is_refused_while_the_calculation_inputs_are_unavailable(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $nation = $this->memberNation();

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson("/api/v1/admin/audits/city-builds/{$nation->id}/recommendation")
            ->assertStatus(503)
            ->assertJsonPath('code', 'build_inputs_unavailable')
            ->assertJsonPath('message', 'Build calculation inputs are temporarily unavailable. The current recommendation remains active.');

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson('/api/v1/admin/audits/city-builds/recommendations')
            ->assertStatus(503)
            ->assertJsonPath('code', 'build_inputs_unavailable')
            ->assertJsonPath('message', 'Build calculation inputs are temporarily unavailable. Existing recommendations remain active.');

        Queue::assertNothingPushed();
    }

    public function test_a_manager_queues_build_recommendations_for_every_eligible_member(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $first = $this->memberNation();
        $second = $this->memberNation(['nation_name' => 'Second Member']);
        $this->memberNation(['nation_name' => 'Unconfirmed Nation', 'alliance_position' => 'NOALLIANCE']);
        $this->calculationInputs();

        $this->withApiToken($manager, ['staff-oversight:write'])
            ->postJson('/api/v1/admin/audits/city-builds/recommendations')
            ->assertAccepted()
            ->assertExactJson(['data' => [
                'queued' => true,
                'members' => 2,
                'message' => 'Queued build recommendations for 2 members.',
            ]]);

        Queue::assertNotPushed(RefreshNationBuildRecommendationJob::class);
        Queue::assertPushed(
            RefreshBuildRecommendationBatchJob::class,
            fn (RefreshBuildRecommendationBatchJob $job): bool => collect($job->nationIds)->sort()->values()->all()
                === collect([$first->id, $second->id])->sort()->values()->all(),
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function memberNation(array $overrides = []): Nation
    {
        return Nation::factory()->create([
            'alliance_id' => 777,
            'alliance_position' => 'MEMBER',
            'vacation_mode_turns' => 0,
            'nation_name' => 'Knights Paradise',
            'leader_name' => 'Test Leader',
            'num_cities' => 1,
            'treasure_income_modifier' => 0,
            'color_turn_bonus' => 0,
            'economy_context_synced_at' => now(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function city(Nation $nation, array $overrides = []): City
    {
        return City::query()->create([
            ...array_fill_keys(EconomyRules::BUILD_FIELDS, 0),
            'nation_id' => $nation->id,
            'name' => 'Paradise City',
            'date' => now()->toDateString(),
            'infrastructure' => 2000,
            'land' => 1500,
            'powered' => true,
            ...$overrides,
        ]);
    }

    private function recommendation(Nation $nation): NationBuildRecommendation
    {
        return NationBuildRecommendation::query()->create([
            'nation_id' => $nation->id,
            'alliance_id' => $nation->alliance_id,
            'model_version' => EconomyRules::MODEL_VERSION,
            'recommended_build_json' => [
                'infra_needed' => 2000,
                'imp_total' => 1,
                'imp_nuclearpower' => 1,
            ],
            'infra_needed' => 2000,
            'land_used' => 1500,
            'imp_total' => 1,
            'converted_profit_per_day' => 125000,
            'resource_profit_per_day' => [],
            'calculated_at' => now(),
        ]);
    }

    private function calculationInputs(): MarketPriceSnapshot
    {
        $marketSnapshot = MarketPriceSnapshot::query()->create([
            'basis' => 'test prices',
            'window_started_at' => now()->subDay(),
            'window_ended_at' => now(),
            'calculated_at' => now(),
        ]);
        $marketSnapshot->items()->createMany(collect(EconomyRules::TRADE_RESOURCES)
            ->map(fn (string $resource): array => [
                'resource' => $resource,
                'acquisition_price' => 100,
                'liquidation_price' => 90,
            ])->all());
        RadiationSnapshot::query()->create([
            'snapshot_at' => now(),
            'game_date' => now()->addYears(100)->toDateString(),
            'global' => 0,
            'north_america' => 0,
            'south_america' => 0,
            'europe' => 0,
            'africa' => 0,
            'asia' => 0,
            'australia' => 0,
            'antarctica' => 0,
        ]);

        return $marketSnapshot;
    }
}
