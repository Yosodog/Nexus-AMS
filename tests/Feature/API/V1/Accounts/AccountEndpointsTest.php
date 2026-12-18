<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Models\Account;
use App\Models\DepositRequest;
use App\Models\DirectDepositEnrollment;

class AccountEndpointsTest extends AccountsApiTestCase
{
    public function test_every_accounts_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.accounts.', 'api.v1.member-transfers.', 'api.v1.account-statements.');
    }

    public function test_a_member_reads_one_of_their_accounts(): void
    {
        [$user, $account] = $this->createMember(910001, ['money' => 1500.5, 'food' => 20]);

        $this->withApiToken($user, ['accounts:read'])
            ->getJson("/api/v1/accounts/{$account->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $account->id,
                    'name' => 'Primary',
                    'nation_id' => 910001,
                    'frozen' => false,
                    'balances' => $this->balances(1500.5, ['food' => 20]),
                    'created_at' => $account->created_at->toIso8601String(),
                    'updated_at' => $account->updated_at->toIso8601String(),
                ],
            ]);
    }

    public function test_reading_needs_the_accounts_read_scope(): void
    {
        [$user, $account] = $this->createMember(910002);

        $this->withApiToken($user, ['profile:read'])
            ->getJson("/api/v1/accounts/{$account->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:read');

        $this->withApiToken($user, ['profile:read'])
            ->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_another_members_account_and_a_deleted_account_answer_404(): void
    {
        [$user, $account] = $this->createMember(910003);
        [, $foreign] = $this->createMember(910004, ['money' => 999]);
        $deleted = $this->createAccount(910003, 'Closed');
        $deleted->delete();

        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)->getJson("/api/v1/accounts/{$foreign->id}")->assertNotFound();
        $this->withPlainApiToken($token)->getJson("/api/v1/accounts/{$foreign->id}/transactions")->assertNotFound();
        $this->withPlainApiToken($token)->deleteJson("/api/v1/accounts/{$foreign->id}")->assertNotFound();
        $this->withPlainApiToken($token)->getJson("/api/v1/accounts/{$deleted->id}")->assertNotFound();
        $this->withPlainApiToken($token)->getJson('/api/v1/accounts/999999')->assertNotFound();

        $this->assertNotSoftDeleted('accounts', ['id' => $foreign->id]);
        $this->assertNotSoftDeleted('accounts', ['id' => $account->id]);
    }

    public function test_an_account_that_lost_its_nation_belongs_to_nobody(): void
    {
        [$user] = $this->createMember(910015);
        $orphan = new Account;
        $orphan->name = 'Orphan';
        $orphan->money = 500;
        $orphan->save();

        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)->getJson("/api/v1/accounts/{$orphan->id}")->assertNotFound();
        $this->withPlainApiToken($token)->deleteJson("/api/v1/accounts/{$orphan->id}")->assertNotFound();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $orphan->id, 'to' => 'nation', 'money' => 10], $this->idempotencyKey())
            ->assertNotFound();

        $this->assertSame(500.0, (float) $orphan->refresh()->money);
    }

    public function test_transactions_are_paginated_newest_first_and_hide_internal_fields(): void
    {
        [$user, $account] = $this->createMember(910005);
        [, $otherAccount] = $this->createMember(910006);
        $savings = $this->createAccount(910005, 'Savings');

        $this->travelTo(now()->subMinutes(10));
        $deposit = $this->createTransaction($account, 'deposit', ['money' => 250, 'note' => 'First']);
        $this->travelBack();
        $transfer = $this->createTransaction($account, 'transfer', [
            'to_account_id' => $savings->id,
            'money' => 40,
            'coal' => 5,
            'pending_reason' => 'Internal review note',
        ]);
        $this->createTransaction($otherAccount, 'deposit', ['money' => 777]);

        $response = $this->withApiToken($user, ['accounts:read'])
            ->getJson("/api/v1/accounts/{$account->id}/transactions?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.id', $transfer->id)
            ->assertJsonMissingPath('data.0.pending_reason')
            ->assertJsonMissingPath('data.0.bank_reconciliation_details');

        $this->assertSame([
            'id' => $transfer->id,
            'type' => 'transfer',
            'from_account' => ['id' => $account->id, 'name' => 'Primary'],
            'to_account' => ['id' => $savings->id, 'name' => 'Savings'],
            'nation_id' => 910005,
            'nation_name' => $account->nation->nation_name,
            'payroll_grade' => null,
            'resources' => $this->balances(40, ['coal' => 5]),
            'note' => null,
            'is_pending' => false,
            'requires_admin_approval' => false,
            'approved_at' => null,
            'denied_at' => null,
            'refunded_at' => null,
            'sent_at' => null,
            'created_at' => $transfer->created_at->toIso8601String(),
        ], $response->json('data.0'));

        $this->withApiToken($user, ['accounts:read'])
            ->getJson("/api/v1/accounts/{$account->id}/transactions?per_page=1&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.id', $deposit->id)
            ->assertJsonPath('data.0.from_account', null)
            ->assertJsonPath('data.0.note', 'First');
    }

    public function test_a_member_creates_an_account(): void
    {
        [$user] = $this->createMember(910007);

        $response = $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts', ['name' => 'War chest'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'War chest')
            ->assertJsonPath('data.nation_id', 910007)
            ->assertJsonPath('data.frozen', false)
            ->assertJsonPath('data.balances', $this->balances());

        $this->assertDatabaseHas('accounts', [
            'id' => $response->json('data.id'),
            'nation_id' => 910007,
            'name' => 'War chest',
        ]);
    }

    public function test_creating_an_account_is_validated_like_the_website(): void
    {
        [$user] = $this->createMember(910008);
        [$other] = $this->createMember(910009);
        $closed = $this->createAccount(910008, 'Reusable');
        $closed->delete();
        $token = $this->createApiToken($user, ['accounts:write']);

        $this->withPlainApiToken($token)->postJson('/api/v1/accounts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Give the account a name.']);

        $this->withPlainApiToken($token)->postJson('/api/v1/accounts', ['name' => 'Primary'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'You already have an account with that name.']);

        $this->withPlainApiToken($token)->postJson('/api/v1/accounts', ['name' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->withPlainApiToken($token)->postJson('/api/v1/accounts', ['name' => 'Reusable'])->assertCreated();
        $this->withApiToken($other, ['accounts:write'])->postJson('/api/v1/accounts', ['name' => 'Reusable'])->assertCreated();

        $this->withApiToken($user, ['accounts:read'])->postJson('/api/v1/accounts', ['name' => 'Nope'])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:write');
    }

    public function test_a_member_deletes_an_empty_account(): void
    {
        [$user] = $this->createMember(910010);
        $spare = $this->createAccount(910010, 'Spare');

        $this->withApiToken($user, ['accounts:write'])
            ->deleteJson("/api/v1/accounts/{$spare->id}")
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $spare->id, 'deleted' => true]]);

        $this->assertSoftDeleted('accounts', ['id' => $spare->id]);
    }

    public function test_deleting_keeps_the_websites_safety_rules(): void
    {
        [$user, $funded] = $this->createMember(910011, ['money' => 25]);
        [$sender, $senderAccount] = $this->createMember(910012, ['money' => 100]);
        $escrowTarget = $this->createAccount(910011, 'Escrow target');
        $directDeposit = $this->createAccount(910011, 'Direct deposit');
        $pendingDeposit = $this->createAccount(910011, 'Pending deposit');
        $this->createPendingMemberTransfer($sender, $senderAccount, $escrowTarget, 10);
        DirectDepositEnrollment::query()->create([
            'nation_id' => 910011,
            'account_id' => $directDeposit->id,
            'previous_tax_id' => 123,
            'enrolled_at' => now(),
        ]);
        DepositRequest::query()->create([
            'account_id' => $pendingDeposit->id,
            'deposit_code' => 'ABC123',
            'status' => 'pending',
            'pending_key' => 1,
        ]);
        $token = $this->createApiToken($user, ['accounts:write']);

        $expectations = [
            [$funded, 'The account is not empty.'],
            [$escrowTarget, 'The account has pending member transfers.'],
            [$directDeposit, 'Disenroll from Direct Deposit before deleting this account.'],
            [$pendingDeposit, 'The account has pending deposit requests.'],
        ];

        foreach ($expectations as [$account, $message]) {
            $this->withPlainApiToken($token)
                ->deleteJson("/api/v1/accounts/{$account->id}")
                ->assertUnprocessable()
                ->assertJsonPath('code', 'request_rejected')
                ->assertJsonPath('message', $message);

            $this->assertNotSoftDeleted('accounts', ['id' => $account->id]);
        }

        $this->withApiToken($user, ['accounts:read'])
            ->deleteJson("/api/v1/accounts/{$funded->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_the_original_list_and_deposit_request_endpoints_keep_their_shape(): void
    {
        [$user, $account] = $this->createMember(910013, ['money' => 75]);
        [, $foreign] = $this->createMember(910014);
        $this->attachDiscordAccount($user);
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $account->id)
            ->assertJsonPath('0.name', 'Primary');

        $first = $this->withPlainApiToken($token)->postJson("/api/v1/accounts/{$account->id}/deposit-request")
            ->assertOk()
            ->assertJsonPath('message', 'Deposit request created.');

        $this->withPlainApiToken($token)->postJson("/api/v1/accounts/{$account->id}/deposit-request")
            ->assertOk()
            ->assertJsonPath('message', 'You already have a pending deposit request for this account.')
            ->assertJsonPath('deposit_code', $first->json('deposit_code'));

        $this->withPlainApiToken($token)->postJson("/api/v1/accounts/{$foreign->id}/deposit-request")
            ->assertForbidden()
            ->assertJsonPath('error', 'Unauthorized');
    }
}
