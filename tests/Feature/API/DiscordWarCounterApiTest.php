<?php

namespace Tests\Feature\API;

use App\Domain\Milcom\Enums\AssignmentStatus;
use App\Domain\Milcom\Enums\ObjectiveStatus;
use App\Domain\Milcom\Enums\OperationStatus;
use App\Domain\Milcom\Enums\OperationType;
use App\Models\MilcomObjective;
use App\Models\Nation;
use App\Models\NationMilitary;
use App\Models\User;
use App\Services\AllianceMembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsDiscordInteractions;
use Tests\Feature\Milcom\Concerns\BuildsMilcomFixtures;
use Tests\TestCase;

class DiscordWarCounterApiTest extends TestCase
{
    use BuildsMilcomFixtures;
    use RefreshDatabase;
    use SignsDiscordInteractions;

    private const DISCORD_ID = '234567890123456789';

    private const GUILD_ID = '123456789012345678';

    private const ENDPOINT = '/api/v1/discord/me/wars/counter';

    private Nation $nation;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureDiscordInteractionSigning();

        config([
            'services.discord_bot_key' => 'war-counter-test-key',
            'services.discord.guild_id' => self::GUILD_ID,
            'services.pw.alliance_id' => 777,
        ]);
        Cache::flush();
        app(AllianceMembershipService::class)->clear();

        $this->nation = $this->memberNation(['vacation_mode_turns' => 5]);
        $this->actor = User::factory()->verified()->create(['nation_id' => $this->nation->id]);
        $this->attachDiscordAccount($this->actor, ['discord_id' => self::DISCORD_ID, 'unlinked_at' => null]);
    }

    public function test_nation_id_is_required(): void
    {
        $this->withHeaders($this->headers())
            ->getJson(self::ENDPOINT)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error')
            ->assertJsonPath('error.details.nation_id.0', 'The nation id field is required.')
            ->assertJsonPath('meta.contract_version', 1);
    }

    public function test_assigned_member_sees_the_committed_team_without_proposals_or_staff_links(): void
    {
        $target = Nation::factory()->create();
        $objective = $this->counterObjective($target, ['status' => ObjectiveStatus::Dispatched]);
        $this->createAssignment($objective, $this->nation, ['status' => AssignmentStatus::Dispatched]);
        $proposed = $this->memberNation();
        $this->createAssignment($objective, $proposed, ['rank' => 2, 'status' => AssignmentStatus::Proposed]);

        $response = $this->counter($target)
            ->assertOk()
            ->assertJsonPath('meta.contract_version', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $objective->id)
            ->assertJsonPath('data.items.0.status', 'dispatched')
            ->assertJsonPath('data.items.0.type', 'ordinary')
            ->assertJsonPath('data.items.0.target.id', $target->id)
            ->assertJsonPath('data.items.0.target.nation_name', $target->nation_name)
            ->assertJsonPath('data.items.0.team_size', 3)
            ->assertJsonPath('data.items.0.assigned_nation_ids', [$this->nation->id])
            ->assertJsonPath('data.items.0.recommended_nations.0.id', $this->nation->id)
            ->assertJsonPath('data.items.0.deep_link_path', null);

        $this->assertEqualsCanonicalizing([
            'id', 'status', 'type', 'target', 'team_size', 'assigned_nation_ids', 'recommended_nations', 'deep_link_path',
        ], array_keys($response->json('data.items.0')));
    }

    public function test_manager_sees_proposals_in_rank_order_without_counting_them_as_assigned(): void
    {
        $this->grantPermissions($this->actor, ['manage-war-room']);
        $target = Nation::factory()->create();
        $objective = $this->counterObjective($target);
        [$first, $second, $released] = [$this->memberNation(), $this->memberNation(), $this->memberNation()];
        $this->createAssignment($objective, $second, ['rank' => 2]);
        $this->createAssignment($objective, $first, ['rank' => 1, 'status' => AssignmentStatus::Approved]);
        $this->createAssignment($objective, $released, ['rank' => 3, 'status' => AssignmentStatus::Released]);

        $this->counter($target)
            ->assertOk()
            ->assertJsonPath('data.items.0.assigned_nation_ids', [$first->id])
            ->assertJsonCount(2, 'data.items.0.recommended_nations')
            ->assertJsonPath('data.items.0.recommended_nations.0.id', $first->id)
            ->assertJsonPath('data.items.0.recommended_nations.1.id', $second->id)
            ->assertJsonPath(
                'data.items.0.deep_link_path',
                route('admin.milcom.counters', ['objective' => $objective->id], absolute: false),
            );
    }

    public function test_manager_link_opens_the_plan_when_a_plan_covers_the_target(): void
    {
        $this->grantPermissions($this->actor, ['manage-war-room']);
        $target = Nation::factory()->create();
        $operation = $this->createMilcomOperation(['status' => OperationStatus::Active]);
        $this->createMilcomObjective($operation, $target, ['status' => ObjectiveStatus::Engaged]);

        $this->counter($target)
            ->assertOk()
            ->assertJsonPath(
                'data.items.0.deep_link_path',
                route('admin.milcom.plans.show', ['operation' => $operation->id], absolute: false),
            );
    }

    public function test_unassigned_member_without_war_permission_learns_nothing_about_the_counter(): void
    {
        $target = Nation::factory()->create();
        $objective = $this->counterObjective($target);
        $this->createAssignment($objective, $this->nation, ['status' => AssignmentStatus::Proposed]);

        $this->counter($target)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'counter_not_found')
            ->assertJsonMissingPath('data')
            ->assertJsonPath('meta.contract_version', 1);
    }

    public function test_viewer_gets_ranked_available_members_when_no_counter_exists(): void
    {
        $this->grantPermissions($this->actor, ['view-wars']);
        $target = $this->withMilitary(Nation::factory()->create(['score' => 1000, 'num_cities' => 10]), 100);
        $weaker = $this->memberNation(['score' => 1000, 'num_cities' => 10], 50);
        $stronger = $this->memberNation(['score' => 1000, 'num_cities' => 10], 200);
        $this->memberNation(['score' => 9000, 'num_cities' => 10], 200);
        $this->memberNation(['score' => 1000, 'num_cities' => 10, 'offensive_wars_count' => 6], 200);
        $this->memberNation(['score' => 1000, 'num_cities' => 10, 'alliance_position' => 'APPLICANT'], 200);
        $this->withMilitary(Nation::factory()->create(['alliance_id' => 888, 'score' => 1000]), 200);

        $response = $this->counter($target)
            ->assertOk()
            ->assertJsonPath('data.items.0.id', null)
            ->assertJsonPath('data.items.0.status', 'suggested')
            ->assertJsonPath('data.items.0.target.id', $target->id)
            ->assertJsonPath('data.items.0.team_size', 2)
            ->assertJsonPath('data.items.0.assigned_nation_ids', [])
            ->assertJsonPath(
                'data.items.0.deep_link_path',
                route('defense.counters', ['nation' => $target->id], absolute: false),
            );

        $this->assertSame(
            [$stronger->id, $weaker->id],
            array_column($response->json('data.items.0.recommended_nations'), 'id'),
        );
    }

    public function test_suggestions_are_limited_to_five_members(): void
    {
        $this->grantPermissions($this->actor, ['view-wars']);
        $target = $this->withMilitary(Nation::factory()->create(['score' => 1000, 'num_cities' => 10]), 100);

        foreach (range(1, 6) as $unused) {
            $this->memberNation(['score' => 1000, 'num_cities' => 10], 100);
        }

        $this->counter($target)->assertOk()->assertJsonCount(5, 'data.items.0.recommended_nations');
    }

    public function test_viewer_is_told_when_no_member_can_counter(): void
    {
        $this->grantPermissions($this->actor, ['view-wars']);
        $target = $this->withMilitary(Nation::factory()->create(['score' => 1000]), 100);

        $this->counter($target)
            ->assertOk()
            ->assertJsonPath('data.items.0.status', 'no_available_members')
            ->assertJsonPath('data.items.0.recommended_nations', []);
    }

    public function test_former_member_with_war_permission_gets_no_suggestions(): void
    {
        $this->grantPermissions($this->actor, ['view-wars']);
        $this->nation->forceFill(['alliance_id' => 888])->save();
        $target = $this->withMilitary(Nation::factory()->create(['score' => 1000]), 100);
        $this->memberNation(['score' => 1000], 100);

        $this->counter($target)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'counter_not_found')
            ->assertJsonMissingPath('data');
    }

    public function test_closed_and_unaccepted_federated_objectives_are_not_active_counters(): void
    {
        $this->grantPermissions($this->actor, ['manage-war-room']);
        $closedTarget = Nation::factory()->create();
        $this->counterObjective($closedTarget, ['status' => ObjectiveStatus::Completed]);
        $federatedTarget = Nation::factory()->create();
        $this->createMilcomObjective(
            $this->createMilcomOperation(['federation_action_required' => true]),
            $federatedTarget,
        );

        $this->counter($closedTarget)->assertNotFound();
        $this->counter($federatedTarget)->assertNotFound();
    }

    private function counter(Nation $target): TestResponse
    {
        return $this->withHeaders($this->headers())->getJson(self::ENDPOINT.'?nation_id='.$target->id);
    }

    private function counterObjective(Nation $target, array $attributes = []): MilcomObjective
    {
        return $this->createMilcomObjective(
            $this->createMilcomOperation(['type' => OperationType::Counter]),
            $target,
            ['desired_team_depth' => 3, 'minimum_team_depth' => 3, ...$attributes],
        );
    }

    private function memberNation(array $attributes = [], int $units = 100): Nation
    {
        return $this->withMilitary(Nation::factory()->create([
            'alliance_id' => 777,
            'alliance_position' => 'MEMBER',
            'vacation_mode_turns' => 0,
            'offensive_wars_count' => 0,
            'defensive_wars_count' => 0,
            'color' => 'blue',
            ...$attributes,
        ]), $units);
    }

    private function withMilitary(Nation $nation, int $units): Nation
    {
        NationMilitary::query()->updateOrCreate(['nation_id' => $nation->id], [
            'soldiers' => $units,
            'tanks' => $units,
            'aircraft' => $units,
            'ships' => $units,
            'missiles' => 0,
            'nukes' => 0,
            'spies' => 0,
        ]);

        return $nation;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return $this->signedDiscordInteractionHeaders(
            'war-counter-test-key',
            self::GUILD_ID,
            self::DISCORD_ID,
            '345678901234567890',
            'war',
        );
    }
}
