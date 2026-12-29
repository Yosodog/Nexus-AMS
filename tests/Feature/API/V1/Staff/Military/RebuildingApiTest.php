<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Nation;
use App\Models\RebuildingEstimate;
use App\Models\RebuildingIneligibility;
use App\Models\RebuildingRequest;
use App\Models\RebuildingTier;
use App\Notifications\RebuildingNotification;
use App\Services\PWHealthService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class RebuildingApiTest extends StaffMilitaryApiTestCase
{
    private const CYCLE = 3;

    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setRebuildingEnabled(true);
        SettingService::setRebuildingCycleId(self::CYCLE);
        $this->enableDangerousEndpoints();
    }

    public function test_every_rebuilding_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.rebuilding.');
    }

    public function test_index_shows_the_cycle_tiers_pending_requests_and_member_rows(): void
    {
        $tier = $this->tier();
        [$pending, $nation, $account] = $this->request(['estimated_amount' => 180000, 'note' => 'Need help']);
        $this->request(['status' => 'approved', 'pending_key' => null, 'approved_amount' => 90000, 'approved_at' => now()]);
        $this->request(['status' => 'denied', 'pending_key' => null, 'denied_at' => now()]);
        $this->request(['cycle_id' => 2, 'status' => 'expired', 'pending_key' => null]);
        $applicant = $this->memberNation(['alliance_position' => 'APPLICANT', 'leader_name' => 'Applicant']);
        $excluded = $this->memberNation(['leader_name' => 'Excluded']);
        $flag = RebuildingIneligibility::query()->create(['cycle_id' => self::CYCLE, 'nation_id' => $excluded->id, 'reason' => 'Left mid-war']);
        RebuildingEstimate::query()->create([
            'cycle_id' => self::CYCLE,
            'nation_id' => $nation->id,
            'city_count' => 5,
            'tier_id' => $tier->id,
            'target_infrastructure' => 1700,
            'estimated_amount' => 180000,
            'calculated_at' => now(),
        ]);

        $response = $this->withApiToken($this->staff(['view-rebuilding']), [self::READ])
            ->getJson('/api/v1/admin/rebuilding')
            ->assertOk()
            ->assertJsonPath('data.cycle.id', self::CYCLE)
            ->assertJsonPath('data.cycle.enabled', true)
            ->assertJsonPath('data.cycle.estimates_refreshed_at', null)
            ->assertJsonPath('data.stats.estimated_total', 180000)
            ->assertJsonPath('data.stats.estimated_nations', 1)
            ->assertJsonPath('data.stats.sent_total', 90000)
            ->assertJsonPath('data.stats.estimated_but_unsent', 90000)
            ->assertJsonPath('data.stats.pending_requests', 1)
            ->assertJsonPath('data.stats.approved_requests', 1)
            ->assertJsonPath('data.stats.denied_requests', 1)
            ->assertJsonPath('data.stats.approval_rate_percent', 50)
            ->assertJsonPath('data.stats.average_approved_payout', 90000)
            ->assertJsonPath('data.stats.applicant_nations', 1)
            ->assertJsonPath('data.stats.ineligible_nations', 1)
            ->assertJsonCount(1, 'data.tiers')
            ->assertJsonPath('data.tiers.0.id', $tier->id)
            ->assertJsonPath('data.tiers.0.requirements', ['urban_planning'])
            ->assertJsonCount(1, 'data.pending_requests')
            ->assertJsonPath('data.pending_requests.0.id', $pending->id)
            ->assertJsonPath('data.pending_requests.0.nation.leader_name', $nation->leader_name)
            ->assertJsonPath('data.pending_requests.0.account_id', $account->id)
            ->assertJsonPath('data.pending_requests.0.account_name', 'Primary')
            ->assertJsonPath('data.pending_requests.0.tier_name', 'Standard')
            ->assertJsonPath('data.pending_requests.0.estimated_amount', 180000)
            ->assertJsonPath('data.pending_requests.0.note', 'Need help')
            ->assertJsonCount(1, 'data.ineligible')
            ->assertJsonPath('data.ineligible.0.id', $flag->id)
            ->assertJsonPath('data.ineligible.0.nation.leader_name', 'Excluded')
            ->assertJsonPath('data.ineligible.0.reason', 'Left mid-war');

        $rows = collect($response->json('data.nations'))->keyBy('nation_id');

        $this->assertSame('pending', $rows[$nation->id]['status']);
        $this->assertSame(180000, $rows[$nation->id]['estimated_amount']);
        $this->assertTrue($rows[$applicant->id]['is_applicant']);
        $this->assertSame('not_applied', $rows[$applicant->id]['status']);
        $this->assertTrue($rows[$excluded->id]['is_ineligible']);
        $this->assertSame(
            ['nation_id', 'leader_name', 'city_count', 'estimated_amount', 'status', 'is_applicant', 'is_vacation_mode', 'is_ineligible'],
            array_keys($rows[$nation->id]),
        );
        $this->assertSame(['cycle', 'stats', 'tiers', 'pending_requests', 'ineligible', 'nations'], array_keys($response->json('data')));
        $this->assertSame(
            [
                'id', 'cycle_id', 'status', 'nation_id', 'nation', 'account_id', 'account_name', 'tier_id', 'tier_name',
                'city_count', 'target_infrastructure', 'estimated_amount', 'approved_amount', 'note', 'review_note',
                'approved_at', 'denied_at', 'expired_at', 'created_at',
            ],
            array_keys($response->json('data.pending_requests.0')),
        );
    }

    public function test_requests_lists_the_current_cycle_with_a_status_filter(): void
    {
        [$pending] = $this->request();
        [$approved] = $this->request(['status' => 'approved', 'pending_key' => null, 'approved_amount' => 90000, 'approved_at' => now()]);
        $this->request(['cycle_id' => 2, 'status' => 'expired', 'pending_key' => null]);
        $admin = $this->staff(['view-rebuilding']);

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/rebuilding/requests')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('data.1.id', $pending->id)
            ->assertJsonPath('meta.cycle_id', self::CYCLE)
            ->assertJsonPath('meta.total', 2);

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/rebuilding/requests?status=approved&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('data.0.approved_amount', 90000)
            ->assertJsonPath('meta.per_page', 5);

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/rebuilding/requests?status=paid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_rebuilding_endpoints_need_their_scopes_and_permissions(): void
    {
        $tier = $this->tier();
        [$request, $nation, $account] = $this->request();
        $flag = RebuildingIneligibility::query()->create(['cycle_id' => self::CYCLE, 'nation_id' => $this->memberNation()->id]);
        $tierPayload = ['min_city_count' => 11, 'max_city_count' => 20, 'target_infrastructure' => 2000, 'is_active' => true];

        $this->assertStaffGate('GET', '/api/v1/admin/rebuilding', self::READ, 'view-rebuilding');
        $this->assertStaffGate('GET', '/api/v1/admin/rebuilding/requests', self::READ, 'view-rebuilding');
        $this->assertStaffGate('POST', "/api/v1/admin/rebuilding/requests/{$request->id}/approve", self::WRITE, 'manage-rebuilding', [], $this->idempotencyKey('gate'));
        $this->assertStaffGate('POST', "/api/v1/admin/rebuilding/requests/{$request->id}/deny", self::WRITE, 'manage-rebuilding');
        $this->assertStaffGate('POST', '/api/v1/admin/rebuilding/tiers', self::WRITE, 'manage-rebuilding', $tierPayload);
        $this->assertStaffGate('PUT', "/api/v1/admin/rebuilding/tiers/{$tier->id}", self::WRITE, 'manage-rebuilding', $tierPayload);
        $this->assertStaffGate('DELETE', "/api/v1/admin/rebuilding/tiers/{$tier->id}", self::WRITE, 'manage-rebuilding');
        $this->assertStaffGate('POST', '/api/v1/admin/rebuilding/ineligible', self::WRITE, 'manage-rebuilding', ['nation_id' => $nation->id]);
        $this->assertStaffGate('DELETE', "/api/v1/admin/rebuilding/ineligible/{$flag->id}", self::WRITE, 'manage-rebuilding');
        $this->assertStaffGate('POST', '/api/v1/admin/rebuilding/refresh-estimates', self::WRITE, 'manage-rebuilding');

        // Seeing rebuilding is not enough to decide it.
        $this->withApiToken($this->staff(['view-rebuilding']), [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey('viewer'))
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('rebuilding_tiers', 1);
        $this->assertDatabaseHas('rebuilding_ineligibilities', ['id' => $flag->id]);
        $this->assertDatabaseMissing('rebuilding_ineligibilities', ['nation_id' => $nation->id]);
    }

    public function test_approving_credits_the_account_once_and_records_it(): void
    {
        [$request, $nation, $account] = $this->request(['estimated_amount' => 180000]);
        $admin = $this->staff(['manage-rebuilding']);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson(
                "/api/v1/admin/rebuilding/requests/{$request->id}/approve",
                ['approved_amount' => 225000, 'review_note' => 'Validated losses'],
                $this->idempotencyKey(),
            )
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.approved_amount', 225000)
            ->assertJsonPath('data.review_note', 'Validated losses');

        $request->refresh();

        $this->assertSame('approved', $request->status);
        $this->assertNull($request->pending_key);
        $this->assertSame($admin->id, $request->approved_by);
        $this->assertNotNull($request->approved_at);
        $this->assertSame(225000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
        $this->assertDatabaseHas('manual_transactions', ['account_id' => $account->id, 'admin_id' => $admin->id, 'money' => 225000]);

        $log = AuditLog::query()->where('action', 'rebuilding_approved')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(225000, data_get($log->context, 'data.amount'));

        Notification::assertSentTo($nation, RebuildingNotification::class);

        // The same key replays the stored answer; a new key is told the request is no longer pending. Neither pays again.
        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson(
                "/api/v1/admin/rebuilding/requests/{$request->id}/approve",
                ['approved_amount' => 225000, 'review_note' => 'Validated losses'],
                $this->idempotencyKey(),
            )
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey('second-key'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Only pending requests can be approved.']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/deny")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Only pending requests can be denied.']);

        $this->assertSame(225000.0, (float) $account->fresh()->money);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_approving_without_an_amount_pays_the_estimate(): void
    {
        [$request, , $account] = $this->request(['estimated_amount' => 180000.4]);

        $this->withApiToken($this->staff(['manage-rebuilding']), [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.approved_amount', 180000);

        $this->assertSame(180000.0, (float) $account->fresh()->money);
    }

    public function test_approval_is_refused_without_an_idempotency_key_or_with_a_bad_amount(): void
    {
        [$request, , $account] = $this->request();
        $admin = $this->staff(['manage-rebuilding']);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", ['approved_amount' => 500])
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson(
                "/api/v1/admin/rebuilding/requests/{$request->id}/approve",
                ['approved_amount' => -1, 'review_note' => str_repeat('x', 256)],
                $this->idempotencyKey('bad'),
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['approved_amount', 'review_note']);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson('/api/v1/admin/rebuilding/requests/999999/approve', [], $this->idempotencyKey('missing'))
            ->assertNotFound();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approval_is_refused_when_the_nation_is_no_longer_eligible(): void
    {
        [$request, $nation, $account] = $this->request();
        $admin = $this->staff(['manage-rebuilding']);
        RebuildingIneligibility::query()->create(['cycle_id' => self::CYCLE, 'nation_id' => $nation->id]);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey('ineligible'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Nation is marked ineligible for this rebuilding cycle.']);

        RebuildingIneligibility::query()->delete();
        $nation->update(['vacation_mode_turns' => 12]);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey('vacation'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Vacation mode nations are not eligible for rebuilding.']);

        $nation->update(['vacation_mode_turns' => 0]);
        [$second, $paidNation, $paidAccount] = $this->request();
        RebuildingRequest::query()->create([
            'cycle_id' => self::CYCLE,
            'nation_id' => $paidNation->id,
            'account_id' => $paidAccount->id,
            'tier_id' => $second->tier_id,
            'city_count_snapshot' => 5,
            'target_infrastructure_snapshot' => 1700,
            'estimated_amount' => 100,
            'approved_amount' => 100,
            'status' => 'approved',
            'pending_key' => null,
            'approved_at' => now(),
        ]);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$second->id}/approve", [], $this->idempotencyKey('already-paid'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Nation has already received rebuilding this cycle.']);

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertSame(0.0, (float) $paidAccount->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_staff_cannot_decide_their_own_request_without_the_bypass_permission(): void
    {
        [$request, $nation, $account] = $this->request();
        $self = $this->staff(['manage-rebuilding'], ['nation_id' => $nation->id]);

        $this->withApiToken($self, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", ['approved_amount' => 200000], $this->idempotencyKey('self'))
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve your own rebuilding request.');

        $this->withApiToken($self, [self::WRITE])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/deny")
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot deny your own rebuilding request.');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        [$otherRequest, $otherNation, $otherAccount] = $this->request(['estimated_amount' => 4000]);
        $bypass = $this->staff(['manage-rebuilding', 'bypass-self-restrictions'], ['nation_id' => $otherNation->id]);

        $this->withApiToken($bypass, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$otherRequest->id}/approve", [], $this->idempotencyKey('bypass'))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(4000.0, (float) $otherAccount->fresh()->money);
    }

    public function test_decisions_are_blocked_while_the_game_api_is_down(): void
    {
        [$request, , $account] = $this->request();
        $admin = $this->staff(['manage-rebuilding']);
        Cache::put(PWHealthService::CACHE_KEY_STATUS, false, 600);

        $approve = $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/approve", [], $this->idempotencyKey('pw-down'));
        $deny = $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/deny");

        $approve->assertStatus(503)->assertJsonPath('code', 'game_api_unavailable');
        $deny->assertStatus(503)->assertJsonPath('code', 'game_api_unavailable');
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_denying_closes_the_request_without_paying(): void
    {
        [$request, $nation, $account] = $this->request();
        $admin = $this->staff(['manage-rebuilding']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/rebuilding/requests/{$request->id}/deny", ['review_note' => 'Not eligible this cycle'])
            ->assertOk()
            ->assertJsonPath('data.status', 'denied')
            ->assertJsonPath('data.review_note', 'Not eligible this cycle')
            ->assertJsonPath('data.approved_amount', null);

        $request->refresh();

        $this->assertSame('denied', $request->status);
        $this->assertNull($request->pending_key);
        $this->assertSame($admin->id, $request->denied_by);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertTrue(AuditLog::query()->where('action', 'rebuilding_denied')->where('actor_id', $admin->id)->exists());
        Notification::assertSentTo($nation, RebuildingNotification::class);
    }

    public function test_tiers_can_be_created_changed_and_deleted_without_overlapping(): void
    {
        $existing = $this->tier();
        $admin = $this->staff(['manage-rebuilding']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/tiers', ['min_city_count' => 5, 'max_city_count' => 15, 'target_infrastructure' => 2000, 'is_active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['min_city_count' => 'City range overlaps an existing active rebuilding tier.']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/tiers', ['max_city_count' => 3, 'requirements' => ['moon_base']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['min_city_count', 'target_infrastructure', 'requirements.0']);

        $response = $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/tiers', [
                'name' => 'Whales',
                'min_city_count' => 11,
                'max_city_count' => null,
                'target_infrastructure' => 2200.5,
                'is_active' => true,
                'requirements' => ['urban_planning', 'advanced_urban_planning'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Whales')
            ->assertJsonPath('data.min_city_count', 11)
            ->assertJsonPath('data.max_city_count', null)
            ->assertJsonPath('data.target_infrastructure', 2200.5)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.requirements', ['urban_planning', 'advanced_urban_planning']);

        $this->assertSame(
            ['id', 'name', 'min_city_count', 'max_city_count', 'target_infrastructure', 'is_active', 'requirements'],
            array_keys($response->json('data')),
        );
        $tierId = $response->json('data.id');

        // Leaving is_active out stores the tier inactive, exactly like an unticked box on the admin page.
        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/rebuilding/tiers/{$tierId}", ['name' => 'Whales', 'min_city_count' => 21, 'target_infrastructure' => 2500])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.max_city_count', null);
        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/rebuilding/tiers/{$tierId}", ['name' => 'Big', 'min_city_count' => 21, 'max_city_count' => 30, 'target_infrastructure' => 2500, 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.id', $tierId)
            ->assertJsonPath('data.name', 'Big')
            ->assertJsonPath('data.min_city_count', 21)
            ->assertJsonPath('data.max_city_count', 30)
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.requirements', []);

        $this->withApiToken($admin, [self::WRITE])
            ->putJson("/api/v1/admin/rebuilding/tiers/{$tierId}", ['min_city_count' => 8, 'max_city_count' => 30, 'target_infrastructure' => 2500, 'is_active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('min_city_count');

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/rebuilding/tiers/{$tierId}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $tierId, 'deleted' => true]]);
        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/rebuilding/tiers/{$tierId}")
            ->assertNotFound();

        $this->assertDatabaseMissing('rebuilding_tiers', ['id' => $tierId]);
        $this->assertDatabaseHas('rebuilding_tiers', ['id' => $existing->id]);
    }

    public function test_a_nation_can_be_marked_ineligible_and_restored(): void
    {
        $tier = $this->tier();
        $nation = $this->memberNation(['leader_name' => 'Excluded']);
        RebuildingEstimate::query()->create([
            'cycle_id' => self::CYCLE,
            'nation_id' => $nation->id,
            'city_count' => 5,
            'tier_id' => $tier->id,
            'target_infrastructure' => 1700,
            'estimated_amount' => 180000,
            'calculated_at' => now(),
        ]);
        $admin = $this->staff(['manage-rebuilding']);

        $response = $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/ineligible', ['nation_id' => $nation->id, 'reason' => 'Left mid-war'])
            ->assertCreated()
            ->assertJsonPath('data.cycle_id', self::CYCLE)
            ->assertJsonPath('data.nation_id', $nation->id)
            ->assertJsonPath('data.nation.leader_name', 'Excluded')
            ->assertJsonPath('data.reason', 'Left mid-war');
        $flagId = $response->json('data.id');

        $this->assertSame(['id', 'cycle_id', 'nation_id', 'nation', 'reason', 'created_at'], array_keys($response->json('data')));
        $this->assertDatabaseHas('rebuilding_ineligibilities', ['id' => $flagId, 'created_by' => $admin->id]);
        $this->assertDatabaseMissing('rebuilding_estimates', ['nation_id' => $nation->id]);
        $this->assertTrue(AuditLog::query()->where('action', 'rebuilding_marked_ineligible')->where('actor_id', $admin->id)->exists());

        // Marking the same nation again updates the reason instead of adding a second flag.
        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/ineligible', ['nation_id' => $nation->id, 'reason' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('data.id', $flagId)
            ->assertJsonPath('data.reason', 'Updated');
        $this->assertDatabaseCount('rebuilding_ineligibilities', 1);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/ineligible', ['nation_id' => 99999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nation_id');

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/rebuilding/ineligible/{$flagId}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $flagId, 'deleted' => true]]);

        $this->assertDatabaseCount('rebuilding_ineligibilities', 0);
        $this->assertDatabaseHas('rebuilding_estimates', ['cycle_id' => self::CYCLE, 'nation_id' => $nation->id]);
        $this->assertTrue(AuditLog::query()->where('action', 'rebuilding_ineligible_cleared')->exists());

        $this->withApiToken($admin, [self::WRITE])
            ->deleteJson("/api/v1/admin/rebuilding/ineligible/{$flagId}")
            ->assertNotFound();
    }

    public function test_estimates_can_be_refreshed(): void
    {
        $this->tier();
        $eligible = $this->memberNation();
        $this->memberNation(['alliance_position' => 'APPLICANT']);
        $this->memberNation(['alliance_id' => $this->alliance()->id]);
        $admin = $this->staff(['manage-rebuilding']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/refresh-estimates')
            ->assertOk()
            ->assertExactJson(['data' => ['cycle_id' => self::CYCLE, 'estimates' => 1]]);

        $this->assertDatabaseHas('rebuilding_estimates', ['cycle_id' => self::CYCLE, 'nation_id' => $eligible->id]);
        $this->assertNotNull(SettingService::getRebuildingLastEstimateRefreshAt());

        $this->withApiToken($admin, [self::WRITE])
            ->postJson('/api/v1/admin/rebuilding/refresh-estimates', ['cycle_id' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cycle_id');
    }

    public function test_the_rebuilding_switch_and_reset_are_not_on_the_api(): void
    {
        [$request] = $this->request();
        $admin = $this->staff(['view-rebuilding', 'manage-rebuilding']);

        $this->withApiToken($admin, [self::READ, self::WRITE])->postJson('/api/v1/admin/rebuilding/toggle')->assertNotFound();
        $this->withApiToken($admin, [self::READ, self::WRITE])->postJson('/api/v1/admin/rebuilding/reset')->assertNotFound();

        $this->assertTrue(SettingService::isRebuildingEnabled());
        $this->assertSame(self::CYCLE, SettingService::getRebuildingCycleId());
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_the_admin_page_still_renders_and_saves_tiers_from_the_shared_logic(): void
    {
        [$request, $nation] = $this->request(['note' => 'Page note']);
        $admin = $this->staff(['view-rebuilding', 'manage-rebuilding']);

        $this->actingAs($admin, 'web')
            ->get(route('admin.rebuilding.index'))
            ->assertOk()
            ->assertSee($nation->leader_name)
            ->assertSee('Page note');

        $this->actingAs($admin, 'web')
            ->post(route('admin.rebuilding.tiers.store'), [
                'name' => 'Web tier',
                'min_city_count' => 11,
                'max_city_count' => 20,
                'target_infrastructure' => 2000,
                'is_active' => '1',
                'requirements' => ['urban_planning'],
            ])
            ->assertSessionHas('alert-type', 'success');

        $tier = RebuildingTier::query()->where('name', 'Web tier')->firstOrFail();
        $this->assertTrue($tier->is_active);
        $this->assertSame(['urban_planning'], $tier->requirements);

        $this->actingAs($admin, 'web')
            ->put(route('admin.rebuilding.tiers.update', $tier), [
                'name' => 'Web tier',
                'min_city_count' => 11,
                'max_city_count' => 25,
                'target_infrastructure' => 2100,
            ])
            ->assertSessionHas('alert-type', 'success');

        $tier->refresh();
        $this->assertFalse($tier->is_active);
        $this->assertSame(25, $tier->max_city_count);
        $this->assertSame([], $tier->requirements);
    }

    private function tier(): RebuildingTier
    {
        return RebuildingTier::query()->firstOrCreate(
            ['name' => 'Standard'],
            [
                'min_city_count' => 1,
                'max_city_count' => 10,
                'target_infrastructure' => 1700,
                'is_active' => true,
                'requirements' => ['urban_planning'],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: RebuildingRequest, 1: Nation, 2: Account}
     */
    private function request(array $attributes = []): array
    {
        $nation = $this->memberNation();
        $account = $this->account($nation);

        $request = RebuildingRequest::query()->create([
            'cycle_id' => self::CYCLE,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'tier_id' => $this->tier()->id,
            'city_count_snapshot' => 5,
            'target_infrastructure_snapshot' => 1700,
            'estimated_amount' => 180000,
            'status' => 'pending',
            'pending_key' => 1,
            ...$attributes,
        ]);

        return [$request, $nation, $account];
    }
}
