<?php

namespace Tests\Feature\API\V1\Member;

use App\Enums\AuditPriority;
use App\Enums\AuditTargetType;
use App\Jobs\RefreshNationBuildRecommendationJob;
use App\Models\AuditResult;
use App\Models\AuditRule;
use App\Models\MarketPriceSnapshot;
use App\Models\Nation;
use App\Models\NationBuildRecommendation;
use App\Models\RadiationSnapshot;
use App\Models\User;
use App\Services\Economy\EconomyRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class AuditApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const ALLIANCE_ID = 777;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
    }

    public function test_the_audit_list_returns_findings_most_urgent_first_with_member_safe_evidence_only(): void
    {
        $user = $this->createMember();
        $low = $this->createFinding($user->nation, AuditPriority::Low, 'Low priority rule');
        $high = $this->createFinding($user->nation, AuditPriority::High, 'High priority rule', ['due_at' => now()->subDay()]);
        $this->createFinding($this->createMember()->nation, AuditPriority::High, 'Someone else');

        $response = $this->withApiToken($user, ['audits:read'])
            ->getJson('/api/v1/audits')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'summary' => ['total', 'high_priority', 'overdue'],
                'findings' => [[
                    'id',
                    'rule' => ['name', 'description', 'priority', 'remediation_guidance', 'revision'],
                    'target_type',
                    'city',
                    'summary',
                    'evidence' => [['scope', 'condition', 'field_label', 'operator_label', 'observed', 'observed_display', 'expected', 'expected_display', 'matched']],
                    'first_detected_at',
                    'last_evaluated_at',
                    'due_at',
                    'overdue',
                    'acknowledged_at',
                    'snoozed',
                    'snoozed_until',
                    'waived',
                    'waived_until',
                    'remediation_note',
                ]],
                'history',
            ]])
            ->assertJsonPath('data.summary', ['total' => 2, 'high_priority' => 1, 'overdue' => 1])
            ->assertJsonPath('data.findings.0.id', $high->id)
            ->assertJsonPath('data.findings.0.overdue', true)
            ->assertJsonPath('data.findings.0.rule.priority', 'high')
            ->assertJsonPath('data.findings.1.id', $low->id)
            ->assertJsonCount(1, 'data.findings.0.evidence')
            ->assertJsonPath('data.findings.0.evidence.0.observed_display', '900 score');

        $body = $response->getContent();
        $this->assertStringNotContainsString('Staff-only evidence', $body);
        $this->assertStringNotContainsString('Internal staff notes', $body);
        $this->assertStringNotContainsString('greater_than', $body);
        $this->assertStringNotContainsString('Someone else', $body);
    }

    public function test_audit_endpoints_need_their_scopes(): void
    {
        $user = $this->createMember();
        $finding = $this->createFinding($user->nation);

        $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/audits')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'audits:read');

        $this->withApiToken($user, ['audits:read'])
            ->postJson("/api/v1/audits/results/{$finding->id}/acknowledge")
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'audits:write');

        $this->withApiToken($user, ['audits:read'])
            ->postJson("/api/v1/audits/results/{$finding->id}/snooze", ['hours' => 4])
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'audits:write');

        $this->withApiToken($user, ['audits:write'])
            ->getJson('/api/v1/build-recommendation')
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'audits:read');

        $this->withApiToken($user, ['audits:read'])
            ->postJson('/api/v1/build-recommendation/regenerate')
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'audits:write');
    }

    public function test_a_member_can_acknowledge_and_snooze_their_own_finding(): void
    {
        $user = $this->createMember();
        $finding = $this->createFinding($user->nation);
        $token = $this->createApiToken($user, ['audits:read', 'audits:write']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/audits/results/{$finding->id}/acknowledge", ['note' => '<b>Working</b> on it.'])
            ->assertOk()
            ->assertJsonPath('data.id', $finding->id)
            ->assertJsonPath('data.remediation_note', 'Working on it.')
            ->assertJsonPath('data.snoozed', false);

        $this->assertNotNull($finding->fresh()->acknowledged_at);
        $this->assertSame($user->id, $finding->fresh()->acknowledged_by_user_id);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/audits/results/{$finding->id}/snooze", ['hours' => 24])
            ->assertOk()
            ->assertJsonPath('data.snoozed', true);

        $this->assertTrue($finding->fresh()->isSnoozed());
        $this->assertDatabaseHas('audit_result_events', [
            'audit_result_id' => $finding->id,
            'event_type' => 'acknowledged',
            'actor_user_id' => $user->id,
        ]);

        $history = $this->withPlainApiToken($token)->getJson('/api/v1/audits')->assertOk()->json('data.history');

        $this->assertEqualsCanonicalizing(['acknowledged', 'snoozed'], array_column($history, 'event_type'));
        $this->assertSame(
            ['id', 'audit_result_id', 'event_type', 'rule', 'city', 'details', 'occurred_at'],
            array_keys($history[0]),
        );
        $this->assertStringNotContainsString('actor_user_id', json_encode($history, JSON_THROW_ON_ERROR));
    }

    public function test_another_members_finding_looks_like_it_does_not_exist(): void
    {
        $user = $this->createMember();
        $otherFinding = $this->createFinding($this->createMember()->nation);
        $token = $this->createApiToken($user, ['audits:write']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/audits/results/{$otherFinding->id}/acknowledge", ['note' => 'Mine now'])
            ->assertNotFound();
        $this->withPlainApiToken($token)
            ->postJson("/api/v1/audits/results/{$otherFinding->id}/snooze", ['hours' => 4])
            ->assertNotFound();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/audits/results/999999/acknowledge')
            ->assertNotFound();

        $this->assertNull($otherFinding->fresh()->acknowledged_at);
        $this->assertNull($otherFinding->fresh()->snoozed_until);
        $this->assertDatabaseCount('audit_result_events', 0);
    }

    public function test_acknowledge_and_snooze_validate_like_the_website(): void
    {
        $user = $this->createMember();
        $finding = $this->createFinding($user->nation);
        $token = $this->createApiToken($user, ['audits:write']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/audits/results/{$finding->id}/acknowledge", ['note' => str_repeat('a', 501)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        foreach ([[], ['hours' => 0], ['hours' => 169], ['hours' => 'soon']] as $payload) {
            $this->withPlainApiToken($token)
                ->postJson("/api/v1/audits/results/{$finding->id}/snooze", $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('hours');
        }

        $this->assertNull($finding->fresh()->snoozed_until);
    }

    public function test_only_current_alliance_members_can_use_audits_and_build_recommendations(): void
    {
        $applicant = $this->createMember(['alliance_position' => 'APPLICANT']);
        $outsider = $this->createMember(['alliance_id' => 999]);
        $finding = $this->createFinding($applicant->nation);

        foreach ([$applicant, $outsider] as $user) {
            $token = $this->createApiToken($user, ['audits:read', 'audits:write']);

            $this->withPlainApiToken($token)->getJson('/api/v1/audits')->assertForbidden();
            $this->withPlainApiToken($token)->getJson('/api/v1/build-recommendation')->assertForbidden();
            $this->withPlainApiToken($token)->postJson('/api/v1/build-recommendation/regenerate')->assertForbidden();
            $this->withPlainApiToken($token)
                ->postJson("/api/v1/audits/results/{$finding->id}/acknowledge")
                ->assertForbidden();
        }

        $this->assertNull($finding->fresh()->acknowledged_at);
    }

    public function test_the_build_recommendation_reports_ready_recalculating_and_not_generated(): void
    {
        $user = $this->createMember();
        $token = $this->createApiToken($user, ['audits:read']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/build-recommendation')
            ->assertOk()
            ->assertExactJson(['data' => ['state' => 'not_generated', 'recommendation' => null]]);

        $recommendation = NationBuildRecommendation::query()->create([
            'nation_id' => $user->nation_id,
            'alliance_id' => self::ALLIANCE_ID,
            'model_version' => EconomyRules::MODEL_VERSION - 1,
            'recommended_build_json' => ['infra_needed' => 2500, 'imp_total' => 50, 'imp_coalpower' => 2],
            'resource_profit_per_day' => [],
            'infra_needed' => 2500,
            'imp_total' => 50,
            'converted_profit_per_day' => 1234567.89,
            'money_profit_per_day' => 1000000,
            'calculation_context' => ['market' => ['stale' => true, 'fallback_resources' => ['food'], 'calculated_at' => '2026-12-01T00:00:00+00:00']],
            'calculated_at' => now(),
        ]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/build-recommendation')
            ->assertOk()
            ->assertExactJson(['data' => ['state' => 'recalculating', 'recommendation' => null]]);

        $recommendation->update(['model_version' => EconomyRules::MODEL_VERSION]);

        $response = $this->withPlainApiToken($token)
            ->getJson('/api/v1/build-recommendation')
            ->assertOk()
            ->assertJsonPath('data.state', 'ready')
            ->assertJsonPath('data.recommendation.build.infra_needed', 2500)
            ->assertJsonPath('data.recommendation.infra_needed', 2500)
            ->assertJsonPath('data.recommendation.converted_profit_per_day', 1234567.89)
            ->assertJsonPath('data.recommendation.market.stale', true)
            ->assertJsonPath('data.recommendation.market.fallback_resources', ['food'])
            ->assertJsonPath('data.recommendation.market.calculated_at', '2026-12-01T00:00:00+00:00');

        $this->assertSame([
            'build',
            'improvements',
            'infra_needed',
            'land_used',
            'improvement_slots_used',
            'improvement_slots_available',
            'cities_below_target',
            'infrastructure_shortfall',
            'converted_profit_per_day',
            'money_profit_per_day',
            'disease',
            'pollution',
            'crime',
            'commerce',
            'population',
            'price_basis',
            'market',
            'calculated_at',
        ], array_keys($response->json('data.recommendation')));
        $this->assertSame(['group', 'items'], array_keys($response->json('data.recommendation.improvements.0')));
    }

    public function test_regeneration_queues_one_job_and_shares_the_websites_rate_limit(): void
    {
        Queue::fake();
        $this->seedCalculationInputs();
        $user = $this->createMember();
        $token = $this->createApiToken($user, ['audits:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/build-recommendation/regenerate')
            ->assertAccepted()
            ->assertExactJson(['data' => ['queued' => true]]);
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/build-recommendation/regenerate')
            ->assertAccepted();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/build-recommendation/regenerate')
            ->assertTooManyRequests();

        Queue::assertPushed(
            RefreshNationBuildRecommendationJob::class,
            fn (RefreshNationBuildRecommendationJob $job): bool => $job->nationId === $user->nation_id
                && $job->marketPriceSnapshotId !== null
                && $job->radiationSnapshotId !== null,
        );
    }

    public function test_regeneration_is_refused_while_calculation_inputs_are_missing(): void
    {
        Queue::fake();
        $user = $this->createMember();

        $this->withApiToken($user, ['audits:write'])
            ->postJson('/api/v1/build-recommendation/regenerate')
            ->assertStatus(503)
            ->assertJsonPath('code', 'build_inputs_unavailable');

        Queue::assertNothingPushed();
    }

    public function test_the_audit_and_build_recommendation_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.audits.', 'api.v1.build-recommendation.');
    }

    /**
     * @param  array<string, mixed>  $nationAttributes
     */
    private function createMember(array $nationAttributes = []): User
    {
        $nation = Nation::factory()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            'treasure_income_modifier' => 0,
            'color_turn_bonus' => 0,
            'economy_context_synced_at' => now(),
            ...$nationAttributes,
        ]);

        return $this->createVerifiedUser(['nation_id' => $nation->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createFinding(
        Nation $nation,
        AuditPriority $priority = AuditPriority::High,
        string $name = 'Military readiness',
        array $attributes = [],
    ): AuditResult {
        $rule = AuditRule::query()->create([
            'name' => $name,
            'description' => 'Restore required readiness.',
            'remediation_guidance' => 'Raise the nation score above the configured threshold.',
            'admin_notes' => 'Internal staff notes.',
            'target_type' => AuditTargetType::Nation,
            'priority' => $priority,
            'definition' => ['field' => 'nation.score', 'operator' => 'greater_than', 'value' => 1000],
            'revision' => 3,
            'enabled' => true,
        ]);

        return AuditResult::query()->create([
            'audit_rule_id' => $rule->id,
            'rule_revision' => 3,
            'target_type' => AuditTargetType::Nation,
            'target_key' => 'nation:'.$nation->id,
            'nation_id' => $nation->id,
            'details' => [
                'rule_revision' => 3,
                'summary' => 'Alert when score is below 1,000 score.',
                'evidence' => [
                    [
                        'scope' => 'criteria',
                        'condition' => 'Score is below 1,000 score',
                        'field_label' => 'Score',
                        'operator_label' => 'is below',
                        'observed' => 900,
                        'observed_display' => '900 score',
                        'expected' => 1000,
                        'expected_display' => '1,000 score',
                        'matched' => true,
                        'member_safe' => true,
                    ],
                    [
                        'scope' => 'criteria',
                        'condition' => 'Staff-only evidence',
                        'observed_display' => 'hidden',
                        'matched' => true,
                        'member_safe' => false,
                    ],
                ],
            ],
            'first_detected_at' => now()->subDays(3),
            'last_evaluated_at' => now(),
            ...$attributes,
        ]);
    }

    private function seedCalculationInputs(): void
    {
        $marketSnapshot = MarketPriceSnapshot::query()->create([
            'basis' => 'test prices',
            'window_started_at' => now()->subDays(7),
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
            'game_date' => '2126-09-21',
            'global' => 0,
            'north_america' => 0,
            'south_america' => 0,
            'europe' => 0,
            'africa' => 0,
            'asia' => 0,
            'australia' => 0,
            'antarctica' => 0,
        ]);
    }
}
