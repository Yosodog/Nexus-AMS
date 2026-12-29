<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Jobs\GenerateSpyAssignmentsJob;
use App\Jobs\SendSpyAssignmentsNotificationJob;
use App\Models\Nation;
use App\Models\NationMilitary;
use App\Models\SpyAssignment;
use App\Models\SpyCampaign;
use App\Models\SpyCampaignAlliance;
use App\Models\SpyRound;
use Illuminate\Support\Facades\Bus;

class SpyCampaignApiTest extends StaffMilitaryApiTestCase
{
    public function test_every_spy_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.spy-campaigns.', 'api.v1.staff.spy-rounds.');
    }

    public function test_index_lists_campaigns_with_counts_and_latest_round_figures(): void
    {
        [$campaign] = $this->campaignWithAssignments();
        $empty = SpyCampaign::query()->create(['name' => 'Empty', 'status' => 'draft', 'created_at' => now()->subDay()]);

        $response = $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson('/api/v1/admin/spy-campaigns')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $campaign->id)
            ->assertJsonPath('data.0.name', 'Operation Nightfall')
            ->assertJsonPath('data.0.description', 'Strip their spies')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.min_success_chance', 60)
            ->assertJsonPath('data.0.alliance_count', 2)
            ->assertJsonPath('data.0.round_count', 2)
            ->assertJsonPath('data.0.assignment_count', 2)
            ->assertJsonPath('data.0.latest_round_average_odds', 70)
            ->assertJsonPath('data.0.high_impact_percent', 50)
            ->assertJsonPath('data.1.id', $empty->id)
            ->assertJsonPath('data.1.assignment_count', 0)
            ->assertJsonPath('data.1.latest_round_average_odds', 0)
            ->assertJsonPath('meta.total', 2);

        $this->assertSame(
            [
                'id', 'name', 'description', 'status', 'min_success_chance', 'created_at', 'updated_at',
                'alliance_count', 'round_count', 'assignment_count', 'latest_round_average_odds', 'high_impact_percent',
            ],
            array_keys($response->json('data.0')),
        );

        $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson('/api/v1/admin/spy-campaigns?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_show_returns_alliances_rounds_and_the_latest_round_breakdown(): void
    {
        [$campaign, $round, $attacker, $defender] = $this->campaignWithAssignments();

        $response = $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson("/api/v1/admin/spy-campaigns/{$campaign->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $campaign->id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonCount(2, 'data.alliances')
            ->assertJsonPath('data.alliances.0.role', 'ally')
            ->assertJsonPath('data.alliances.0.alliance_name', 'Our Bloc')
            ->assertJsonPath('data.alliances.1.role', 'enemy')
            ->assertJsonCount(2, 'data.rounds')
            ->assertJsonPath('data.rounds.0.round_number', 1)
            ->assertJsonPath('data.rounds.0.assignment_count', 0)
            ->assertJsonPath('data.rounds.1.id', $round->id)
            ->assertJsonPath('data.rounds.1.round_number', 2)
            ->assertJsonPath('data.rounds.1.op_type', 'ASSASSINATE_SPIES')
            ->assertJsonPath('data.rounds.1.status', 'assigned')
            ->assertJsonPath('data.rounds.1.assignment_count', 2)
            ->assertJsonPath('data.rounds.1.average_odds', 70)
            ->assertJsonPath('data.latest_round.id', $round->id)
            ->assertJsonPath('data.latest_round.odds', [90, 50])
            ->assertJsonPath('data.latest_round.expected_impact', [150, 40])
            ->assertJsonPath('data.latest_round.assignments_per_attacker', [['nation_id' => $attacker->id, 'assignments' => 2]])
            ->assertJsonCount(2, 'data.latest_round.assignments_per_defender')
            ->assertJsonPath('data.latest_round.top_targets.0.defender_leader_name', $defender->leader_name)
            ->assertJsonPath('data.latest_round.top_targets.0.expected_impact', 150)
            ->assertJsonPath('data.latest_round.top_targets.0.odds', 90);

        $this->assertSame(
            ['id', 'name', 'description', 'status', 'min_success_chance', 'created_at', 'updated_at', 'alliances', 'rounds', 'latest_round'],
            array_keys($response->json('data')),
        );
        $this->assertSame(['id', 'alliance_id', 'alliance_name', 'role'], array_keys($response->json('data.alliances.0')));
        $this->assertSame(
            [
                'id', 'spy_campaign_id', 'round_number', 'op_type', 'status', 'min_success_chance',
                'assignment_count', 'average_odds', 'created_at',
            ],
            array_keys($response->json('data.rounds.0')),
        );

        $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson('/api/v1/admin/spy-campaigns/999999')
            ->assertNotFound();
    }

    public function test_round_returns_every_assignment_with_the_page_figures_only(): void
    {
        [, $round, $attacker, $defender] = $this->campaignWithAssignments();

        $response = $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson("/api/v1/admin/spy-rounds/{$round->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $round->id)
            ->assertJsonPath('data.campaign.name', 'Operation Nightfall')
            ->assertJsonPath('data.stats.average_odds', 70)
            ->assertJsonPath('data.stats.high_odds_assignments', 1)
            ->assertJsonPath('data.stats.low_odds_assignments', 1)
            ->assertJsonCount(2, 'data.assignments')
            ->assertJsonPath('data.assignments.0.attacker.nation_id', $attacker->id)
            ->assertJsonPath('data.assignments.0.attacker.leader_name', $attacker->leader_name)
            ->assertJsonPath('data.assignments.0.attacker.spies', 55)
            ->assertJsonPath('data.assignments.0.attacker.war_policy', 'ATTRITION')
            ->assertJsonPath('data.assignments.0.defender.nation_id', $defender->id)
            ->assertJsonPath('data.assignments.0.defender.spies', null)
            ->assertJsonPath('data.assignments.0.op_type', 'ASSASSINATE_SPIES')
            ->assertJsonPath('data.assignments.0.safety_level', 2)
            ->assertJsonPath('data.assignments.0.calculated_odds', 90)
            ->assertJsonPath('data.assignments.0.low_odds', false)
            ->assertJsonPath('data.assignments.0.expected_impact', 150)
            ->assertJsonPath('data.assignments.0.policy_synergy', 1.5)
            ->assertJsonPath('data.assignments.1.low_odds', true);

        $this->assertSame(
            [
                'id', 'attacker', 'defender', 'op_type', 'safety_level', 'calculated_odds', 'low_odds',
                'expected_impact', 'policy_synergy',
            ],
            array_keys($response->json('data.assignments.0')),
        );
        $this->assertSame(
            ['nation_id', 'leader_name', 'nation_name', 'score', 'num_cities', 'spies', 'war_policy'],
            array_keys($response->json('data.assignments.0.attacker')),
        );
    }

    public function test_spy_endpoints_need_their_scopes_and_permissions(): void
    {
        [$campaign, $round] = $this->campaignWithAssignments();
        $link = $campaign->alliances()->firstOrFail();
        $alliance = $this->alliance();
        Bus::fake();

        $this->assertStaffGate('GET', '/api/v1/admin/spy-campaigns', self::READ, 'view-spies');
        $this->assertStaffGate('GET', "/api/v1/admin/spy-campaigns/{$campaign->id}", self::READ, 'view-spies');
        $this->assertStaffGate('GET', "/api/v1/admin/spy-rounds/{$round->id}", self::READ, 'view-spies');
        $this->assertStaffGate('POST', '/api/v1/admin/spy-campaigns', self::WRITE, 'manage-spies', ['name' => 'Blocked']);
        $this->assertStaffGate('PUT', "/api/v1/admin/spy-campaigns/{$campaign->id}", self::WRITE, 'manage-spies', ['name' => 'Blocked', 'status' => 'archived']);
        $this->assertStaffGate('POST', "/api/v1/admin/spy-campaigns/{$campaign->id}/alliances", self::WRITE, 'manage-spies', ['alliance_id' => $alliance->id, 'role' => 'enemy']);
        $this->assertStaffGate('DELETE', "/api/v1/admin/spy-campaigns/{$campaign->id}/alliances/{$link->id}", self::WRITE, 'manage-spies');
        $this->assertStaffGate('POST', "/api/v1/admin/spy-campaigns/{$campaign->id}/rounds", self::WRITE, 'manage-spies', ['op_type' => 'SABOTAGE_NUKES']);
        $this->assertStaffGate('POST', "/api/v1/admin/spy-rounds/{$round->id}/generate", self::WRITE, 'manage-spies');

        // Seeing spy campaigns is not enough to change them.
        $viewer = $this->staff(['view-spies']);
        $this->withApiToken($viewer, [self::WRITE])->postJson('/api/v1/admin/spy-campaigns', ['name' => 'Blocked'])->assertForbidden();
        $this->withApiToken($viewer, [self::WRITE])->postJson("/api/v1/admin/spy-rounds/{$round->id}/generate")->assertForbidden();

        Bus::assertNotDispatched(GenerateSpyAssignmentsJob::class);
        $this->assertDatabaseMissing('spy_campaigns', ['name' => 'Blocked']);
        $this->assertSame('Operation Nightfall', $campaign->fresh()->name);
        $this->assertSame(2, $campaign->alliances()->count());
        $this->assertSame(2, $campaign->rounds()->count());
    }

    public function test_a_campaign_can_be_created_and_updated(): void
    {
        $admin = $this->staff(['manage-spies']);

        $response = $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/spy-campaigns', [
                'name' => 'Operation Dawn',
                'description' => 'Opening strike',
                'settings' => ['min_success_chance' => 65],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Operation Dawn')
            ->assertJsonPath('data.description', 'Opening strike')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.min_success_chance', 65)
            ->assertJsonPath('data.alliances', [])
            ->assertJsonPath('data.rounds', [])
            ->assertJsonPath('data.latest_round', null);
        $id = $response->json('data.id');

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/spy-campaigns', ['description' => 'No name', 'settings' => ['min_success_chance' => 101]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'settings.min_success_chance']);

        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/spy-campaigns/{$id}", ['name' => 'Operation Dusk', 'description' => null, 'status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.name', 'Operation Dusk')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.status', 'active');

        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/spy-campaigns/{$id}", ['name' => 'Operation Dusk', 'status' => 'paused'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/spy-campaigns/{$id}", ['name' => 'Operation Dusk'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('spy_campaigns', ['id' => $id, 'name' => 'Operation Dusk', 'status' => 'active']);
    }

    public function test_alliances_can_be_added_once_per_campaign_and_removed(): void
    {
        $campaign = SpyCampaign::query()->create(['name' => 'Alliance test', 'status' => 'draft']);
        $other = SpyCampaign::query()->create(['name' => 'Other campaign', 'status' => 'draft']);
        $alliance = $this->alliance(['name' => 'Target Bloc']);
        $admin = $this->staff(['manage-spies']);

        $linkId = $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/alliances", ['alliance_id' => $alliance->id, 'role' => 'enemy'])
            ->assertCreated()
            ->assertJsonPath('data.alliance_id', $alliance->id)
            ->assertJsonPath('data.alliance_name', 'Target Bloc')
            ->assertJsonPath('data.role', 'enemy')
            ->json('data.id');

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/alliances", ['alliance_id' => $alliance->id, 'role' => 'enemy'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance_id' => 'That alliance is already in this campaign as an enemy.']);
        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/alliances", ['alliance_id' => $alliance->id, 'role' => 'ally'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance_id' => 'That alliance is already in this campaign as an enemy. Remove it first to switch sides.']);
        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/alliances", ['alliance_id' => 99999999, 'role' => 'neutral'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance_id', 'role']);

        // An alliance link cannot be removed through another campaign's URL.
        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/spy-campaigns/{$other->id}/alliances/{$linkId}")
            ->assertNotFound();
        $this->assertDatabaseHas('spy_campaign_alliances', ['id' => $linkId]);

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/spy-campaigns/{$campaign->id}/alliances/{$linkId}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $linkId, 'deleted' => true]]);

        $this->assertDatabaseMissing('spy_campaign_alliances', ['id' => $linkId]);
    }

    public function test_rounds_can_be_added_with_unique_numbers(): void
    {
        $campaign = SpyCampaign::query()->create(['name' => 'Round test', 'status' => 'draft']);
        $admin = $this->staff(['manage-spies']);

        $response = $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/rounds", ['op_type' => 'SABOTAGE_AIRCRAFT', 'min_success_chance' => 55.5])
            ->assertCreated()
            ->assertJsonPath('data.spy_campaign_id', $campaign->id)
            ->assertJsonPath('data.round_number', 1)
            ->assertJsonPath('data.op_type', 'SABOTAGE_AIRCRAFT')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.min_success_chance', 55.5)
            ->assertJsonPath('data.assignment_count', 0);
        $roundId = $response->json('data.id');

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/rounds", ['op_type' => 'SABOTAGE_NUKES'])
            ->assertCreated()
            ->assertJsonPath('data.round_number', 2);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/rounds", ['op_type' => 'SABOTAGE_NUKES', 'round_number' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['round_number' => 'This campaign already has a round with that number.']);
        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/spy-campaigns/{$campaign->id}/rounds", ['op_type' => 'STEAL_LUNCH', 'round_number' => 300])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['op_type', 'round_number']);

        $this->assertSame(2, $campaign->rounds()->count());

        $this->withApiToken($this->staff(['view-spies']), [self::READ])
            ->getJson("/api/v1/admin/spy-rounds/{$roundId}")
            ->assertOk()
            ->assertJsonPath('data.assignments', [])
            ->assertJsonPath('data.stats.average_odds', 0);
    }

    public function test_generating_assignments_queues_the_job(): void
    {
        [, $round] = $this->campaignWithAssignments();
        Bus::fake();

        $this->withApiToken($this->staff(['manage-spies']), [self::WRITE])
            ->postJson("/api/v1/admin/spy-rounds/{$round->id}/generate")
            ->assertStatus(202)
            ->assertExactJson(['data' => ['spy_round_id' => $round->id, 'queued' => true]]);

        Bus::assertDispatched(GenerateSpyAssignmentsJob::class, fn (GenerateSpyAssignmentsJob $job): bool => $job->spyRoundId === $round->id);

        $this->withApiToken($this->staff(['manage-spies']), [self::WRITE])
            ->postJson('/api/v1/admin/spy-rounds/999999/generate')
            ->assertNotFound();
    }

    public function test_round_messages_cannot_be_sent_through_the_api(): void
    {
        [, $round] = $this->campaignWithAssignments();
        Bus::fake();

        $this->withApiToken($this->staff(['view-spies', 'manage-spies']), [self::READ, self::WRITE])
            ->postJson("/api/v1/admin/spy-rounds/{$round->id}/message", ['message' => 'Go'])
            ->assertNotFound();

        Bus::assertNotDispatched(SendSpyAssignmentsNotificationJob::class);
    }

    public function test_the_admin_pages_still_render_and_save_from_the_shared_logic(): void
    {
        [$campaign, $round, $attacker] = $this->campaignWithAssignments();
        $admin = $this->staff(['view-spies', 'manage-spies']);
        Bus::fake();

        $this->actingAs($admin, 'web')->get(route('admin.spy-campaigns.index'))->assertOk()->assertSee('Operation Nightfall');
        $this->actingAs($admin, 'web')->get(route('admin.spy-campaigns.show', $campaign))->assertOk()->assertSee('Our Bloc');
        $this->actingAs($admin, 'web')->get(route('admin.spy-campaigns.rounds.show', $round))->assertOk()->assertSee($attacker->leader_name);

        $this->actingAs($admin, 'web')
            ->post(route('admin.spy-campaigns.store'), ['name' => 'Web campaign', 'settings' => ['min_success_chance' => 40]])
            ->assertSessionHas('alert-type', 'success');
        $created = SpyCampaign::query()->where('name', 'Web campaign')->firstOrFail();
        $this->assertSame(40, (int) data_get($created->settings, 'min_success_chance'));

        $this->actingAs($admin, 'web')
            ->put(route('admin.spy-campaigns.update', $created), ['name' => 'Web campaign', 'status' => 'archived', 'active_tab' => 'settings'])
            ->assertRedirect(route('admin.spy-campaigns.show', ['spyCampaign' => $created, 'tab' => 'settings']));
        $this->assertSame('archived', $created->fresh()->status->value);

        $this->actingAs($admin, 'web')
            ->post(route('admin.spy-campaigns.rounds.store', $created), ['op_type' => 'SABOTAGE_SHIPS'])
            ->assertSessionHas('alert-type', 'success');
        $this->assertSame(1, $created->rounds()->count());

        $this->actingAs($admin, 'web')
            ->post(route('admin.spy-campaigns.rounds.generate', $round))
            ->assertSessionHas('alert-type', 'info');
        Bus::assertDispatched(GenerateSpyAssignmentsJob::class);
    }

    /**
     * An active campaign with an ally, an enemy, an empty first round and a second round holding two assignments.
     *
     * @return array{0: SpyCampaign, 1: SpyRound, 2: Nation, 3: Nation}
     */
    private function campaignWithAssignments(): array
    {
        $ally = $this->alliance(['name' => 'Our Bloc']);
        $enemy = $this->alliance(['name' => 'Their Bloc']);
        $campaign = SpyCampaign::query()->create([
            'name' => 'Operation Nightfall',
            'description' => 'Strip their spies',
            'status' => 'active',
            'settings' => ['min_success_chance' => 60],
        ]);
        SpyCampaignAlliance::query()->create(['spy_campaign_id' => $campaign->id, 'alliance_id' => $ally->id, 'role' => 'ally']);
        SpyCampaignAlliance::query()->create(['spy_campaign_id' => $campaign->id, 'alliance_id' => $enemy->id, 'role' => 'enemy']);
        SpyRound::query()->create(['spy_campaign_id' => $campaign->id, 'round_number' => 1, 'op_type' => 'GATHER_INTELLIGENCE', 'status' => 'draft']);
        $round = SpyRound::query()->create([
            'spy_campaign_id' => $campaign->id,
            'round_number' => 2,
            'op_type' => 'ASSASSINATE_SPIES',
            'status' => 'assigned',
            'min_success_chance' => 60,
        ]);
        $attacker = $this->memberNation(['alliance_id' => $ally->id, 'war_policy' => 'ATTRITION']);
        $defender = $this->memberNation(['alliance_id' => $enemy->id]);
        $secondDefender = $this->memberNation(['alliance_id' => $enemy->id]);
        NationMilitary::query()->create([
            'nation_id' => $attacker->id,
            ...array_fill_keys([
                'soldiers', 'tanks', 'aircraft', 'ships', 'missiles', 'nukes',
                'soldiers_today', 'tanks_today', 'aircraft_today', 'ships_today', 'missiles_today', 'nukes_today', 'spies_today',
                'soldier_casualties', 'soldier_kills', 'tank_casualties', 'tank_kills', 'aircraft_casualties', 'aircraft_kills',
                'ship_casualties', 'ship_kills', 'missile_casualties', 'missile_kills', 'nuke_casualties', 'nuke_kills',
                'spy_casualties', 'spy_kills', 'spy_attacks',
            ], 0),
            'spies' => 55,
        ]);

        SpyAssignment::query()->create([
            'spy_round_id' => $round->id,
            'attacker_nation_id' => $attacker->id,
            'defender_nation_id' => $defender->id,
            'op_type' => 'ASSASSINATE_SPIES',
            'safety_level' => 2,
            'calculated_odds' => 90,
            'expected_impact' => 150,
            'policy_synergy' => 1.5,
            'final_score_used_for_sorting' => 10,
            'low_odds_flag' => false,
        ]);
        SpyAssignment::query()->create([
            'spy_round_id' => $round->id,
            'attacker_nation_id' => $attacker->id,
            'defender_nation_id' => $secondDefender->id,
            'op_type' => 'ASSASSINATE_SPIES',
            'safety_level' => 1,
            'calculated_odds' => 50,
            'expected_impact' => 40,
            'policy_synergy' => 0,
            'final_score_used_for_sorting' => 5,
            'low_odds_flag' => true,
        ]);

        return [$campaign, $round, $attacker, $defender];
    }
}
