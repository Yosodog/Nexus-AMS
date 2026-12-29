<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Models\AuditLog;
use App\Models\BeigeAlertAlliance;
use App\Models\NationMilitary;
use App\Models\NoRaidList;
use App\Models\RaidPrediction;
use App\Models\War;
use App\Services\RaidPolicyService;
use App\Services\SettingService;

class WarsAndRaidsApiTest extends StaffMilitaryApiTestCase
{
    public function test_every_wars_raids_and_beige_alert_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(
            'api.v1.staff.wars.',
            'api.v1.staff.raids.',
            'api.v1.staff.beige-alerts.',
        );
    }

    public function test_wars_lists_active_wars_with_the_page_figures(): void
    {
        $enemyAlliance = $this->alliance(['name' => 'Rose']);
        $ours = $this->memberNation(['leader_name' => 'Ada']);
        $enemy = $this->memberNation(['alliance_id' => $enemyAlliance->id, 'leader_name' => 'Borg']);

        $war = War::query()->create([
            'id' => 900001,
            'date' => now()->subDay(),
            'reason' => 'Counter',
            'war_type' => 'ORDINARY',
            'turns_left' => 48,
            'att_id' => $ours->id,
            'att_alliance_id' => self::ALLIANCE_ID,
            'att_alliance_position' => 'MEMBER',
            'def_id' => $enemy->id,
            'def_alliance_id' => $enemyAlliance->id,
            'def_alliance_position' => 'MEMBER',
            'att_points' => 3,
            'def_points' => 5,
            'att_resistance' => 80,
            'def_resistance' => 60,
        ]);
        War::query()->create([
            'id' => 900002,
            'date' => now()->subDays(3),
            'end_date' => now()->subDay(),
            'reason' => 'Finished',
            'war_type' => 'RAID',
            'turns_left' => 0,
            'att_id' => $enemy->id,
            'att_alliance_id' => $enemyAlliance->id,
            'att_alliance_position' => 'MEMBER',
            'def_id' => $ours->id,
            'def_alliance_id' => self::ALLIANCE_ID,
            'def_alliance_position' => 'MEMBER',
        ]);
        War::query()->create([
            'id' => 900003,
            'date' => now()->subDay(),
            'reason' => 'Somebody else',
            'war_type' => 'RAID',
            'turns_left' => 30,
            'att_id' => $enemy->id,
            'att_alliance_id' => $enemyAlliance->id,
            'att_alliance_position' => 'MEMBER',
            'def_id' => 555555,
            'def_alliance_id' => 4242,
            'def_alliance_position' => 'MEMBER',
        ]);

        $response = $this->withApiToken($this->staff(['view-wars']), [self::READ])
            ->getJson('/api/v1/admin/wars')
            ->assertOk()
            ->assertJsonPath('data.stats.active_wars', 1)
            ->assertJsonPath('data.stats.wars_last_7_days', 2)
            ->assertJsonCount(1, 'data.wars')
            ->assertJsonPath('data.wars.0.id', $war->id)
            ->assertJsonPath('data.wars.0.war_type', 'ORDINARY')
            ->assertJsonPath('data.wars.0.turns_left', 48)
            ->assertJsonPath('data.wars.0.our_side', 'attacker')
            ->assertJsonPath('data.wars.0.attacker.nation_id', $ours->id)
            ->assertJsonPath('data.wars.0.attacker.leader_name', 'Ada')
            ->assertJsonPath('data.wars.0.defender.nation_id', $enemy->id)
            ->assertJsonPath('data.wars.0.defender.alliance.name', 'Rose')
            ->assertJsonPath('data.wars.0.attacker_points', 3)
            ->assertJsonPath('data.wars.0.defender_points', 5)
            ->assertJsonPath('data.wars.0.attacker_resistance', 80)
            ->assertJsonPath('data.wars.0.defender_resistance', 60)
            ->assertJsonPath('data.war_types.0.war_type', 'ORDINARY')
            ->assertJsonPath('data.war_types.0.count', 1)
            ->assertJsonPath('data.active_wars_by_member.0.leader_name', 'Ada')
            ->assertJsonPath('data.active_wars_by_member.0.active_wars', 1)
            ->assertJsonPath('data.sides_last_30_days.aggressor', 1)
            ->assertJsonPath('data.sides_last_30_days.defender', 1);

        $this->assertSame(
            [
                'stats', 'war_types', 'war_starts_last_30_days', 'top_nations', 'active_wars_by_member',
                'resources_used_last_30_days', 'damage_last_30_days', 'sides_last_30_days', 'wars',
            ],
            array_keys($response->json('data')),
        );
        $this->assertSame(
            [
                'id', 'started_at', 'war_type', 'turns_left', 'our_side', 'attacker', 'defender',
                'attacker_points', 'defender_points', 'attacker_resistance', 'defender_resistance',
            ],
            array_keys($response->json('data.wars.0')),
        );
        $this->assertSame(['gasoline', 'munitions', 'steel', 'aluminum'], array_keys($response->json('data.resources_used_last_30_days')));
    }

    public function test_wars_needs_the_scope_and_the_view_wars_permission(): void
    {
        $this->assertStaffGate('GET', '/api/v1/admin/wars', self::READ, 'view-wars');
    }

    public function test_raids_shows_the_top_cap_and_the_no_raid_list(): void
    {
        $alliance = $this->alliance(['name' => 'Friendly Micro']);
        $entry = NoRaidList::query()->create(['alliance_id' => $alliance->id]);
        SettingService::setTopRaidable(25);

        $response = $this->withApiToken($this->staff(['view-raids']), [self::READ])
            ->getJson('/api/v1/admin/raids')
            ->assertOk()
            ->assertJsonPath('data.top_alliance_cap', 25)
            ->assertJsonCount(1, 'data.no_raid_list')
            ->assertJsonPath('data.no_raid_list.0.id', $entry->id)
            ->assertJsonPath('data.no_raid_list.0.alliance_id', $alliance->id)
            ->assertJsonPath('data.no_raid_list.0.alliance_name', 'Friendly Micro');

        $this->assertSame(['id', 'alliance_id', 'alliance_name', 'created_at'], array_keys($response->json('data.no_raid_list.0')));
    }

    public function test_raid_endpoints_need_their_scopes_and_permissions(): void
    {
        $alliance = $this->alliance();
        $entry = NoRaidList::query()->create(['alliance_id' => $this->alliance()->id]);

        $this->assertStaffGate('GET', '/api/v1/admin/raids', self::READ, 'view-raids');
        $this->assertStaffGate('GET', '/api/v1/admin/raids/assessment', self::READ, 'view-diagnostic-info');
        $this->assertStaffGate('POST', '/api/v1/admin/raids/no-raid', self::WRITE, 'manage-raids', ['alliance_id' => $alliance->id]);
        $this->assertStaffGate('DELETE', "/api/v1/admin/raids/no-raid/{$entry->id}", self::WRITE, 'manage-raids');
        $this->assertStaffGate('PUT', '/api/v1/admin/raids/top-cap', self::WRITE, 'manage-raids', ['top_cap' => 5]);

        // Reading raids is not enough to change them, and the raid permissions do not open the assessment.
        $viewer = $this->staff(['view-raids']);
        $this->withApiToken($viewer, [self::WRITE])
            ->postJson('/api/v1/admin/raids/no-raid', ['alliance_id' => $alliance->id])
            ->assertForbidden();
        $this->withApiToken($this->staff(['view-raids', 'manage-raids']), [self::READ])
            ->getJson('/api/v1/admin/raids/assessment')
            ->assertForbidden();

        $this->assertDatabaseMissing('no_raid_list', ['alliance_id' => $alliance->id]);
        $this->assertDatabaseHas('no_raid_list', ['id' => $entry->id]);
    }

    public function test_adding_and_removing_a_no_raid_alliance_bumps_the_policy_and_is_audited(): void
    {
        $alliance = $this->alliance(['name' => 'Protected Friends']);
        $admin = $this->staff(['manage-raids']);
        $policy = app(RaidPolicyService::class);
        $versionBefore = $policy->version();

        $entryId = $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/raids/no-raid', ['alliance_id' => $alliance->id])
            ->assertCreated()
            ->assertJsonPath('data.alliance_id', $alliance->id)
            ->assertJsonPath('data.alliance_name', 'Protected Friends')
            ->json('data.id');

        $this->assertDatabaseHas('no_raid_list', ['id' => $entryId, 'alliance_id' => $alliance->id]);
        $this->assertGreaterThan($versionBefore, $policy->version());
        $this->assertTrue(AuditLog::query()->where('action', 'no_raid_alliance_added')->where('actor_id', $admin->id)->exists());

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/raids/no-raid', ['alliance_id' => $alliance->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance_id');
        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/raids/no-raid', ['alliance_id' => 99999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance_id');

        $versionAfterAdd = $policy->version();

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/raids/no-raid/{$entryId}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $entryId, 'deleted' => true]]);

        $this->assertDatabaseMissing('no_raid_list', ['id' => $entryId]);
        $this->assertGreaterThan($versionAfterAdd, $policy->version());
        $this->assertTrue(AuditLog::query()->where('action', 'no_raid_alliance_removed')->exists());

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/raids/no-raid/{$entryId}")
            ->assertNotFound();
    }

    public function test_the_top_cap_can_be_changed_within_its_limits(): void
    {
        SettingService::setTopRaidable(10);
        $admin = $this->staff(['manage-raids']);

        $this->withApiToken($admin, [self::WRITE])
            ->putJson('/api/v1/admin/raids/top-cap', ['top_cap' => 40])
            ->assertOk()
            ->assertJsonPath('data.top_alliance_cap', 40)
            ->assertJsonPath('data.no_raid_list', []);

        $this->assertSame(40, SettingService::getTopRaidable());
        $log = AuditLog::query()->where('action', 'raid_top_cap_updated')->firstOrFail();
        $this->assertSame(10, data_get($log->context, 'changes.raid_top_alliance_cap.from'));
        $this->assertSame(40, data_get($log->context, 'changes.raid_top_alliance_cap.to'));

        foreach ([[], ['top_cap' => 0], ['top_cap' => 1001], ['top_cap' => 'many']] as $payload) {
            $this->withApiToken($admin, [self::WRITE])
                ->putJson('/api/v1/admin/raids/top-cap', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('top_cap');
        }

        $this->assertSame(40, SettingService::getTopRaidable());
    }

    public function test_the_raid_assessment_lists_predictions_with_the_accuracy_report(): void
    {
        $attacker = $this->memberNation(['leader_name' => 'Raider']);
        $target = $this->memberNation(['alliance_id' => $this->alliance()->id, 'leader_name' => 'Target']);

        $prediction = RaidPrediction::query()->create([
            'war_id' => 2002,
            'attacker_nation_id' => $attacker->id,
            'target_nation_id' => $target->id,
            'declared_at' => now()->subDay(),
            'captured_at' => now()->subDay(),
            'capture_status' => RaidPrediction::CAPTURE_READY,
            'expected_net' => 100,
            'expected_net_low' => 50,
            'expected_net_high' => 200,
            'actual_net' => 300,
            'finder_rank' => 2,
            'model_version' => 'v-test',
            'outcome_status' => RaidPrediction::OUTCOME_WON,
            'outcome_metadata' => ['evidence_status' => 'complete'],
            'target_snapshot' => ['secret' => 'do-not-leak'],
        ]);

        $response = $this->withApiToken($this->staff(['view-diagnostic-info']), [self::READ])
            ->getJson('/api/v1/admin/raids/assessment?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $prediction->id)
            ->assertJsonPath('data.0.war_id', 2002)
            ->assertJsonPath('data.0.attacker.leader_name', 'Raider')
            ->assertJsonPath('data.0.target.leader_name', 'Target')
            ->assertJsonPath('data.0.expected_net', 100)
            ->assertJsonPath('data.0.actual_net', 300)
            ->assertJsonPath('data.0.outcome_status', 'won')
            ->assertJsonPath('data.0.finder_rank', 2)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.assessment.sample_count', 1)
            ->assertJsonPath('meta.assessment.capture.total', 1);

        $this->assertSame(
            [
                'id', 'war_id', 'attacker_nation_id', 'attacker', 'target_nation_id', 'target', 'declared_at',
                'expected_net', 'expected_net_low', 'expected_net_high', 'actual_net', 'outcome_status',
                'capture_status', 'confidence', 'finder_rank', 'model_version',
            ],
            array_keys($response->json('data.0')),
        );
        $this->assertStringNotContainsString('do-not-leak', $response->getContent());
    }

    public function test_beige_alerts_shows_tracked_alliances_and_their_beige_nations(): void
    {
        $tracked = $this->alliance(['name' => 'Enemy Bloc']);
        $record = BeigeAlertAlliance::query()->create(['alliance_id' => $tracked->id]);
        $leaving = $this->memberNation(['alliance_id' => $tracked->id, 'leader_name' => 'Leaving', 'beige_turns' => 1, 'score' => 2000, 'num_cities' => 12]);
        $this->memberNation(['alliance_id' => $tracked->id, 'leader_name' => 'Staying', 'beige_turns' => 6, 'score' => 1000]);
        $this->memberNation(['alliance_id' => $tracked->id, 'leader_name' => 'Not Beige', 'beige_turns' => 0]);
        $this->memberNation(['alliance_id' => $this->alliance()->id, 'leader_name' => 'Untracked', 'beige_turns' => 3]);
        NationMilitary::query()->create([
            'nation_id' => $leaving->id,
            ...array_fill_keys([
                'missiles', 'nukes', 'spies',
                'soldiers_today', 'tanks_today', 'aircraft_today', 'ships_today', 'missiles_today', 'nukes_today', 'spies_today',
                'soldier_casualties', 'soldier_kills', 'tank_casualties', 'tank_kills', 'aircraft_casualties', 'aircraft_kills',
                'ship_casualties', 'ship_kills', 'missile_casualties', 'missile_kills', 'nuke_casualties', 'nuke_kills',
                'spy_casualties', 'spy_kills', 'spy_attacks',
            ], 0),
            'soldiers' => 1000,
            'tanks' => 200,
            'aircraft' => 30,
            'ships' => 4,
        ]);
        SettingService::setBeigeAlertsEnabled(true);
        SettingService::setBeigeAlertsDiscordChannelId('123456789012345678');

        $response = $this->withApiToken($this->staff(['view-raids']), [self::READ])
            ->getJson('/api/v1/admin/beige-alerts')
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.discord_channel_id', '123456789012345678')
            ->assertJsonPath('data.stats.tracked_alliances', 1)
            ->assertJsonPath('data.stats.beige_nations', 2)
            ->assertJsonPath('data.stats.leaving_next_turn', 1)
            ->assertJsonPath('data.stats.average_score', 1500)
            ->assertJsonPath('data.beige_turns_breakdown', [
                ['beige_turns' => 1, 'nations' => 1],
                ['beige_turns' => 6, 'nations' => 1],
            ])
            ->assertJsonCount(1, 'data.tracked_alliances')
            ->assertJsonPath('data.tracked_alliances.0.id', $record->id)
            ->assertJsonPath('data.tracked_alliances.0.alliance_name', 'Enemy Bloc')
            ->assertJsonPath('data.tracked_alliances.0.beige_nations', 2)
            ->assertJsonPath('data.tracked_alliances.0.leaving_next_turn', 1)
            ->assertJsonCount(2, 'data.beige_nations')
            ->assertJsonPath('data.beige_nations.0.nation_id', $leaving->id)
            ->assertJsonPath('data.beige_nations.0.leader_name', 'Leaving')
            ->assertJsonPath('data.beige_nations.0.alliance_name', 'Enemy Bloc')
            ->assertJsonPath('data.beige_nations.0.num_cities', 12)
            ->assertJsonPath('data.beige_nations.0.beige_turns', 1)
            ->assertJsonPath('data.beige_nations.0.military', ['soldiers' => 1000, 'tanks' => 200, 'aircraft' => 30, 'ships' => 4])
            ->assertJsonPath('data.beige_nations.1.leader_name', 'Staying')
            ->assertJsonPath('data.beige_nations.1.military', null);

        $this->assertSame($response->json('data.next_turn_change_at'), $response->json('data.beige_nations.0.estimated_exit_at'));
        $this->assertSame(
            [
                'enabled', 'discord_channel_id', 'server_time', 'next_turn_change_at', 'stats',
                'beige_turns_breakdown', 'tracked_alliances', 'beige_nations',
            ],
            array_keys($response->json('data')),
        );
    }

    public function test_beige_alert_endpoints_need_their_scopes_and_permissions(): void
    {
        $alliance = $this->alliance();
        $record = BeigeAlertAlliance::query()->create(['alliance_id' => $this->alliance()->id]);

        $this->assertStaffGate('GET', '/api/v1/admin/beige-alerts', self::READ, 'view-raids');
        $this->assertStaffGate('POST', '/api/v1/admin/beige-alerts/alliances', self::WRITE, 'manage-raids', ['alliance_id' => $alliance->id]);
        $this->assertStaffGate('DELETE', "/api/v1/admin/beige-alerts/alliances/{$record->id}", self::WRITE, 'manage-raids');

        $this->withApiToken($this->staff(['view-raids']), [self::WRITE])
            ->postJson('/api/v1/admin/beige-alerts/alliances', ['alliance_id' => $alliance->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('beige_alert_alliances', ['alliance_id' => $alliance->id]);
        $this->assertDatabaseHas('beige_alert_alliances', ['id' => $record->id]);
    }

    public function test_an_alliance_can_be_tracked_once_and_untracked(): void
    {
        $alliance = $this->alliance(['name' => 'Watch Me']);
        $admin = $this->staff(['manage-raids']);

        $id = $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/beige-alerts/alliances', ['alliance_id' => $alliance->id])
            ->assertCreated()
            ->assertJsonPath('data.alliance_id', $alliance->id)
            ->assertJsonPath('data.alliance_name', 'Watch Me')
            ->json('data.id');

        $this->assertDatabaseHas('beige_alert_alliances', ['id' => $id, 'alliance_id' => $alliance->id]);
        $this->assertTrue(AuditLog::query()->where('action', 'beige_alert_alliance_added')->where('actor_id', $admin->id)->exists());

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/beige-alerts/alliances', ['alliance_id' => $alliance->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance_id');
        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/beige-alerts/alliances', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance_id');

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/beige-alerts/alliances/{$id}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $id, 'deleted' => true]]);

        $this->assertDatabaseMissing('beige_alert_alliances', ['id' => $id]);
        $this->assertTrue(AuditLog::query()->where('action', 'beige_alert_alliance_removed')->exists());
    }

    public function test_the_beige_alert_settings_cannot_be_changed_through_the_api(): void
    {
        SettingService::setBeigeAlertsEnabled(false);

        $this->withApiToken($this->staff(['view-raids', 'manage-raids']), [self::READ, self::WRITE])
            ->postJson('/api/v1/admin/beige-alerts/settings', ['beige_alerts_enabled' => 1])
            ->assertNotFound();

        $this->assertFalse(SettingService::isBeigeAlertsEnabled());
    }

    public function test_the_admin_pages_still_render_from_the_shared_logic(): void
    {
        $alliance = $this->alliance(['name' => 'Enemy Bloc']);
        NoRaidList::query()->create(['alliance_id' => $alliance->id]);
        BeigeAlertAlliance::query()->create(['alliance_id' => $alliance->id]);
        $this->memberNation(['alliance_id' => $alliance->id, 'leader_name' => 'Beige Leader', 'beige_turns' => 2]);
        $admin = $this->staff(['view-raids', 'manage-raids']);
        $other = $this->alliance();

        $this->actingAs($admin, 'web')->get(route('admin.raids.index'))->assertOk()->assertSee('Enemy Bloc');
        $this->actingAs($admin, 'web')->get(route('admin.beige-alerts.index'))->assertOk()->assertSee('Beige Leader');

        $this->actingAs($admin, 'web')
            ->post(route('admin.raids.no-raid.store'), ['alliance_id' => $other->id])
            ->assertRedirect(route('admin.raids.index'))
            ->assertSessionHas('alert-type', 'success');
        $this->actingAs($admin, 'web')
            ->post(route('admin.raids.top-cap.update'), ['top_cap' => 33])
            ->assertRedirect(route('admin.raids.index'));
        $this->actingAs($admin, 'web')
            ->post(route('admin.beige-alerts.alliances.store'), ['alliance_id' => $other->id])
            ->assertRedirect(route('admin.beige-alerts.index'));

        $this->assertDatabaseHas('no_raid_list', ['alliance_id' => $other->id]);
        $this->assertDatabaseHas('beige_alert_alliances', ['alliance_id' => $other->id]);
        $this->assertSame(33, SettingService::getTopRaidable());
    }
}
