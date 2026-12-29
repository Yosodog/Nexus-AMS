<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Models\MemberTransfer;

class MemberTransferEndpointsTest extends AccountsApiTestCase
{
    public function test_a_member_lists_the_transfers_they_sent_and_received(): void
    {
        [$user, $account] = $this->createMember(940001, ['money' => 500]);
        [$friend, $friendAccount] = $this->createMember(940002, ['money' => 500]);
        [$stranger, $strangerAccount] = $this->createMember(940003, ['money' => 500]);

        $this->travelTo(now()->subMinutes(5));
        $incoming = $this->createPendingMemberTransfer($friend, $friendAccount, $account, 40);
        $this->travelBack();
        $outgoing = $this->createPendingMemberTransfer($user, $account, $friendAccount, 75);
        $outgoing->forceFill(['status' => MemberTransfer::STATUS_CANCELED, 'canceled_at' => now(), 'canceled_by' => $user->id])->save();
        $this->createPendingMemberTransfer($stranger, $strangerAccount, $friendAccount, 999);
        $token = $this->createApiToken($user, ['accounts:read']);

        $response = $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $outgoing->id)
            ->assertJsonPath('data.1.id', $incoming->id);

        $this->assertSame([
            'id' => $incoming->id,
            'status' => 'pending',
            'direction' => 'incoming',
            'from' => [
                'nation_id' => 940002,
                'nation_name' => $friendAccount->nation->nation_name,
                'leader_name' => $friendAccount->nation->leader_name,
                'account_id' => $friendAccount->id,
                'account_name' => 'Primary',
            ],
            'to' => [
                'nation_id' => 940001,
                'nation_name' => $account->nation->nation_name,
                'leader_name' => $account->nation->leader_name,
                'account_id' => $account->id,
                'account_name' => 'Primary',
            ],
            'resources' => $this->balances(40),
            'created_at' => $incoming->created_at->toIso8601String(),
            'accepted_at' => null,
            'declined_at' => null,
            'canceled_at' => null,
        ], $response->json('data.1'));

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers?direction=outgoing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $outgoing->id)
            ->assertJsonPath('data.0.direction', 'outgoing')
            ->assertJsonPath('data.0.status', 'canceled');

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers?direction=incoming&status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $incoming->id);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers?status=accepted')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers?direction=sideways&status=lost')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['direction', 'status']);
    }

    public function test_the_recipient_accepts_a_transfer(): void
    {
        [$sender, $senderAccount] = $this->createMember(940004, ['money' => 400]);
        [$recipient, $recipientAccount] = $this->createMember(940005, ['money' => 50]);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 125);

        $this->withApiToken($recipient, ['accounts:write'])
            ->postJson("/api/v1/member-transfers/{$transfer->id}/accept")
            ->assertOk()
            ->assertJsonPath('data.id', $transfer->id)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.direction', 'incoming')
            ->assertJsonPath('data.resources.money', 125)
            ->assertJsonPath('data.accepted_at', $transfer->refresh()->accepted_at->toIso8601String());

        $this->assertSame(175.0, (float) $recipientAccount->refresh()->money);
        $this->assertDatabaseHas('transactions', [
            'from_account_id' => $senderAccount->id,
            'to_account_id' => $recipientAccount->id,
            'transaction_type' => 'member_transfer',
            'money' => 125,
            'is_pending' => 0,
        ]);
    }

    public function test_the_recipient_declines_a_transfer_and_the_sender_is_refunded(): void
    {
        [$sender, $senderAccount] = $this->createMember(940006, ['money' => 300]);
        [$recipient, $recipientAccount] = $this->createMember(940007);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 90);

        $this->withApiToken($recipient, ['accounts:write'])
            ->postJson("/api/v1/member-transfers/{$transfer->id}/decline")
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->assertSame(390.0, (float) $senderAccount->refresh()->money);
        $this->assertSame(0.0, (float) $recipientAccount->refresh()->money);
        $this->assertNotNull($transfer->refresh()->declined_at);
    }

    public function test_the_sender_cancels_a_transfer_and_is_refunded(): void
    {
        [$sender, $senderAccount] = $this->createMember(940008, ['money' => 300]);
        [, $recipientAccount] = $this->createMember(940009);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 60);

        $this->withApiToken($sender, ['accounts:write'])
            ->postJson("/api/v1/member-transfers/{$transfer->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.direction', 'outgoing');

        $this->assertSame(360.0, (float) $senderAccount->refresh()->money);
        $this->assertSame($sender->id, $transfer->refresh()->canceled_by);
    }

    public function test_a_transfer_between_other_members_answers_404(): void
    {
        [$sender, $senderAccount] = $this->createMember(940010, ['money' => 300]);
        [, $recipientAccount] = $this->createMember(940011);
        [$outsider] = $this->createMember(940012);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 60);
        $token = $this->createApiToken($outsider, ['accounts:read', 'accounts:write']);

        foreach (['accept', 'decline', 'cancel'] as $action) {
            $this->withPlainApiToken($token)
                ->postJson("/api/v1/member-transfers/{$transfer->id}/{$action}")
                ->assertNotFound();
        }

        $this->withPlainApiToken($token)->postJson('/api/v1/member-transfers/999999/accept')->assertNotFound();
        $this->withPlainApiToken($token)->getJson('/api/v1/member-transfers')->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame(MemberTransfer::STATUS_PENDING, $transfer->refresh()->status);
        $this->assertSame(300.0, (float) $senderAccount->refresh()->money);
        $this->assertSame(0.0, (float) $recipientAccount->refresh()->money);
    }

    public function test_only_the_right_party_can_act_and_only_while_the_transfer_is_pending(): void
    {
        [$sender, $senderAccount] = $this->createMember(940013, ['money' => 300]);
        [$recipient, $recipientAccount] = $this->createMember(940014);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 60);
        $senderToken = $this->createApiToken($sender, ['accounts:write']);
        $recipientToken = $this->createApiToken($recipient, ['accounts:write']);

        $this->withPlainApiToken($senderToken)
            ->postJson("/api/v1/member-transfers/{$transfer->id}/accept")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'You are not allowed to accept this transfer.');

        $this->withPlainApiToken($senderToken)
            ->postJson("/api/v1/member-transfers/{$transfer->id}/decline")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You are not allowed to decline this transfer.');

        $this->withPlainApiToken($recipientToken)
            ->postJson("/api/v1/member-transfers/{$transfer->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You are not allowed to cancel this transfer.');

        $this->assertSame(MemberTransfer::STATUS_PENDING, $transfer->refresh()->status);

        $this->withPlainApiToken($recipientToken)->postJson("/api/v1/member-transfers/{$transfer->id}/accept")->assertOk();

        $this->withPlainApiToken($recipientToken)
            ->postJson("/api/v1/member-transfers/{$transfer->id}/accept")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This transfer is no longer pending.');

        $this->withPlainApiToken($senderToken)
            ->postJson("/api/v1/member-transfers/{$transfer->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This transfer is no longer pending.');

        $this->assertSame(60.0, (float) $recipientAccount->refresh()->money);
        $this->assertSame(300.0, (float) $senderAccount->refresh()->money);
    }

    public function test_a_frozen_destination_account_cannot_accept(): void
    {
        [$sender, $senderAccount] = $this->createMember(940015, ['money' => 300]);
        [$recipient, $recipientAccount] = $this->createMember(940016, frozen: true);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 60);

        $this->withApiToken($recipient, ['accounts:write'])
            ->postJson("/api/v1/member-transfers/{$transfer->id}/accept")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The destination account is frozen. Transfers are disabled.');

        $this->assertSame(MemberTransfer::STATUS_PENDING, $transfer->refresh()->status);
        $this->assertSame(0.0, (float) $recipientAccount->refresh()->money);
    }

    public function test_a_member_searches_for_recipients_in_the_alliance(): void
    {
        [$user] = $this->createMember(940017);
        [, $allyAccount] = $this->createMember(940018);
        $allyAccount->nation->forceFill(['nation_name' => 'Zephyr Republic', 'leader_name' => 'Marlowe'])->save();
        $this->createAccount(940018, 'Frozen vault', frozen: true);
        [, $outsiderAccount] = $this->createMember(940019, allianceId: 999);
        $outsiderAccount->nation->forceFill(['nation_name' => 'Zephyr Outsiders'])->save();
        $token = $this->createApiToken($user, ['accounts:read']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers/recipients?query=Zephyr')
            ->assertOk()
            ->assertExactJson([
                'data' => [[
                    'nation_id' => 940018,
                    'nation_name' => 'Zephyr Republic',
                    'leader_name' => 'Marlowe',
                    'accounts' => [['id' => $allyAccount->id, 'name' => 'Primary']],
                ]],
            ]);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers/recipients?query=940018')
            ->assertOk()
            ->assertJsonPath('data.0.nation_id', 940018);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers/recipients?query=Z')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['query' => 'Search for at least 2 characters.']);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers/recipients')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('query');

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/member-transfers/recipients?query=Zephyr&limit=26')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('limit');
    }

    public function test_someone_outside_the_alliance_cannot_search_for_recipients(): void
    {
        [$outsider] = $this->createMember(940020, allianceId: 999);
        $this->createMember(940021);

        $this->withApiToken($outsider, ['accounts:read'])
            ->getJson('/api/v1/member-transfers/recipients?query=Nation')
            ->assertForbidden();
    }

    public function test_scopes_are_enforced(): void
    {
        [$sender, $senderAccount] = $this->createMember(940022, ['money' => 300]);
        [$recipient, $recipientAccount] = $this->createMember(940023);
        $transfer = $this->createPendingMemberTransfer($sender, $senderAccount, $recipientAccount, 60);
        $readOnly = $this->createApiToken($recipient, ['accounts:read']);
        $unrelated = $this->createApiToken($recipient, ['profile:read']);

        foreach (['/api/v1/member-transfers', '/api/v1/member-transfers/recipients?query=Nation'] as $uri) {
            $this->withPlainApiToken($unrelated)
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'accounts:read');
        }

        foreach (['accept', 'decline', 'cancel'] as $action) {
            $this->withPlainApiToken($readOnly)
                ->postJson("/api/v1/member-transfers/{$transfer->id}/{$action}")
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'accounts:write');
        }

        $this->assertSame(MemberTransfer::STATUS_PENDING, $transfer->refresh()->status);
    }
}
