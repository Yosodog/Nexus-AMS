<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\BlockWhenPWDown;
use App\Jobs\SendBank;
use App\Models\Loan;
use App\Models\MemberTransfer;
use App\Models\Transaction;
use App\Models\WithdrawLimit;
use App\Services\PWHealthService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

class AccountTransferEndpointTest extends AccountsApiTestCase
{
    public function test_the_route_carries_the_websites_guards_and_requires_an_idempotency_key(): void
    {
        $route = Route::getRoutes()->getByName('api.v1.accounts.transfers.store');
        $middleware = app(Router::class)->gatherRouteMiddleware($route);

        $this->assertContains(BlockWhenPWDown::class, $middleware);
        $this->assertContains(ThrottleRequests::class.':account-transfers', $middleware);
        $this->assertContains(EnsureApiIdempotency::class.':required', $middleware);
    }

    public function test_a_member_moves_resources_between_their_own_accounts(): void
    {
        [$user, $primary] = $this->createMember(920001, ['money' => 500, 'food' => 100]);
        $savings = $this->createAccount(920001, 'Savings');

        $response = $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', [
                'from' => $primary->id,
                'to' => $savings->id,
                'money' => 150.25,
                'food' => 40,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'account_transfer')
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.message', 'Transfer successful!')
            ->assertJsonPath('data.member_transfer', null)
            ->assertJsonPath('data.transaction.type', 'transfer')
            ->assertJsonPath('data.transaction.from_account', ['id' => $primary->id, 'name' => 'Primary'])
            ->assertJsonPath('data.transaction.to_account', ['id' => $savings->id, 'name' => 'Savings'])
            ->assertJsonPath('data.transaction.resources', $this->balances(150.25, ['food' => 40]))
            ->assertJsonPath('data.transaction.is_pending', false);

        $this->assertSame(349.75, (float) $primary->refresh()->money);
        $this->assertSame(60.0, (float) $primary->food);
        $this->assertSame(150.25, (float) $savings->refresh()->money);
        $this->assertSame(40.0, (float) $savings->food);
        $this->assertDatabaseHas('transactions', [
            'id' => $response->json('data.transaction.id'),
            'from_account_id' => $primary->id,
            'to_account_id' => $savings->id,
            'transaction_type' => 'transfer',
            'is_pending' => 0,
        ]);
    }

    public function test_a_transfer_to_another_member_waits_for_their_approval(): void
    {
        [$user, $primary] = $this->createMember(920002, ['money' => 500]);
        [, $theirs] = $this->createMember(920003);

        $response = $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', [
                'from' => $primary->id,
                'to' => $theirs->id,
                'money' => 125,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'member_transfer')
            ->assertJsonPath('data.status', 'awaiting_recipient')
            ->assertJsonPath('data.message', 'Transfer request sent. Awaiting recipient approval.')
            ->assertJsonPath('data.transaction', null)
            ->assertJsonPath('data.member_transfer.status', 'pending')
            ->assertJsonPath('data.member_transfer.direction', 'outgoing')
            ->assertJsonPath('data.member_transfer.from.account_id', $primary->id)
            ->assertJsonPath('data.member_transfer.to.nation_id', 920003)
            ->assertJsonPath('data.member_transfer.resources.money', 125);

        $this->assertSame(375.0, (float) $primary->refresh()->money);
        $this->assertSame(0.0, (float) $theirs->refresh()->money);
        $this->assertDatabaseHas('member_transfers', [
            'id' => $response->json('data.member_transfer.id'),
            'status' => MemberTransfer::STATUS_PENDING,
            'money' => 125,
        ]);
    }

    public function test_a_withdrawal_to_the_callers_nation_is_queued_for_the_bank(): void
    {
        $this->fakeWars();
        [$user, $primary] = $this->createMember(920004, ['money' => 1000, 'steel' => 50]);

        $response = $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', [
                'from' => $primary->id,
                'to' => 'nation',
                'money' => 400,
                'steel' => 10,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'withdrawal')
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.transaction.type', 'withdrawal')
            ->assertJsonPath('data.transaction.to_account', null)
            ->assertJsonPath('data.transaction.nation_id', 920004)
            ->assertJsonPath('data.transaction.is_pending', true)
            ->assertJsonPath('data.transaction.requires_admin_approval', false)
            ->assertJsonMissingPath('data.transaction.pending_reason');

        $this->assertSame(600.0, (float) $primary->refresh()->money);
        $this->assertSame(40.0, (float) $primary->steel);
        $this->assertDatabaseHas('transactions', [
            'id' => $response->json('data.transaction.id'),
            'nation_id' => 920004,
            'transaction_type' => 'withdrawal',
            'is_pending' => 1,
            'pending_withdrawal_key' => Transaction::PENDING_WITHDRAWAL_KEY_VALUE,
        ]);
        Queue::assertPushed(SendBank::class, 1);
    }

    public function test_a_withdrawal_over_the_daily_limit_waits_for_an_administrator(): void
    {
        $this->fakeWars();
        WithdrawLimit::query()->updateOrCreate(['resource' => 'money'], ['daily_limit' => 100]);
        [$user, $primary] = $this->createMember(920005, ['money' => 1000]);

        $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', [
                'from' => $primary->id,
                'to' => 'nation',
                'money' => 400,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'withdrawal')
            ->assertJsonPath('data.status', 'awaiting_approval')
            ->assertJsonPath('data.message', 'That withdrawal was over the limit. It will be processed once approved by an admin.')
            ->assertJsonPath('data.transaction.requires_admin_approval', true);

        $this->assertSame(600.0, (float) $primary->refresh()->money);
        Queue::assertNotPushed(SendBank::class);
    }

    public function test_only_one_withdrawal_can_be_pending_at_a_time(): void
    {
        $this->fakeWars();
        [$user, $primary] = $this->createMember(920006, ['money' => 1000]);
        $token = $this->createApiToken($user, ['accounts:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => 100], $this->idempotencyKey())
            ->assertCreated();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => 100], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'You are only allowed one pending transaction at a time. Try again later');

        $this->assertSame(900.0, (float) $primary->refresh()->money);
        $this->assertSame(1, Transaction::query()->where('nation_id', 920006)->count());
    }

    public function test_a_blockaded_nation_cannot_withdraw(): void
    {
        $this->fakeWars([[
            'id' => 900001,
            'att_id' => 920007,
            'def_id' => 920099,
            'naval_blockade' => 920099,
        ]]);
        [$user, $primary] = $this->createMember(920007, ['money' => 1000]);

        $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => 100], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Withdrawals are disabled while your nation is under naval blockade.');

        $this->assertSame(1000.0, (float) $primary->refresh()->money);
        $this->assertSame(0, Transaction::query()->count());
        Queue::assertNotPushed(SendBank::class);
    }

    public function test_a_withdrawal_is_refused_when_the_blockade_status_cannot_be_checked(): void
    {
        config(['services.pw.api_key' => null]);
        [$user, $primary] = $this->createMember(920008, ['money' => 1000]);

        $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => 100], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'We could not verify your blockade status right now. No funds were moved; please try again shortly.');

        $this->assertSame(1000.0, (float) $primary->refresh()->money);
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_frozen_accounts_cannot_send_or_receive(): void
    {
        $this->fakeWars();
        [$user, $frozen] = $this->createMember(920009, ['money' => 500], frozen: true);
        $open = $this->createAccount(920009, 'Open', ['money' => 500]);
        [, $theirs] = $this->createMember(920010);
        $token = $this->createApiToken($user, ['accounts:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $frozen->id, 'to' => 'nation', 'money' => 10], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account is frozen. Withdrawals and transfers are disabled.');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $open->id, 'to' => $frozen->id, 'money' => 10], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The destination account is frozen. Transfers are disabled.');

        $this->travel(61)->seconds();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $frozen->id, 'to' => $theirs->id, 'money' => 10], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account is frozen. Transfers are disabled.');

        $this->assertSame(500.0, (float) $frozen->refresh()->money);
        $this->assertSame(500.0, (float) $open->refresh()->money);
        $this->assertSame(0, Transaction::query()->count());
        $this->assertSame(0, MemberTransfer::query()->count());
    }

    public function test_the_source_account_must_be_the_callers(): void
    {
        [$user, $primary] = $this->createMember(920011, ['money' => 500]);
        [, $theirs] = $this->createMember(920012, ['money' => 900]);

        $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $theirs->id, 'to' => $primary->id, 'money' => 100], $this->idempotencyKey())
            ->assertNotFound();

        $this->assertSame(900.0, (float) $theirs->refresh()->money);
        $this->assertSame(500.0, (float) $primary->refresh()->money);
        $this->assertSame(0, MemberTransfer::query()->count());
    }

    public function test_transfers_are_validated_like_the_website(): void
    {
        [$user, $primary] = $this->createMember(920013, ['money' => 500]);
        [, $outsider] = $this->createMember(920014, allianceId: 999);
        $token = $this->createApiToken($user, ['accounts:write']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => $primary->id, 'money' => 10], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to' => 'Cannot transfer resources to the same account.']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => $outsider->id, 'money' => 10], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to' => 'Transfers are only allowed within your alliance.']);

        $this->travel(61)->seconds();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation'], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['transfer' => 'You must transfer at least one resource with an amount greater than 0.']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => -5, 'credits' => 1], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['money', 'credits']);

        $this->travel(61)->seconds();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => 'nation', 'money' => 500.01], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['money' => 'Insufficient money in source account. Available: 500.00']);

        $this->assertSame(500.0, (float) $primary->refresh()->money);
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_loan_repayments_are_not_accepted_here(): void
    {
        [$user, $primary] = $this->createMember(920015, ['money' => 500]);
        $loan = Loan::query()->create([
            'nation_id' => 920015,
            'account_id' => $primary->id,
            'amount' => 1000,
            'remaining_balance' => 1000,
            'status' => 'approved',
        ]);

        $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => "loan_{$loan->id}", 'money' => 100], $this->idempotencyKey())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to' => 'Loan repayments are not made through account transfers. Use the loans endpoints.']);

        $this->assertSame(500.0, (float) $primary->refresh()->money);
        $this->assertSame(1000.0, (float) $loan->refresh()->remaining_balance);
    }

    public function test_a_retry_with_the_same_idempotency_key_does_not_move_money_twice(): void
    {
        [$user, $primary] = $this->createMember(920016, ['money' => 500]);
        $savings = $this->createAccount(920016, 'Savings');
        $token = $this->createApiToken($user, ['accounts:write']);
        $body = ['from' => $primary->id, 'to' => $savings->id, 'money' => 100];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', $body)
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->travel(61)->seconds();

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', $body, $this->idempotencyKey('retry-1'))
            ->assertCreated();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', $body, $this->idempotencyKey('retry-1'))
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.transaction.id', $first->json('data.transaction.id'));

        $this->assertSame(400.0, (float) $primary->refresh()->money);
        $this->assertSame(100.0, (float) $savings->refresh()->money);
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_transfers_share_the_websites_two_per_minute_limit(): void
    {
        [$user, $primary] = $this->createMember(920017, ['money' => 500]);
        $savings = $this->createAccount(920017, 'Savings');
        $token = $this->createApiToken($user, ['accounts:write']);
        $body = ['from' => $primary->id, 'to' => $savings->id, 'money' => 10];

        $this->withPlainApiToken($token)->postJson('/api/v1/accounts/transfers', $body, $this->idempotencyKey())->assertCreated();
        $this->withPlainApiToken($token)->postJson('/api/v1/accounts/transfers', $body, $this->idempotencyKey())->assertCreated();
        $this->withPlainApiToken($token)->postJson('/api/v1/accounts/transfers', $body, $this->idempotencyKey())->assertStatus(429);

        $this->assertSame(480.0, (float) $primary->refresh()->money);
    }

    public function test_nothing_moves_while_politics_and_war_is_down(): void
    {
        Cache::put(PWHealthService::CACHE_KEY_STATUS, false, 600);
        [$user, $primary] = $this->createMember(920018, ['money' => 500]);
        $savings = $this->createAccount(920018, 'Savings');

        $response = $this->withApiToken($user, ['accounts:write'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => $savings->id, 'money' => 10], $this->idempotencyKey());

        $this->assertFalse($response->isSuccessful());
        $this->assertSame(500.0, (float) $primary->refresh()->money);
        $this->assertSame(0, Transaction::query()->count());
    }

    public function test_a_token_from_before_scopes_existed_cannot_move_money(): void
    {
        [$user, $primary] = $this->createMember(920020, ['money' => 500]);
        $savings = $this->createAccount(920020, 'Savings');
        $token = $this->createApiToken($user, ['*']);

        $this->withPlainApiToken($token)->getJson('/api/v1/accounts')->assertOk();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => $savings->id, 'money' => 10], $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/accounts/{$primary->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->assertSame(500.0, (float) $primary->refresh()->money);
    }

    public function test_moving_money_needs_the_accounts_write_scope(): void
    {
        [$user, $primary] = $this->createMember(920019, ['money' => 500]);
        $savings = $this->createAccount(920019, 'Savings');

        $this->withApiToken($user, ['accounts:read'])
            ->postJson('/api/v1/accounts/transfers', ['from' => $primary->id, 'to' => $savings->id, 'money' => 10], $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:write');

        $this->assertSame(500.0, (float) $primary->refresh()->money);
    }
}
