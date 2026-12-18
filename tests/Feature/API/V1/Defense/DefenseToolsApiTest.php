<?php

namespace Tests\Feature\API\V1\Defense;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\BlockWhenPWDown;
use App\Models\RaidPrediction;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Routing\Middleware\ThrottleRequests;

class DefenseToolsApiTest extends DefenseApiTestCase
{
    public function test_counter_finder_needs_the_view_wars_permission_and_current_membership(): void
    {
        [$member] = $this->member();
        [$formerMember] = $this->member(['alliance_id' => 999, 'alliance_position' => 'NOALLIANCE']);
        $formerMember = $this->grantPermissions($formerMember, ['view-wars']);
        [$applicant] = $this->member(['alliance_position' => 'APPLICANT']);
        $applicant = $this->grantPermissions($applicant, ['view-wars']);

        $this->withApiToken($member, ['defense:read'])
            ->getJson('/api/v1/defense/counters')
            ->assertForbidden();

        foreach ([$formerMember, $applicant] as $user) {
            $this->withApiToken($user, ['defense:read'])
                ->getJson('/api/v1/defense/counters')
                ->assertForbidden()
                ->assertJsonPath('message', 'This feature is available only to current alliance members.');
        }

        $this->withApiToken($this->grantPermissions($member, ['view-wars']), ['accounts:read'])
            ->getJson('/api/v1/defense/counters')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'defense:read');
    }

    public function test_counter_finder_lists_the_member_roster_without_applicants(): void
    {
        [$user, $nation] = $this->member(['leader_name' => 'Eligible Viewer', 'score' => 1200, 'num_cities' => 12]);
        $user = $this->grantPermissions($user, ['view-wars']);
        $this->member(['alliance_position' => 'APPLICANT', 'leader_name' => 'Hidden Applicant']);
        $this->nation(['leader_name' => 'Outsider']);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/counters')
            ->assertOk()
            ->assertJsonPath('data.target', null)
            ->assertJsonCount(1, 'data.nations')
            ->assertJsonPath('data.nations.0.id', $nation->id)
            ->assertJsonPath('data.nations.0.leader_name', 'Eligible Viewer')
            ->assertJsonPath('data.nations.0.score', 1200)
            ->assertJsonPath('data.nations.0.num_cities', 12)
            ->assertJsonPath('data.nations.0.military.soldiers', 100000)
            ->assertJsonPath('data.nations.0.military.ships', 50);

        $this->assertSame(
            [
                'id', 'leader_name', 'nation_name', 'alliance_id', 'score', 'num_cities', 'color',
                'offensive_wars_count', 'defensive_wars_count', 'military',
            ],
            array_keys($response->json('data.nations.0')),
        );
    }

    public function test_counter_finder_scores_the_roster_against_a_target(): void
    {
        [$user, $inRange] = $this->member(['score' => 1000, 'num_cities' => 10]);
        $user = $this->grantPermissions($user, ['view-wars']);
        [, $outOfRange] = $this->member(['score' => 100, 'num_cities' => 2]);
        $this->member(['score' => 1000, 'vacation_mode_turns' => 12, 'leader_name' => 'On Vacation']);
        $target = $this->nation(['score' => 1100, 'num_cities' => 9, 'leader_name' => 'Target Leader'], ['aircraft' => 500]);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson("/api/v1/defense/counters/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.target.id', $target->id)
            ->assertJsonPath('data.target.leader_name', 'Target Leader')
            ->assertJsonPath('data.target.military.aircraft', 500)
            ->assertJsonCount(2, 'data.nations')
            ->assertJsonPath('data.nations.0.id', $inRange->id)
            ->assertJsonPath('data.nations.0.in_range', true)
            ->assertJsonPath('data.nations.1.id', $outOfRange->id)
            ->assertJsonPath('data.nations.1.in_range', false)
            ->assertJsonPath('data.nations.1.match_score', null);

        $this->assertIsInt($response->json('data.nations.0.match_score'));
        $this->assertGreaterThan(0, $response->json('data.nations.0.match_score'));
        $this->assertArrayNotHasKey('in_range', $response->json('data.target'));

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/counters/424242')
            ->assertNotFound()
            ->assertJsonPath('code', 'nation_not_found');

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/counters/not-a-number')
            ->assertNotFound();
    }

    public function test_raid_results_only_list_the_callers_predictions(): void
    {
        [$user, $nation] = $this->member();
        [, $otherNation] = $this->member();
        $target = $this->nation(['leader_name' => 'Raid Target']);

        $own = RaidPrediction::query()->create([
            'war_id' => 321,
            'attacker_nation_id' => $nation->id,
            'target_nation_id' => $target->id,
            'declared_at' => now()->subHour(),
            'captured_at' => now()->subHour(),
            'capture_status' => 'ready',
            'capture_reason' => 'Own capture evidence',
            'expected_net' => 5000,
            'expected_net_low' => 2500,
            'expected_net_high' => 8000,
            'confidence' => 'medium',
            'finder_rank' => 2,
        ]);
        RaidPrediction::query()->create([
            'war_id' => 322,
            'attacker_nation_id' => $otherNation->id,
            'target_nation_id' => $target->id,
            'declared_at' => now(),
            'captured_at' => now(),
            'capture_status' => 'incomplete',
            'capture_reason' => 'Other member private capture',
            'expected_net' => 999999,
        ]);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/raid-results?nation_id='.$otherNation->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.war_id', 321)
            ->assertJsonPath('data.0.target_nation_id', $target->id)
            ->assertJsonPath('data.0.target.leader_name', 'Raid Target')
            ->assertJsonPath('data.0.expected_net', 5000)
            ->assertJsonPath('data.0.expected_net_low', 2500)
            ->assertJsonPath('data.0.expected_net_high', 8000)
            ->assertJsonPath('data.0.actual_net', null)
            ->assertJsonPath('data.0.capture_status', 'ready')
            ->assertJsonPath('data.0.confidence', 'medium')
            ->assertJsonPath('data.0.finder_rank', 2)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.summary.completed_raids', 0)
            ->assertJsonPath('meta.summary.mean_absolute_error', null);

        $this->assertSame(
            [
                'id', 'war_id', 'target_nation_id', 'target', 'declared_at', 'expected_net', 'expected_net_low',
                'expected_net_high', 'actual_net', 'outcome_status', 'capture_status', 'confidence', 'finder_rank',
                'model_version',
            ],
            array_keys($response->json('data.0')),
        );
        $this->assertSame(
            [
                'completed_raids', 'mean_absolute_error', 'range_coverage_percent', 'victory_actual_percent',
                'victory_predicted_percent', 'window',
            ],
            array_keys($response->json('meta.summary')),
        );
        $this->assertStringNotContainsString('private capture', $response->getContent());
        $this->assertStringNotContainsString('capture evidence', $response->getContent());
    }

    public function test_raid_results_need_the_scope(): void
    {
        [$user] = $this->member();

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/defense/raid-results')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'defense:read');
    }

    public function test_only_current_members_can_read_war_stats(): void
    {
        $target = $this->nation();
        [$formerMember] = $this->member(['alliance_id' => 999, 'alliance_position' => 'NOALLIANCE']);
        [$applicant] = $this->member(['alliance_position' => 'APPLICANT']);
        [$member] = $this->member();

        foreach ([$formerMember, $applicant] as $user) {
            $this->withApiToken($user, ['defense:read'])
                ->getJson('/api/v1/defense/war-stats?nation_id='.$target->id)
                ->assertForbidden()
                ->assertJsonPath('message', 'This feature is available only to current alliance members.');
        }

        $this->withApiToken($member, ['accounts:read'])
            ->getJson('/api/v1/defense/war-stats')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_member_can_read_war_stats_for_their_own_or_any_other_nation(): void
    {
        [$user, $nation] = $this->member(['leader_name' => 'Stats Viewer']);
        $external = $this->nation(['leader_name' => 'External Target']);
        $opponent = $this->nation(['leader_name' => 'Old Opponent']);

        $active = $this->war($nation, $external, [
            'date' => now()->subDays(2)->toDateTimeString(),
            'war_type' => 'RAID',
            'naval_blockade' => null,
            'att_money_looted' => 2500,
            'def_soldiers_lost' => 400,
            'att_infra_destroyed_value' => 9000,
        ]);
        $finished = $this->war($opponent, $nation, [
            'date' => now()->subDays(10)->toDateTimeString(),
            'end_date' => now()->subDays(8)->toDateTimeString(),
            'war_type' => 'ORDINARY',
            'turns_left' => 0,
            'naval_blockade' => null,
            'winner_id' => $nation->id,
            'def_money_looted' => 1000,
        ]);
        $this->war($opponent, $external, ['date' => now()->subDay()->toDateTimeString()]);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-stats')
            ->assertOk()
            ->assertJsonPath('data.nation.id', $nation->id)
            ->assertJsonPath('data.nation.leader_name', 'Stats Viewer')
            ->assertJsonPath('data.filters.nation_id', $nation->id)
            ->assertJsonPath('data.filters.is_self', true)
            ->assertJsonPath('data.filters.from', now()->subDays(30)->toDateString())
            ->assertJsonPath('data.filters.to', now()->toDateString())
            ->assertJsonPath('data.summary.offensive_wars', 1)
            ->assertJsonPath('data.summary.defensive_wars', 1)
            ->assertJsonPath('data.summary.wins', 1)
            ->assertJsonPath('data.summary.losses', 0)
            ->assertJsonPath('data.summary.loot_total', 3500)
            ->assertJsonPath('data.summary.war_types.RAID', 1)
            ->assertJsonPath('data.unit_exchange.inflicted.soldiers', 400)
            ->assertJsonPath('data.infra_exchange.value.inflicted', 9000)
            ->assertJsonCount(1, 'data.active_wars')
            ->assertJsonPath('data.active_wars.0.id', $active->id)
            ->assertJsonPath('data.active_wars.0.defender.leader_name', 'External Target')
            ->assertJsonCount(1, 'data.past_wars')
            ->assertJsonPath('data.past_wars.0.id', $finished->id)
            ->assertJsonPath('data.past_wars.0.winner_id', $nation->id)
            ->assertJsonCount(2, 'data.recent_wars')
            ->assertJsonCount(2, 'data.opponents');

        $this->assertSame(
            [
                'nation', 'filters', 'summary', 'unit_exchange', 'unit_score_exchange', 'resource_usage',
                'infra_exchange', 'timeline', 'opponents', 'active_wars', 'past_wars', 'recent_wars',
            ],
            array_keys($response->json('data')),
        );

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-stats?nation_id='.$external->id)
            ->assertOk()
            ->assertJsonPath('data.nation.leader_name', 'External Target')
            ->assertJsonPath('data.filters.is_self', false)
            ->assertJsonPath('data.summary.defensive_wars', 2);
    }

    public function test_war_stats_validates_filters_and_reports_unknown_nations(): void
    {
        [$user] = $this->member();

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-stats?from=not-a-date&nation_id=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from', 'nation_id']);

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-stats?nation_id=424242')
            ->assertNotFound()
            ->assertJsonPath('code', 'nation_not_found');

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-stats?from=2026-06-30&to=2026-06-01')
            ->assertOk()
            ->assertJsonPath('data.filters.from', '2026-06-01')
            ->assertJsonPath('data.filters.to', '2026-06-30');
    }

    public function test_only_current_members_can_read_leaderboards(): void
    {
        [$formerMember] = $this->member(['alliance_id' => 999, 'alliance_position' => 'NOALLIANCE']);
        [$applicant] = $this->member(['alliance_position' => 'APPLICANT']);
        [$member] = $this->member();

        foreach (['/api/v1/leaderboards', '/api/v1/leaderboards/raid-performance', '/api/v1/leaderboards/profitability', '/api/v1/defense/raid-leaderboard'] as $path) {
            foreach ([$formerMember, $applicant] as $user) {
                $this->withApiToken($user, ['defense:read'])
                    ->getJson($path)
                    ->assertForbidden()
                    ->assertJsonPath('message', 'This feature is available only to current alliance members.');
            }

            $this->withApiToken($member, ['accounts:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing');
        }
    }

    public function test_raid_performance_board_ranks_members_and_leaves_out_applicants(): void
    {
        [$user, $nation] = $this->member(['nation_name' => 'Eligible Member']);
        $this->member(['alliance_position' => 'APPLICANT', 'nation_name' => 'Excluded Applicant']);

        foreach (['/api/v1/leaderboards/raid-performance', '/api/v1/defense/raid-leaderboard'] as $path) {
            $response = $this->withApiToken($user, ['defense:read'])
                ->getJson($path)
                ->assertOk()
                ->assertJsonPath('data.board', 'raid-performance')
                ->assertJsonPath('data.raid_window.from', now()->subDays(30)->toDateString())
                ->assertJsonPath('data.raid_window.to', now()->toDateString())
                ->assertJsonCount(1, 'data.payload.leaderboards.loot')
                ->assertJsonPath('data.payload.leaderboards.loot.0.id', $nation->id)
                ->assertJsonPath('data.payload.leaderboards.loot.0.nation_name', 'Eligible Member')
                ->assertJsonPath('data.payload.leaderboards.loot.0.rank', 1)
                ->assertJsonPath('data.payload.totals.victories', 0)
                ->assertJsonPath('data.payload.self_stats.stats.id', $nation->id)
                ->assertJsonPath('data.payload.self_stats.member_count', 1);

            $this->assertSame(['board', 'boards', 'raid_window', 'payload'], array_keys($response->json('data')));
            $this->assertSame(['leaderboards', 'totals', 'charts', 'self_stats'], array_keys($response->json('data.payload')));
            $this->assertStringNotContainsString('Excluded Applicant', $response->getContent());
        }
    }

    public function test_raid_performance_board_rejects_bad_date_ranges(): void
    {
        [$user] = $this->member();

        foreach (['/api/v1/leaderboards/raid-performance', '/api/v1/defense/raid-leaderboard'] as $path) {
            $this->withApiToken($user, ['defense:read'])
                ->getJson($path.'?from=2026-01-01&to=2026-05-01')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['from']);

            $this->withApiToken($user, ['defense:read'])
                ->getJson($path.'?from=01/02/2026')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['from']);
        }
    }

    public function test_leaderboard_directory_and_profitability_board(): void
    {
        [$user] = $this->member();

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/leaderboards')
            ->assertOk()
            ->assertJsonPath('data.board', 'dashboard')
            ->assertJsonPath('data.payload', null);

        $boards = collect($response->json('data.boards'))->keyBy('slug');
        $this->assertSame('live', $boards['profitability']['status']);
        $this->assertSame('live', $boards['raid-performance']['status']);
        $this->assertSame('planned', $boards['military-readiness']['status']);
        $this->assertSame(
            ['slug', 'status', 'name', 'title', 'description', 'summary', 'kpis', 'champion'],
            array_keys($boards['profitability']),
        );

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/leaderboards/profitability')
            ->assertOk()
            ->assertJsonPath('data.board', 'profitability')
            ->assertJsonPath('data.raid_window', null)
            ->assertJsonPath('data.payload.rows', [])
            ->assertJsonPath('data.payload.missing_current_version_count', 1);

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/leaderboards/no-such-board')
            ->assertOk()
            ->assertJsonPath('data.board', 'dashboard');
    }

    public function test_raid_leaderboards_keep_the_website_rate_limit(): void
    {
        [$user] = $this->member();
        $token = $this->createApiToken($user, ['defense:read']);

        foreach (range(1, 5) as $attempt) {
            $this->withPlainApiToken($token)->getJson('/api/v1/leaderboards/raid-performance')->assertOk();
            $this->withPlainApiToken($token)->getJson('/api/v1/defense/raid-leaderboard')->assertOk();
        }

        $this->withPlainApiToken($token)->getJson('/api/v1/leaderboards/raid-performance')->assertTooManyRequests();
        $this->withPlainApiToken($token)->getJson('/api/v1/defense/raid-leaderboard')->assertTooManyRequests();
        $this->withPlainApiToken($token)->getJson('/api/v1/leaderboards/profitability')->assertOk();
    }

    public function test_every_defense_tool_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(
            'api.v1.defense.',
            'api.v1.leaderboards.',
            'api.v1.nations.profitability',
            'api.raid-finder.',
            'api.v1.simulators.',
        );
    }

    public function test_defense_routes_carry_the_same_guards_as_the_website(): void
    {
        $routes = app('router')->getRoutes();
        $middleware = fn (string $name): array => app('router')->gatherRouteMiddleware($routes->getByName($name));

        foreach (['api.v1.defense.war-aid.store', 'api.v1.defense.rebuilding.store'] as $name) {
            $this->assertContains(BlockWhenPWDown::class, $middleware($name), $name);
            $this->assertContains(EnsureApiIdempotency::class.':required', $middleware($name), $name);
        }

        foreach (['api.v1.leaderboards.show', 'api.v1.defense.raid-leaderboard'] as $name) {
            $this->assertContains(ThrottleRequests::class.':raid-leaderboards', $middleware($name), $name);
        }

        $this->assertContains(Authorize::class.':view-wars', $middleware('api.v1.defense.counters'));
    }
}
