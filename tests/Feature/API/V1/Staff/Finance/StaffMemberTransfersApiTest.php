<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Models\Account;
use App\Models\MemberTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffMemberTransfersApiTest extends FeatureTestCase
{
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useAlliance();
    }

    public function test_a_member_transfer_is_shown_with_both_parties(): void
    {
        [$sender, $fromNation, $fromAccount] = $this->memberWithAccount(['money' => 400]);
        [, $toNation, $toAccount] = $this->memberWithAccount();
        $transfer = $this->pendingTransfer($sender, $fromAccount, $toAccount, 100);

        $response = $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->getJson("/api/v1/admin/member-transfers/{$transfer->id}")
            ->assertOk();

        $this->assertSame([
            'id' => $transfer->id,
            'status' => 'pending',
            'resources' => [
                'money' => 100, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
                'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0,
            ],
            'from_account' => ['id' => $fromAccount->id, 'name' => 'Primary'],
            'to_account' => ['id' => $toAccount->id, 'name' => 'Primary'],
            'from_nation' => ['id' => $fromNation->id, 'nation_name' => $fromNation->nation_name, 'leader_name' => $fromNation->leader_name],
            'to_nation' => ['id' => $toNation->id, 'nation_name' => $toNation->nation_name, 'leader_name' => $toNation->leader_name],
            'created_by' => ['id' => $sender->id, 'name' => $sender->name],
            'accepted_at' => null,
            'declined_at' => null,
            'canceled_at' => null,
            'canceled_by' => null,
            'created_at' => $transfer->created_at->toIso8601String(),
        ], $response->json('data'));
    }

    public function test_canceling_refunds_the_sender_like_the_admin_page(): void
    {
        [$sender, , $fromAccount] = $this->memberWithAccount(['money' => 400]);
        [, , $toAccount] = $this->memberWithAccount();
        $transfer = $this->pendingTransfer($sender, $fromAccount, $toAccount, 100);
        $manager = $this->staff(['manage-accounts']);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/member-transfers/{$transfer->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.id', $transfer->id)
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.canceled_by', $manager->id);

        $transfer->refresh();
        $this->assertSame(MemberTransfer::STATUS_CANCELED, $transfer->status);
        $this->assertSame($manager->id, $transfer->canceled_by);
        $this->assertSame(500.0, (float) $fromAccount->fresh()->money);
        $this->assertSame(0.0, (float) $toAccount->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member_transfer_canceled', 'actor_id' => $manager->id]);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/member-transfers/{$transfer->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'This transfer is no longer pending.');

        $this->assertSame(500.0, (float) $fromAccount->fresh()->money);
    }

    public function test_member_transfers_need_the_manage_permission_and_the_matching_scope(): void
    {
        [$sender, , $fromAccount] = $this->memberWithAccount(['money' => 400]);
        [, , $toAccount] = $this->memberWithAccount();
        $transfer = $this->pendingTransfer($sender, $fromAccount, $toAccount, 100);
        $uri = "/api/v1/admin/member-transfers/{$transfer->id}";

        $this->withApiToken($this->staff(['view-accounts']), [self::READ])->getJson($uri)->assertForbidden();
        $this->withApiToken($sender, [self::READ, self::WRITE])->getJson($uri)->assertForbidden();
        $this->withApiToken($this->staff(['manage-accounts']), [self::WRITE])->getJson($uri)
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
        $this->withApiToken($this->staff(['view-accounts']), [self::WRITE])->postJson("{$uri}/cancel")->assertForbidden();
        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])->postJson("{$uri}/cancel")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->getJson('/api/v1/admin/member-transfers/999999')
            ->assertNotFound();

        $this->assertSame(MemberTransfer::STATUS_PENDING, $transfer->fresh()->status);
        $this->assertSame(400.0, (float) $fromAccount->fresh()->money);
    }

    private function pendingTransfer(User $sender, Account $fromAccount, Account $toAccount, int $money): MemberTransfer
    {
        return MemberTransfer::query()->create([
            'from_account_id' => $fromAccount->id,
            'to_account_id' => $toAccount->id,
            'from_nation_id' => $fromAccount->nation_id,
            'to_nation_id' => $toAccount->nation_id,
            'created_by' => $sender->id,
            'status' => MemberTransfer::STATUS_PENDING,
            'money' => $money,
        ]);
    }
}
