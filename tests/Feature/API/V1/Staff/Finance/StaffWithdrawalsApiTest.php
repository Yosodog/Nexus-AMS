<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Jobs\SendBank;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\ManualTransaction;
use App\Models\Transaction;
use App\Notifications\WithdrawalDeniedNotification;
use App\Services\Settings\ApiAccessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffWithdrawalsApiTest extends FeatureTestCase
{
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const SCOPES = [self::WRITE, self::PAYOUTS];

    private const EVIDENCE = 'The full alliance bank history shows the matching record for this withdrawal.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->useAlliance();
        Notification::fake();
        Queue::fake();
    }

    public function test_withdrawal_list_filters_by_status_and_reports_the_state(): void
    {
        [, , $account] = $this->memberWithAccount();
        [, , $otherAccount] = $this->memberWithAccount();
        [, , $thirdAccount] = $this->memberWithAccount();
        $pending = $this->createWithdrawal($account, ['money' => 300], requiresApproval: true);
        $ambiguous = $this->ambiguousWithdrawal($otherAccount);
        $sent = $this->createWithdrawal($thirdAccount);
        $sent->is_pending = false;
        $sent->sent_at = now();
        $sent->save();
        $viewer = $this->staff(['manage-accounts']);

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/withdrawals')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/withdrawals?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.type', 'withdrawal')
            ->assertJsonPath('data.0.state', 'awaiting_approval')
            ->assertJsonPath('data.0.requires_admin_approval', true)
            ->assertJsonPath('data.0.pending_reason', 'Over the daily limit')
            ->assertJsonPath('data.0.resources.money', 300)
            ->assertJsonPath('data.0.nation.id', $account->nation_id)
            ->assertJsonPath('data.0.from_account.id', $account->id)
            ->assertJsonPath('data.0.from_account.name', 'Primary');

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/withdrawals?status=reconciliation')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ambiguous->id)
            ->assertJsonPath('data.0.state', 'needs_reconciliation')
            ->assertJsonPath('data.0.requires_reconciliation', true)
            ->assertJsonPath('data.0.bank_attempt.status', 'needs_reconciliation');

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/withdrawals?status=everything')
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->withApiToken($this->staff([]), [self::READ])->getJson('/api/v1/admin/withdrawals')->assertForbidden();
        $this->withApiToken($viewer, [self::WRITE])->getJson('/api/v1/admin/withdrawals')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_the_withdrawal_queues_are_only_for_account_managers_as_on_the_dashboard(): void
    {
        [, , $account] = $this->memberWithAccount();
        $this->createWithdrawal($account, requiresApproval: true);
        $viewer = $this->staff(['view-accounts', 'view-offshores', 'view-financial-reports']);

        foreach (['', '?status=pending', '?status=reconciliation', '?status=all'] as $query) {
            $this->withApiToken($viewer, [self::READ])
                ->getJson('/api/v1/admin/withdrawals'.$query)
                ->assertForbidden()
                ->assertJsonMissingPath('data');
        }

        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->getJson('/api/v1/admin/withdrawals?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_approving_a_withdrawal_is_guarded_as_a_dangerous_endpoint(): void
    {
        [, , $account] = $this->memberWithAccount();
        $withdrawal = $this->createWithdrawal($account, requiresApproval: true);

        $this->assertDangerousEndpointGuards("/api/v1/admin/withdrawals/{$withdrawal->id}/approve", [], ['manage-accounts']);

        $this->assertNull($withdrawal->fresh()->approved_at);
        $this->assertTrue($withdrawal->fresh()->requires_admin_approval);
        Queue::assertNotPushed(SendBank::class);
    }

    public function test_approving_has_the_same_effects_as_the_admin_page_and_a_replay_does_not_send_twice(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $webAccount] = $this->memberWithAccount();
        [, , $apiAccount] = $this->memberWithAccount();
        $webWithdrawal = $this->createWithdrawal($webAccount, ['money' => 250], requiresApproval: true);
        $apiWithdrawal = $this->createWithdrawal($apiAccount, ['money' => 250], requiresApproval: true);

        $this->actingAs($manager, 'web')
            ->post(route('admin.withdrawals.approve', $webWithdrawal))
            ->assertSessionHas('alert-type', 'success');

        $token = $this->createApiToken($manager, self::SCOPES);
        $key = $this->idempotencyKey('approve-1');
        $uri = "/api/v1/admin/withdrawals/{$apiWithdrawal->id}/approve";

        $this->withPlainApiToken($token)->postJson($uri, [], $key)
            ->assertOk()
            ->assertJsonPath('data.message', 'Withdrawal approved and queued for processing.')
            ->assertJsonPath('data.transaction.id', $apiWithdrawal->id)
            ->assertJsonPath('data.transaction.state', 'queued')
            ->assertJsonPath('data.transaction.requires_admin_approval', false)
            ->assertJsonPath('data.transaction.approved_by', $manager->id);

        $this->withPlainApiToken($token)->postJson($uri, [], $key)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        // A second approval with a fresh key is refused by the state check, exactly like a second click.
        $this->withPlainApiToken($token)->postJson($uri, [], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_pending')
            ->assertJsonPath('message', 'This withdrawal request is no longer pending.');

        $this->assertSame($this->decisionState($webWithdrawal), $this->decisionState($apiWithdrawal));
        $this->assertSame($manager->id, $apiWithdrawal->fresh()->approved_by);
        Queue::assertPushed(SendBank::class, 2);
        Queue::assertPushed(SendBank::class, fn (SendBank $job): bool => $job->uniqueId() === 'withdrawal-'.$apiWithdrawal->id);
        $this->assertSame(
            $this->auditShape('withdrawal_approved', $webWithdrawal),
            $this->auditShape('withdrawal_approved', $apiWithdrawal),
        );
    }

    public function test_staff_cannot_approve_deny_or_refund_their_own_withdrawal_without_the_bypass_permission(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        $ownAccount = $this->createAccount($manager->nation);
        $own = $this->createWithdrawal($ownAccount, requiresApproval: true);

        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/withdrawals/{$own->id}/approve", [], $this->idempotencyKey())
            ->assertForbidden();
        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/withdrawals/{$own->id}/deny", ['reason' => 'Mine'])
            ->assertForbidden();
        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$own->id}/refund", [], $this->idempotencyKey())
            ->assertForbidden();
        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$own->id}/unstuck-refund", [], $this->idempotencyKey())
            ->assertForbidden();

        $own->refresh();
        $this->assertNull($own->approved_at);
        $this->assertNull($own->denied_at);
        $this->assertNull($own->refunded_at);
        $this->assertSame(0.0, (float) $ownAccount->fresh()->money);
        Queue::assertNotPushed(SendBank::class);

        $trusted = $this->staff(['manage-accounts', 'bypass-self-restrictions']);
        $trustedWithdrawal = $this->createWithdrawal($this->createAccount($trusted->nation), requiresApproval: true);

        $this->withApiToken($trusted, self::SCOPES)
            ->postJson("/api/v1/admin/withdrawals/{$trustedWithdrawal->id}/approve", [], $this->idempotencyKey())
            ->assertOk();
    }

    public function test_denying_returns_the_funds_like_the_admin_page_and_is_not_a_dangerous_endpoint(): void
    {
        $manager = $this->staff(['manage-accounts']);
        [, , $webAccount] = $this->memberWithAccount(['money' => 40]);
        [, , $apiAccount] = $this->memberWithAccount(['money' => 40]);
        $webWithdrawal = $this->createWithdrawal($webAccount, ['money' => 60], requiresApproval: true);
        $apiWithdrawal = $this->createWithdrawal($apiAccount, ['money' => 60], requiresApproval: true);

        $this->actingAs($manager, 'web')
            ->post(route('admin.withdrawals.deny', $webWithdrawal), ['reason' => 'Not this week'])
            ->assertSessionHas('alert-type', 'success');

        // Dangerous endpoints are still off and the token has no payouts scope.
        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/withdrawals/{$apiWithdrawal->id}/deny", ['reason' => 'Not this week'])
            ->assertOk()
            ->assertJsonPath('data.message', 'Withdrawal request denied and funds returned to the account.')
            ->assertJsonPath('data.transaction.state', 'denied')
            ->assertJsonPath('data.transaction.denial_reason', 'Not this week')
            ->assertJsonPath('data.transaction.denied_by', $manager->id);

        $this->assertSame($this->decisionState($webWithdrawal), $this->decisionState($apiWithdrawal));
        $this->assertSame(100.0, (float) $webAccount->fresh()->money);
        $this->assertSame(100.0, (float) $apiAccount->fresh()->money);
        $this->assertSame(
            $this->auditShape('withdrawal_denied', $webWithdrawal),
            $this->auditShape('withdrawal_denied', $apiWithdrawal),
        );
        Notification::assertSentTimes(WithdrawalDeniedNotification::class, 2);
        Queue::assertNotPushed(SendBank::class);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/withdrawals/{$apiWithdrawal->id}/deny", ['reason' => 'Again'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_pending');
        $this->assertSame(100.0, (float) $apiAccount->fresh()->money);
    }

    public function test_denying_needs_a_reason_the_write_scope_and_the_manage_permission(): void
    {
        [, , $account] = $this->memberWithAccount();
        $withdrawal = $this->createWithdrawal($account, requiresApproval: true);
        $uri = "/api/v1/admin/withdrawals/{$withdrawal->id}/deny";

        $this->withApiToken($this->staff(['manage-accounts']), [self::WRITE])
            ->postJson($uri, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
        $this->withApiToken($this->staff(['manage-accounts']), [self::READ])
            ->postJson($uri, ['reason' => 'No'])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
        $this->withApiToken($this->staff(['view-accounts']), [self::WRITE])
            ->postJson($uri, ['reason' => 'No'])
            ->assertForbidden();

        $this->assertNull($withdrawal->fresh()->denied_at);
    }

    public function test_a_withdrawal_that_may_already_have_been_sent_cannot_be_approved_denied_or_refunded(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $account] = $this->memberWithAccount();
        $ambiguous = $this->ambiguousWithdrawal($account);

        foreach ([
            "/api/v1/admin/withdrawals/{$ambiguous->id}/approve",
            "/api/v1/admin/transactions/{$ambiguous->id}/refund",
            "/api/v1/admin/transactions/{$ambiguous->id}/unstuck-refund",
        ] as $uri) {
            $this->withApiToken($manager, self::SCOPES)
                ->postJson($uri, [], $this->idempotencyKey())
                ->assertStatus(422)
                ->assertJsonPath('code', 'reconciliation_required');
        }

        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/withdrawals/{$ambiguous->id}/deny", ['reason' => 'Return it'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'reconciliation_required');

        $this->assertTrue($ambiguous->fresh()->requiresBankReconciliation());
        $this->assertSame(0.0, (float) $account->fresh()->money);
        Queue::assertNotPushed(SendBank::class);
    }

    public function test_reconciling_is_guarded_as_a_dangerous_endpoint_and_needs_diagnostic_access(): void
    {
        [, , $account] = $this->memberWithAccount();
        $ambiguous = $this->ambiguousWithdrawal($account);

        $this->assertDangerousEndpointGuards(
            "/api/v1/admin/withdrawals/{$ambiguous->id}/reconcile",
            ['resolution' => 'confirmed_not_sent', 'evidence' => self::EVIDENCE],
            ['manage-accounts', 'view-diagnostic-info'],
        );

        $this->assertTrue($ambiguous->fresh()->requiresBankReconciliation());
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_reconciling_as_not_sent_refunds_once_like_the_admin_page(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts', 'view-diagnostic-info']);
        [, , $webAccount] = $this->memberWithAccount();
        [, , $apiAccount] = $this->memberWithAccount();
        $webWithdrawal = $this->ambiguousWithdrawal($webAccount);
        $apiWithdrawal = $this->ambiguousWithdrawal($apiAccount);
        $payload = ['resolution' => 'confirmed_not_sent', 'evidence' => self::EVIDENCE];

        $this->actingAs($manager, 'web')
            ->post(route('admin.withdrawals.reconcile', $webWithdrawal), $payload)
            ->assertSessionHas('alert-type', 'success');

        $token = $this->createApiToken($manager, self::SCOPES);
        $uri = "/api/v1/admin/withdrawals/{$apiWithdrawal->id}/reconcile";
        $key = $this->idempotencyKey('reconcile-1');

        $this->withPlainApiToken($token)->postJson($uri, $payload, $key)
            ->assertOk()
            ->assertJsonPath('data.message', 'Withdrawal reconciled as not sent and refunded to the source account.')
            ->assertJsonPath('data.transaction.state', 'refunded')
            ->assertJsonPath('data.transaction.bank_attempt.status', Transaction::BANK_ATTEMPT_RECONCILED_REFUNDED);

        $this->withPlainApiToken($token)->postJson($uri, $payload, $key)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');
        $this->withPlainApiToken($token)->postJson($uri, $payload, $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonPath('code', 'not_pending');

        $this->assertSame($this->decisionState($webWithdrawal), $this->decisionState($apiWithdrawal));
        $this->assertSame(100.0, (float) $webAccount->fresh()->money);
        $this->assertSame(100.0, (float) $apiAccount->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 2);
        $this->assertSame(
            $apiWithdrawal->fresh()->bank_reconciliation_details['evidence'],
            $webWithdrawal->fresh()->bank_reconciliation_details['evidence'],
        );
        $this->assertSame($manager->id, $apiWithdrawal->fresh()->bank_reconciliation_details['resolved_by']);
        $this->assertSame(
            $this->auditShape('withdrawal_reconciled_refunded', $webWithdrawal),
            $this->auditShape('withdrawal_reconciled_refunded', $apiWithdrawal),
        );
    }

    public function test_reconciling_as_sent_records_the_bank_record_and_validates_like_the_admin_page(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts', 'view-diagnostic-info']);
        [, , $account] = $this->memberWithAccount();
        [, , $otherAccount] = $this->memberWithAccount();
        $withdrawal = $this->ambiguousWithdrawal($account);
        $other = $this->ambiguousWithdrawal($otherAccount);
        $uri = "/api/v1/admin/withdrawals/{$withdrawal->id}/reconcile";

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, ['resolution' => 'confirmed_sent', 'evidence' => 'too short'], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['evidence', 'bank_record_id']);
        $this->assertTrue($withdrawal->fresh()->requiresBankReconciliation());

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, ['resolution' => 'confirmed_sent', 'bank_record_id' => 876543, 'evidence' => self::EVIDENCE], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.message', 'Withdrawal reconciled as sent using the supplied Politics & War bank record.')
            ->assertJsonPath('data.transaction.state', 'sent')
            ->assertJsonPath('data.transaction.bank_record_id', 876543);

        $withdrawal->refresh();
        $this->assertFalse($withdrawal->is_pending);
        $this->assertSame(Transaction::BANK_ATTEMPT_RECONCILED_SENT, $withdrawal->bank_attempt_status);
        $this->assertNull($withdrawal->refunded_at);
        $this->assertNull($withdrawal->pending_withdrawal_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        $this->withApiToken($manager, self::SCOPES)
            ->postJson(
                "/api/v1/admin/withdrawals/{$other->id}/reconcile",
                ['resolution' => 'confirmed_sent', 'bank_record_id' => 876543, 'evidence' => self::EVIDENCE],
                $this->idempotencyKey(),
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('bank_record_id');
        $this->assertTrue($other->fresh()->requiresBankReconciliation());
    }

    public function test_refunding_is_guarded_as_a_dangerous_endpoint(): void
    {
        [, , $account] = $this->memberWithAccount();
        $withdrawal = $this->createWithdrawal($account);

        $this->assertDangerousEndpointGuards("/api/v1/admin/transactions/{$withdrawal->id}/refund", [], ['manage-accounts']);
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(false);
        $this->assertDangerousEndpointGuards("/api/v1/admin/transactions/{$withdrawal->id}/unstuck-refund", [], ['manage-accounts']);

        $this->assertNull($withdrawal->fresh()->refunded_at);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_refund_and_unstuck_refund_have_the_same_effects_as_the_admin_page(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);

        foreach ([
            ['refund', 'admin.accounts.transactions.refund', 'withdrawal_refunded', 'Refund successful.'],
            ['unstuck-refund', 'admin.accounts.transactions.unstuck_refund', 'withdrawal_unstuck_refunded', 'Transaction unstuck and refunded successfully.'],
        ] as [$action, $webRoute, $auditAction, $message]) {
            [, , $webAccount] = $this->memberWithAccount();
            [, , $apiAccount] = $this->memberWithAccount();
            $webWithdrawal = $this->createWithdrawal($webAccount, ['money' => 100, 'food' => 7]);
            $apiWithdrawal = $this->createWithdrawal($apiAccount, ['money' => 100, 'food' => 7]);

            $this->actingAs($manager, 'web')
                ->post(route($webRoute, $webWithdrawal))
                ->assertSessionHas('alert-type', 'success');

            $token = $this->createApiToken($manager, self::SCOPES);
            $uri = "/api/v1/admin/transactions/{$apiWithdrawal->id}/{$action}";
            $key = $this->idempotencyKey("{$action}-1");

            $this->withPlainApiToken($token)->postJson($uri, [], $key)
                ->assertOk()
                ->assertJsonPath('data.message', $message)
                ->assertJsonPath('data.transaction.id', $apiWithdrawal->id)
                ->assertJsonPath('data.transaction.state', 'refunded')
                ->assertJsonPath('data.transaction.is_pending', false);

            $this->withPlainApiToken($token)->postJson($uri, [], $key)
                ->assertOk()
                ->assertHeader('Idempotent-Replayed', 'true');
            $this->withPlainApiToken($token)->postJson($uri, [], $this->idempotencyKey())
                ->assertStatus(422)
                ->assertJsonPath('code', 'already_refunded')
                ->assertJsonPath('message', 'This transaction has already been refunded.');

            $this->assertSame($this->decisionState($webWithdrawal), $this->decisionState($apiWithdrawal));
            $this->assertSame(100.0, (float) $apiAccount->fresh()->money);
            $this->assertSame(7.0, (float) $apiAccount->fresh()->food);
            $this->assertSame((float) $webAccount->fresh()->money, (float) $apiAccount->fresh()->money);
            $this->assertDatabaseHas('manual_transactions', ['account_id' => $apiAccount->id, 'admin_id' => $manager->id, 'money' => 100]);
            $this->assertSame(1, ManualTransaction::query()->where('account_id', $apiAccount->id)->count());
            $this->assertSame(
                ManualTransaction::query()->where('account_id', $webAccount->id)->sole()->note,
                str_replace("#{$apiWithdrawal->id}", "#{$webWithdrawal->id}", ManualTransaction::query()->where('account_id', $apiAccount->id)->sole()->note),
            );
            $this->assertSame($this->auditShape($auditAction, $webWithdrawal), $this->auditShape($auditAction, $apiWithdrawal));
        }
    }

    public function test_refund_refuses_withdrawals_that_are_processing_sent_denied_or_not_withdrawals(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $account] = $this->memberWithAccount();
        [, , $sentAccount] = $this->memberWithAccount();
        [, , $deniedAccount] = $this->memberWithAccount();

        $processing = $this->createWithdrawal($account);
        $processing->bank_processing_at = now();
        $processing->save();

        $sent = $this->createWithdrawal($sentAccount);
        $sent->is_pending = false;
        $sent->sent_at = now();
        $sent->save();

        $denied = $this->createWithdrawal($deniedAccount);
        $denied->is_pending = false;
        $denied->denied_at = now();
        $denied->save();

        foreach (['refund', 'unstuck-refund'] as $action) {
            $this->withApiToken($manager, self::SCOPES)
                ->postJson("/api/v1/admin/transactions/{$processing->id}/{$action}", [], $this->idempotencyKey())
                ->assertStatus(422)
                ->assertJsonPath('code', 'already_processing');
        }

        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$sent->id}/refund", [], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_processing');
        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$sent->id}/unstuck-refund", [], $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('message', 'A sent transaction cannot be unstuck/refunded.');
        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$denied->id}/refund", [], $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('message', 'Denied withdrawals cannot be refunded.');

        $internal = new Transaction;
        $internal->from_account_id = $account->id;
        $internal->to_account_id = $sentAccount->id;
        $internal->nation_id = $account->nation_id;
        $internal->transaction_type = 'transfer';
        $internal->money = 5;
        $internal->is_pending = false;
        $internal->save();

        $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/transactions/{$internal->id}/refund", [], $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('message', 'This transaction cannot be refunded.');
        $this->withApiToken($manager, self::SCOPES)
            ->postJson('/api/v1/admin/transactions/999999/refund', [], $this->idempotencyKey())
            ->assertNotFound();

        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertNotNull($processing->fresh()->bank_processing_at);
    }

    private function ambiguousWithdrawal(Account $account): Transaction
    {
        $transaction = $this->createWithdrawal($account);
        $transaction->approved_at = now();
        $transaction->bank_attempt_count = 1;
        $transaction->bank_attempted_at = now();
        $transaction->ensureBankCorrelationId();
        $transaction->markBankNeedsReconciliation('Response timed out after dispatch.');

        return $transaction->refresh();
    }

    /**
     * The columns a staff decision changes, without ids and timestamps, so two rows can be compared.
     *
     * @return array<string, mixed>
     */
    private function decisionState(Transaction $transaction): array
    {
        $transaction = $transaction->fresh();

        return [
            'is_pending' => $transaction->is_pending,
            'requires_admin_approval' => $transaction->requires_admin_approval,
            'approved' => $transaction->approved_at !== null,
            'approved_by' => $transaction->approved_by,
            'denied' => $transaction->denied_at !== null,
            'denied_by' => $transaction->denied_by,
            'denial_reason' => $transaction->denial_reason,
            'refunded' => $transaction->refunded_at !== null,
            'sent' => $transaction->sent_at !== null,
            'bank_record_id' => $transaction->bank_record_id,
            'bank_attempt_status' => $transaction->bank_attempt_status,
            'bank_processing' => $transaction->bank_processing_at !== null,
            'pending_withdrawal_key' => $transaction->pending_withdrawal_key,
            'resolution' => $transaction->bank_reconciliation_details['resolution'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditShape(string $action, Transaction $transaction): array
    {
        $log = AuditLog::query()->where('action', $action)->where('subject_id', (string) $transaction->id)->sole();
        $data = $log->context['data'] ?? [];
        unset($data['nation_id'], $data['correlation_id']);

        return [
            ...$log->only(['category', 'action', 'outcome', 'severity', 'message', 'subject_type', 'actor_type', 'actor_id']),
            'data' => $data,
        ];
    }
}
