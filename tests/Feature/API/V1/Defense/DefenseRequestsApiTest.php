<?php

namespace Tests\Feature\API\V1\Defense;

use App\Enums\BlockadeReliefStatus;
use App\Models\BlockadeReliefRequest;
use App\Models\IntelReport;
use App\Models\RebuildingRequest;
use App\Models\RebuildingTier;
use App\Models\WarAidRequest;
use App\Services\SettingService;

class DefenseRequestsApiTest extends DefenseApiTestCase
{
    private const INTEL_REPORT = 'Your spies gathered intelligence about Example Nation. Example Nation has $1,000.00, 2 coal, 3 oil, 4 uranium, 5 lead, 6 iron, 7 bauxite, 8 gasoline, 9 munitions, 10 steel, 11 aluminum and 12 food. The operation cost you $50. 2 of your spies were captured.';

    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setWarAidEnabled(true);
        SettingService::setRebuildingEnabled(true);
        SettingService::setRebuildingCycleId(3);
    }

    public function test_war_aid_index_lists_only_the_callers_requests_with_context(): void
    {
        [$user, $nation] = $this->member();
        [, $otherNation] = $this->member();
        $account = $this->account($nation);
        $enemy = $this->nation();
        $war = $this->war($enemy, $nation, ['war_type' => 'RAID']);
        $this->war($enemy, $otherNation);

        $own = WarAidRequest::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'note' => 'Frontline support',
            'money' => 125000,
            'food' => 450,
            'status' => 'pending',
            'pending_key' => 1,
        ]);
        WarAidRequest::query()->create([
            'nation_id' => $otherNation->id,
            'account_id' => $this->account($otherNation)->id,
            'note' => 'Someone else',
            'money' => 999,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/war-aid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.account_id', $account->id)
            ->assertJsonPath('data.0.note', 'Frontline support')
            ->assertJsonPath('data.0.resources.money', 125000)
            ->assertJsonPath('data.0.resources.food', 450)
            ->assertJsonPath('data.0.resources.coal', 0)
            ->assertJsonPath('meta.enabled', true)
            ->assertJsonPath('meta.has_pending_request', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'meta.active_wars')
            ->assertJsonPath('meta.active_wars.0.id', $war->id)
            ->assertJsonPath('meta.active_wars.0.war_type', 'RAID')
            ->assertJsonPath('meta.active_wars.0.attacker.id', $enemy->id)
            ->assertJsonPath('meta.active_wars.0.defender.id', $nation->id);

        $this->assertSame(
            ['id', 'status', 'account_id', 'note', 'resources', 'approved_at', 'denied_at', 'created_at'],
            array_keys($response->json('data.0')),
        );
        $this->assertArrayNotHasKey('pending_key', $response->json('data.0'));
    }

    public function test_war_aid_endpoints_need_their_scopes_and_an_idempotency_key(): void
    {
        [$user, $nation] = $this->member();
        $account = $this->account($nation);
        $payload = ['account_id' => $account->id, 'note' => 'Need aid', 'money' => 1000];

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/defense/war-aid')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'defense:read');

        $this->withApiToken($user, ['defense:read'])
            ->postJson('/api/v1/defense/war-aid', $payload, $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'defense:write');

        $this->withApiToken($user, ['defense:write'])
            ->postJson('/api/v1/defense/war-aid', $payload)
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertDatabaseCount('war_aid_requests', 0);
    }

    public function test_member_can_request_war_aid_and_a_retry_does_not_create_a_second_request(): void
    {
        [$user, $nation] = $this->member();
        $account = $this->account($nation);
        $payload = ['account_id' => $account->id, 'note' => 'Frontline support', 'money' => 125000, 'food' => 450];
        $token = $this->createApiToken($user, ['defense:write']);

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', $payload, $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.account_id', $account->id)
            ->assertJsonPath('data.resources.money', 125000)
            ->assertJsonPath('data.resources.food', 450);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', $payload, $this->idempotencyKey())
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('war_aid_requests', 1);
        $this->assertDatabaseHas('war_aid_requests', [
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'note' => 'Frontline support',
            'money' => 125000,
            'food' => 450,
            'status' => 'pending',
            'pending_key' => 1,
        ]);
    }

    public function test_war_aid_refuses_the_same_things_the_website_refuses(): void
    {
        [$user, $nation] = $this->member();
        [, $otherNation] = $this->member();
        $account = $this->account($nation);
        $foreignAccount = $this->account($otherNation);
        $token = $this->createApiToken($user, ['defense:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', ['account_id' => $account->id, 'money' => -5], $this->idempotencyKey('k-invalid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['note', 'money']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', ['account_id' => $foreignAccount->id, 'note' => 'Not mine'], $this->idempotencyKey('k-foreign'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.account_id.0', 'You do not own the selected account.');

        WarAidRequest::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'note' => 'Existing',
            'money' => 1000,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', ['account_id' => $account->id, 'note' => 'Again'], $this->idempotencyKey('k-duplicate'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.pending.0', 'You already have a pending war aid request.');

        SettingService::setWarAidEnabled(false);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/war-aid', ['account_id' => $account->id, 'note' => 'Closed'], $this->idempotencyKey('k-disabled'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'war_aid_disabled');

        $this->assertDatabaseCount('war_aid_requests', 1);
    }

    public function test_applicants_cannot_request_war_aid(): void
    {
        [$user, $nation] = $this->member(['alliance_position' => 'APPLICANT']);
        $account = $this->account($nation);

        $this->withApiToken($user, ['defense:write'])
            ->postJson('/api/v1/defense/war-aid', ['account_id' => $account->id, 'note' => 'Please'], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('errors.alliance.0', 'Applicants are not eligible for financial aid.');

        $this->assertDatabaseCount('war_aid_requests', 0);
    }

    public function test_accounts_without_a_synced_nation_cannot_use_nation_requests(): void
    {
        $user = $this->createVerifiedUser(['nation_id' => 987654]);

        foreach (['/api/v1/defense/war-aid', '/api/v1/defense/rebuilding'] as $path) {
            $this->withApiToken($user, ['defense:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('message', 'Your account is not linked to a nation.');

        }

        [, $otherNation] = $this->member(['num_cities' => 5]);
        $foreignAccount = $this->account($otherNation);

        foreach (['/api/v1/defense/war-aid', '/api/v1/defense/rebuilding'] as $path) {
            $this->withApiToken($user, ['defense:write'])
                ->postJson($path, ['account_id' => $foreignAccount->id, 'note' => 'No nation'], $this->idempotencyKey('no-nation-'.md5($path)))
                ->assertForbidden()
                ->assertJsonPath('message', 'Your account is not linked to a nation.');
        }

        $this->assertDatabaseCount('war_aid_requests', 0);
        $this->assertDatabaseCount('rebuilding_requests', 0);
    }

    public function test_rebuilding_index_shows_the_estimate_and_only_the_callers_requests(): void
    {
        [$user, $nation] = $this->member(['num_cities' => 5]);
        [, $otherNation] = $this->member(['num_cities' => 5]);
        $tier = $this->tier();

        $own = $this->rebuildingRequest($nation->id, $this->account($nation)->id, $tier->id, 'approved', null);
        $this->rebuildingRequest($otherNation->id, $this->account($otherNation)->id, $tier->id, 'pending', 1);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/rebuilding')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.cycle_id', 3)
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.city_count', 5)
            ->assertJsonPath('data.0.target_infrastructure', 1700)
            ->assertJsonPath('data.0.estimated_amount', 100000)
            ->assertJsonPath('meta.enabled', true)
            ->assertJsonPath('meta.cycle_id', 3)
            ->assertJsonPath('meta.estimate.eligible', false)
            ->assertJsonPath('meta.estimate.reason', 'Nation has already received rebuilding this cycle.')
            ->assertJsonPath('meta.estimate.city_count', 5)
            ->assertJsonPath('meta.estimate.tier.id', $tier->id)
            ->assertJsonPath('meta.estimate.tier.name', 'Standard');

        $this->assertSame(
            [
                'id', 'cycle_id', 'status', 'account_id', 'city_count', 'target_infrastructure', 'estimated_amount',
                'approved_amount', 'note', 'approved_at', 'denied_at', 'expired_at', 'created_at',
            ],
            array_keys($response->json('data.0')),
        );
    }

    public function test_member_can_request_rebuilding_once(): void
    {
        [$user, $nation] = $this->member(['num_cities' => 5]);
        $account = $this->account($nation);
        $tier = $this->tier();
        $token = $this->createApiToken($user, ['defense:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id, 'note' => 'After the war'])
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id, 'note' => 'After the war'], $this->idempotencyKey('rebuild-1'))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.cycle_id', 3)
            ->assertJsonPath('data.account_id', $account->id)
            ->assertJsonPath('data.note', 'After the war');

        $this->assertDatabaseHas('rebuilding_requests', [
            'cycle_id' => 3,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'tier_id' => $tier->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id], $this->idempotencyKey('rebuild-2'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.rebuilding.0', 'You already have a pending rebuilding request.');

        $this->assertDatabaseCount('rebuilding_requests', 1);
    }

    public function test_rebuilding_refuses_when_closed_ineligible_or_invalid(): void
    {
        [$user, $nation] = $this->member(['num_cities' => 5]);
        [, $otherNation] = $this->member(['num_cities' => 5]);
        $account = $this->account($nation);
        $foreignAccount = $this->account($otherNation);
        $token = $this->createApiToken($user, ['defense:write']);

        $this->withApiToken($user, ['defense:read'])
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id], $this->idempotencyKey('r-scope'))
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', [], $this->idempotencyKey('r-invalid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id], $this->idempotencyKey('r-no-tier'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.rebuilding.0', 'No rebuilding tier configured for your city count.');

        $this->tier();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $foreignAccount->id], $this->idempotencyKey('r-foreign'))
            ->assertNotFound();

        SettingService::setRebuildingEnabled(false);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/rebuilding', ['account_id' => $account->id], $this->idempotencyKey('r-closed'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.rebuilding.0', 'Rebuilding is currently closed.');

        $this->assertDatabaseCount('rebuilding_requests', 0);
    }

    public function test_intel_reports_can_be_listed_and_filtered_by_nation(): void
    {
        [$user] = $this->member();
        $target = $this->nation(['nation_name' => 'Example Nation']);
        $other = $this->nation(['nation_name' => 'Quiet Nation']);

        $report = IntelReport::query()->create([
            'nation_id' => $target->id,
            'nation_name' => 'Example Nation',
            'user_id' => $user->id,
            'money' => 1000,
            'coal' => 2,
            'operation_cost' => 50,
            'spies_captured' => 2,
            'was_detected' => true,
            'source' => 'web',
            'raw_text' => 'raw example',
            'hash' => hash('sha256', 'one'),
        ]);
        IntelReport::query()->create([
            'nation_id' => $other->id,
            'nation_name' => 'Quiet Nation',
            'money' => 5,
            'source' => 'discord',
            'raw_text' => 'raw quiet',
            'hash' => hash('sha256', 'two'),
        ]);

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/intel')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.nation', null);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/intel?nation_id='.$target->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $report->id)
            ->assertJsonPath('data.0.nation_id', $target->id)
            ->assertJsonPath('data.0.nation_name', 'Example Nation')
            ->assertJsonPath('data.0.resources.money', 1000)
            ->assertJsonPath('data.0.resources.coal', 2)
            ->assertJsonPath('data.0.operation_cost', 50)
            ->assertJsonPath('data.0.spies_captured', 2)
            ->assertJsonPath('data.0.was_detected', true)
            ->assertJsonPath('data.0.source', 'web')
            ->assertJsonPath('data.0.submitted_by', $user->name)
            ->assertJsonPath('data.0.raw_text', 'raw example')
            ->assertJsonPath('meta.nation.id', $target->id);

        $this->assertSame(
            [
                'id', 'nation_id', 'nation_name', 'resources', 'operation_cost', 'spies_captured', 'was_detected',
                'source', 'submitted_by', 'raw_text', 'created_at', 'updated_at',
            ],
            array_keys($response->json('data.0')),
        );

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/intel?nation_id=424242')
            ->assertNotFound()
            ->assertJsonPath('code', 'nation_not_found');

        $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/intel?nation_id=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nation_id']);

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/defense/intel')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_member_can_submit_an_intel_report_and_a_duplicate_returns_the_existing_one(): void
    {
        [$user] = $this->member();
        $target = $this->nation(['nation_name' => 'Example Nation']);
        $token = $this->createApiToken($user, ['defense:write']);

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/intel', ['report' => self::INTEL_REPORT])
            ->assertCreated()
            ->assertJsonPath('data.nation_id', $target->id)
            ->assertJsonPath('data.nation_name', 'Example Nation')
            ->assertJsonPath('data.resources.money', 1000)
            ->assertJsonPath('data.resources.food', 12)
            ->assertJsonPath('data.spies_captured', 2)
            ->assertJsonPath('data.source', 'api')
            ->assertJsonPath('data.submitted_by', $user->name);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/intel', ['report' => self::INTEL_REPORT])
            ->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('intel_reports', 1);
        $this->assertDatabaseHas('intel_reports', ['user_id' => $user->id, 'source' => 'api']);
    }

    public function test_intel_submission_is_validated_and_needs_the_write_scope(): void
    {
        [$user] = $this->member();

        $this->withApiToken($user, ['defense:read'])
            ->postJson('/api/v1/defense/intel', ['report' => self::INTEL_REPORT])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->withApiToken($user, ['defense:write'])
            ->postJson('/api/v1/defense/intel', ['report' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['report']);

        $this->withApiToken($user, ['defense:write'])
            ->postJson('/api/v1/defense/intel', ['report' => 'This text is long enough but is not a spy report at all.'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'intel_report_unreadable');

        $this->assertDatabaseCount('intel_reports', 0);
    }

    public function test_blockade_relief_index_shows_wars_own_requests_and_claimable_requests(): void
    {
        [$user, $nation] = $this->member(['score' => 1000], withDiscord: true);
        [$otherUser, $otherNation] = $this->member(['score' => 1000], withDiscord: true);
        $blockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $otherBlockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $war = $this->war($blockader, $nation);
        $otherWar = $this->war($otherBlockader, $otherNation);

        $own = $this->reliefRequest($nation->id, $war->id, $blockader->id);
        $claimable = $this->reliefRequest($otherNation->id, $otherWar->id, $otherBlockader->id, ['note' => 'Break it please']);

        $response = $this->withApiToken($user, ['defense:read'])
            ->getJson('/api/v1/defense/blockade-relief')
            ->assertOk()
            ->assertJsonCount(1, 'data.blockaded_wars')
            ->assertJsonPath('data.blockaded_wars.0.id', $war->id)
            ->assertJsonPath('data.blockaded_wars.0.naval_blockade', $blockader->id)
            ->assertJsonCount(1, 'data.requests')
            ->assertJsonPath('data.requests.0.id', $own->id)
            ->assertJsonPath('data.requests.0.status', 'pending')
            ->assertJsonPath('data.requests.0.is_active', true)
            ->assertJsonPath('data.requests.0.requester.id', $nation->id)
            ->assertJsonPath('data.requests.0.blockading_nation.id', $blockader->id)
            ->assertJsonPath('data.requests.0.claimed_by', null)
            ->assertJsonFragment(['id' => $claimable->id, 'note' => 'Break it please']);

        $available = collect($response->json('data.available_requests'))->firstWhere('id', $claimable->id);
        $this->assertSame($otherNation->id, $available['requester']['id']);
        $this->assertSame($otherBlockader->id, $available['blockading_nation']['id']);

        $this->assertSame(
            [
                'id', 'war_id', 'status', 'is_active', 'note', 'deadline_at', 'requester', 'blockading_nation_id',
                'blockading_nation', 'claimed_by', 'claimed_at', 'resolved_at', 'cancelled_at', 'expired_at',
                'resolution_reason', 'created_at',
            ],
            array_keys($response->json('data.requests.0')),
        );
        $this->assertArrayNotHasKey('pending_key', $response->json('data.requests.0'));

        $this->withApiToken($otherUser, ['accounts:read'])
            ->getJson('/api/v1/defense/blockade-relief')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_member_can_open_one_blockade_relief_request_per_war(): void
    {
        [$user, $nation] = $this->member(['score' => 1000], withDiscord: true);
        $blockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $war = $this->war($blockader, $nation);
        $token = $this->createApiToken($user, ['defense:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/blockade-relief', ['war_id' => $war->id, 'note' => 'Need a naval break', 'deadline_hours' => 4])
            ->assertCreated()
            ->assertJsonPath('data.war_id', $war->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.note', 'Need a naval break')
            ->assertJsonPath('data.requester.id', $nation->id)
            ->assertJsonPath('data.blockading_nation.id', $blockader->id);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/defense/blockade-relief', ['war_id' => $war->id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pending.0', 'You already have an active blockade relief request for this war.');

        $this->assertDatabaseCount('blockade_relief_requests', 1);
        $this->assertDatabaseHas('blockade_relief_requests', [
            'requester_nation_id' => $nation->id,
            'war_id' => $war->id,
            'pending_key' => 1,
        ]);
    }

    public function test_blockade_relief_request_is_validated_like_the_website(): void
    {
        [$user, $nation] = $this->member(['score' => 1000], withDiscord: true);
        [$unlinkedUser, $unlinkedNation] = $this->member(['score' => 1000]);
        [, $otherNation] = $this->member(['score' => 1000], withDiscord: true);
        $blockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $notBlockaded = $this->war($blockader, $nation, ['naval_blockade' => null]);
        $someoneElsesWar = $this->war($blockader, $otherNation);
        $unlinkedWar = $this->war($blockader, $unlinkedNation);

        $this->withApiToken($user, ['defense:read'])
            ->postJson('/api/v1/defense/blockade-relief', ['war_id' => $notBlockaded->id])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->withApiToken($user, ['defense:write'])
            ->postJson('/api/v1/defense/blockade-relief', ['deadline_hours' => 48])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['war_id', 'deadline_hours']);

        foreach ([$notBlockaded, $someoneElsesWar] as $war) {
            $this->withApiToken($user, ['defense:write'])
                ->postJson('/api/v1/defense/blockade-relief', ['war_id' => $war->id])
                ->assertUnprocessable()
                ->assertJsonPath('errors.war_id.0', 'The selected active war does not currently have your nation blockaded.');
        }

        $this->withApiToken($unlinkedUser, ['defense:write'])
            ->postJson('/api/v1/defense/blockade-relief', ['war_id' => $unlinkedWar->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership']);

        $this->assertDatabaseCount('blockade_relief_requests', 0);
    }

    public function test_eligible_member_can_claim_and_only_the_requester_can_cancel(): void
    {
        [$requesterUser, $requester] = $this->member(['score' => 1000], withDiscord: true);
        [$helperUser, $helper] = $this->member(['score' => 1000], withDiscord: true);
        $blockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $relief = $this->reliefRequest($requester->id, $this->war($blockader, $requester)->id, $blockader->id);

        $this->withApiToken($helperUser, ['defense:read'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/claim")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->withApiToken($helperUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/cancel")
            ->assertNotFound();

        $this->withApiToken($helperUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/claim")
            ->assertOk()
            ->assertJsonPath('data.id', $relief->id)
            ->assertJsonPath('data.status', 'claimed')
            ->assertJsonPath('data.claimed_by.id', $helper->id);

        $this->withApiToken($helperUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/claim")
            ->assertUnprocessable()
            ->assertJsonPath('errors.claim.0', 'This relief request is no longer available to claim.');

        $this->withApiToken($requesterUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.resolution_reason', 'requester_cancelled');

        $this->withApiToken($requesterUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Only an active relief request may be cancelled.');

        $this->withApiToken($requesterUser, ['defense:write'])
            ->postJson('/api/v1/defense/blockade-relief/999999/claim')
            ->assertNotFound();

        $this->assertDatabaseHas('blockade_relief_requests', [
            'id' => $relief->id,
            'status' => BlockadeReliefStatus::Cancelled->value,
            'pending_key' => null,
        ]);
    }

    public function test_a_member_who_cannot_reach_the_blockader_cannot_claim(): void
    {
        [, $requester] = $this->member(['score' => 1000], withDiscord: true);
        [$farUser] = $this->member(['score' => 100000], withDiscord: true);
        $blockader = $this->nation(['score' => 1000], ['ships' => 30]);
        $relief = $this->reliefRequest($requester->id, $this->war($blockader, $requester)->id, $blockader->id);

        $this->withApiToken($farUser, ['defense:write'])
            ->postJson("/api/v1/defense/blockade-relief/{$relief->id}/claim")
            ->assertUnprocessable()
            ->assertJsonPath('errors.claim.0', 'You are not currently eligible to take this blockade relief request.');

        $this->withApiToken($farUser, ['defense:read'])
            ->getJson('/api/v1/defense/blockade-relief')
            ->assertOk()
            ->assertJsonCount(0, 'data.available_requests');

        $this->assertSame(BlockadeReliefStatus::Pending, $relief->fresh()->status);
    }

    public function test_every_defense_request_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(
            'api.v1.defense.war-aid.',
            'api.v1.defense.rebuilding.',
            'api.v1.defense.intel.',
            'api.v1.defense.blockade-relief.',
        );
    }

    private function tier(): RebuildingTier
    {
        return RebuildingTier::query()->create([
            'name' => 'Standard',
            'min_city_count' => 1,
            'max_city_count' => 10,
            'target_infrastructure' => 1700,
            'is_active' => true,
            'requirements' => [],
        ]);
    }

    private function rebuildingRequest(int $nationId, int $accountId, int $tierId, string $status, ?int $pendingKey): RebuildingRequest
    {
        return RebuildingRequest::query()->create([
            'cycle_id' => 3,
            'nation_id' => $nationId,
            'account_id' => $accountId,
            'tier_id' => $tierId,
            'city_count_snapshot' => 5,
            'target_infrastructure_snapshot' => 1700,
            'estimated_amount' => 100000,
            'status' => $status,
            'pending_key' => $pendingKey,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function reliefRequest(int $requesterNationId, int $warId, int $blockadingNationId, array $attributes = []): BlockadeReliefRequest
    {
        return BlockadeReliefRequest::query()->create([
            'requester_nation_id' => $requesterNationId,
            'war_id' => $warId,
            'blockading_nation_id' => $blockadingNationId,
            'status' => BlockadeReliefStatus::Pending,
            'pending_key' => 1,
            'deadline_at' => now()->addHours(6),
            ...$attributes,
        ]);
    }
}
