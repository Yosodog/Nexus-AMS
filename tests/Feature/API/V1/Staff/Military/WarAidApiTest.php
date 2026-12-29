<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Nation;
use App\Models\WarAidRequest;
use App\Notifications\WarAidNotification;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\PWHealthService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class WarAidApiTest extends StaffMilitaryApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setWarAidEnabled(true);
        $this->enableDangerousEndpoints();
    }

    public function test_every_war_aid_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.war-aid.');
    }

    public function test_index_lists_requests_newest_first_with_filters_and_page_state(): void
    {
        [$pending, $nation, $account] = $this->pendingRequest(['money' => 125000, 'food' => 450, 'note' => 'Frontline support']);
        [$approved] = $this->pendingRequest(['status' => 'approved', 'pending_key' => null, 'approved_at' => now(), 'money' => 5]);
        [$denied] = $this->pendingRequest(['status' => 'denied', 'pending_key' => null, 'denied_at' => now()]);
        $admin = $this->staff(['view-war-aid']);

        $response = $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/war-aid')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $denied->id)
            ->assertJsonPath('data.2.id', $pending->id)
            ->assertJsonPath('data.2.status', 'pending')
            ->assertJsonPath('data.2.nation_id', $nation->id)
            ->assertJsonPath('data.2.nation.leader_name', $nation->leader_name)
            ->assertJsonPath('data.2.account_id', $account->id)
            ->assertJsonPath('data.2.account_name', 'Primary')
            ->assertJsonPath('data.2.note', 'Frontline support')
            ->assertJsonPath('data.2.resources.money', 125000)
            ->assertJsonPath('data.2.resources.food', 450)
            ->assertJsonPath('data.2.resources.coal', 0)
            ->assertJsonPath('meta.enabled', true)
            ->assertJsonPath('meta.pending_count', 1)
            ->assertJsonPath('meta.total', 3);

        $this->assertSame(
            [
                'id', 'status', 'nation_id', 'nation', 'account_id', 'account_name', 'note', 'resources',
                'approved_at', 'denied_at', 'created_at',
            ],
            array_keys($response->json('data.2')),
        );
        $this->assertSame(
            ['money', 'coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'],
            array_keys($response->json('data.2.resources')),
        );

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/war-aid?status=approved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id);

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/war-aid?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.last_page', 3);

        $this->withApiToken($admin, [self::READ])
            ->getJson('/api/v1/admin/war-aid?status=paid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_war_aid_endpoints_need_their_scopes_and_permissions(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000]);

        $this->assertStaffGate('GET', '/api/v1/admin/war-aid', self::READ, 'view-war-aid');
        $this->assertStaffGate('POST', "/api/v1/admin/war-aid/{$request->id}/approve", self::WRITE, 'manage-war-aid', [], $this->idempotencyKey('gate-approve'));
        $this->assertStaffGate('POST', "/api/v1/admin/war-aid/{$request->id}/deny", self::WRITE, 'manage-war-aid');

        // Seeing war aid is not enough to decide it.
        $this->withApiToken($this->staff(['view-war-aid']), [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", [], $this->idempotencyKey('gate-viewer'))
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approving_credits_the_account_once_and_records_it(): void
    {
        [$request, $nation, $account] = $this->pendingRequest(['money' => 1000, 'food' => 10]);
        $admin = $this->staff(['manage-war-aid']);
        $membership = $this->createMock(AuthoritativeNationMembershipService::class);
        $membership->expects($this->once())->method('validate')->with($nation->id);
        $this->app->instance(AuthoritativeNationMembershipService::class, $membership);

        $response = $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => 250000, 'food' => 500, 'steel' => 0], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.resources.money', 250000)
            ->assertJsonPath('data.resources.food', 500)
            ->assertJsonPath('data.resources.steel', 0);

        $this->assertNotNull($response->json('data.approved_at'));

        $request->refresh();
        $account->refresh();

        $this->assertSame('approved', $request->status);
        $this->assertNull($request->pending_key);
        $this->assertSame(250000.0, (float) $account->money);
        $this->assertSame(500.0, (float) $account->food);
        $this->assertDatabaseCount('manual_transactions', 1);
        $this->assertDatabaseHas('manual_transactions', ['account_id' => $account->id, 'admin_id' => $admin->id, 'money' => 250000]);

        $log = AuditLog::query()->where('action', 'war_aid_approved')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame(250000, data_get($log->context, 'data.resources.money'));

        Notification::assertSentTo(
            $nation,
            WarAidNotification::class,
            fn (WarAidNotification $notification): bool => $notification->status === 'approved',
        );

        // The same key replays the stored answer; a new key is told the request is no longer pending. Neither pays again.
        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => 250000, 'food' => 500, 'steel' => 0], $this->idempotencyKey())
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.status', 'approved');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => 250000], $this->idempotencyKey('second-key'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Only pending war aid requests can be approved.']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/deny")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['request' => 'Only pending war aid requests can be denied.']);

        $this->assertSame(250000.0, (float) $account->fresh()->money);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_resources_left_out_of_an_approval_are_paid_as_requested(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000, 'food' => 10, 'steel' => 7]);

        $this->withApiToken($this->staff(['manage-war-aid']), [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['food' => 0, 'steel' => null], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.resources.money', 1000)
            ->assertJsonPath('data.resources.food', 0)
            ->assertJsonPath('data.resources.steel', 7);

        $account->refresh();

        $this->assertSame(1000.0, (float) $account->money);
        $this->assertSame(0.0, (float) $account->food);
        $this->assertSame(7.0, (float) $account->steel);
        $this->assertDatabaseHas('war_aid_requests', ['id' => $request->id, 'money' => 1000, 'food' => 0, 'steel' => 7, 'status' => 'approved']);
    }

    public function test_approval_is_refused_without_an_idempotency_key_or_with_bad_amounts(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000]);
        $admin = $this->staff(['manage-war-aid']);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => 500])
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => -5, 'food' => 1.5, 'steel' => 'lots'], $this->idempotencyKey('bad-amounts'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['money', 'food', 'steel']);

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson('/api/v1/admin/war-aid/999999/approve', [], $this->idempotencyKey('missing'))
            ->assertNotFound();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_staff_cannot_decide_their_own_request_without_the_bypass_permission(): void
    {
        [$request, $nation, $account] = $this->pendingRequest(['money' => 1000]);
        $self = $this->staff(['manage-war-aid'], ['nation_id' => $nation->id]);

        $this->withApiToken($self, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", ['money' => 50000], $this->idempotencyKey('self-approve'))
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve your own war aid request.');

        $this->withApiToken($self, [self::WRITE])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/deny")
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot deny your own war aid request.');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, $request->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        [$otherRequest, $otherNation, $otherAccount] = $this->pendingRequest(['money' => 2000]);
        $bypass = $this->staff(['manage-war-aid', 'bypass-self-restrictions'], ['nation_id' => $otherNation->id]);

        $this->withApiToken($bypass, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$otherRequest->id}/approve", [], $this->idempotencyKey('bypass-approve'))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(2000.0, (float) $otherAccount->fresh()->money);
    }

    public function test_approval_is_refused_when_the_member_left_the_alliance(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000]);
        $membership = $this->createStub(AuthoritativeNationMembershipService::class);
        $membership->method('validate')->willThrowException(ValidationException::withMessages([
            'alliance' => 'The recipient nation is no longer a member of the alliance.',
        ]));
        $this->app->instance(AuthoritativeNationMembershipService::class, $membership);

        $this->withApiToken($this->staff(['manage-war-aid']), [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", [], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance');

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_decisions_are_blocked_while_the_game_api_is_down(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000]);
        $admin = $this->staff(['manage-war-aid']);
        Cache::put(PWHealthService::CACHE_KEY_STATUS, false, 600);

        $approve = $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", [], $this->idempotencyKey('pw-down'));
        $deny = $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/deny");

        $approve->assertStatus(503)->assertJsonPath('code', 'game_api_unavailable');
        $deny->assertStatus(503)->assertJsonPath('code', 'game_api_unavailable');
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_denying_closes_the_request_without_paying(): void
    {
        [$request, $nation, $account] = $this->pendingRequest(['money' => 1000]);
        $admin = $this->staff(['manage-war-aid']);

        $this->withApiToken($admin, [self::WRITE])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'denied');

        $request->refresh();

        $this->assertSame('denied', $request->status);
        $this->assertNull($request->pending_key);
        $this->assertNotNull($request->denied_at);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertTrue(AuditLog::query()->where('action', 'war_aid_denied')->where('actor_id', $admin->id)->exists());

        Notification::assertSentTo(
            $nation,
            WarAidNotification::class,
            fn (WarAidNotification $notification): bool => $notification->status === 'denied',
        );

        $this->withApiToken($admin, [self::WRITE, self::PAYOUTS])
            ->postJson("/api/v1/admin/war-aid/{$request->id}/approve", [], $this->idempotencyKey('after-deny'))
            ->assertUnprocessable();

        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_the_war_aid_switch_is_not_on_the_api(): void
    {
        $this->withApiToken($this->staff(['view-war-aid', 'manage-war-aid']), [self::READ, self::WRITE])
            ->postJson('/api/v1/admin/war-aid/toggle')
            ->assertNotFound();

        $this->assertTrue(SettingService::isWarAidEnabled());
    }

    public function test_the_admin_page_still_approves_through_the_shared_request(): void
    {
        [$request, , $account] = $this->pendingRequest(['money' => 1000]);
        $admin = $this->staff(['view-war-aid', 'manage-war-aid']);

        $this->actingAs($admin, 'web')->get(route('admin.war-aid'))->assertOk();

        $this->actingAs($admin, 'web')
            ->from(route('admin.war-aid'))
            ->patch(route('admin.war-aid.approve', ['WarAidRequest' => $request->id]), ['money' => -1])
            ->assertRedirect(route('admin.war-aid'))
            ->assertSessionHasErrors('money');

        $this->actingAs($admin, 'web')
            ->from(route('admin.war-aid'))
            ->patch(route('admin.war-aid.approve', ['WarAidRequest' => $request->id]), ['money' => 750])
            ->assertRedirect(route('admin.war-aid'))
            ->assertSessionHas('alert-type', 'success');

        $this->assertSame(750.0, (float) $account->fresh()->money);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: WarAidRequest, 1: Nation, 2: Account}
     */
    private function pendingRequest(array $attributes = []): array
    {
        $nation = $this->memberNation();
        $account = $this->account($nation);

        $request = WarAidRequest::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'note' => 'Support needed',
            'status' => 'pending',
            'pending_key' => 1,
            ...$attributes,
        ]);

        return [$request, $nation, $account];
    }
}
