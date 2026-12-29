<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Jobs\GenerateAccountStatementExport;
use App\Models\Account;
use App\Models\AccountStatementExport;
use App\Models\ManualTransaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\MemberAccountStatementService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class AccountStatementEndpointsTest extends AccountsApiTestCase
{
    public function test_a_member_reads_a_filtered_statement(): void
    {
        [$user, $account] = $this->createMember(950001);
        $this->travelTo(now()->subMinutes(5));
        $deposit = $this->createTransaction($account, 'deposit', ['money' => 250, 'coal' => 10, 'note' => 'Visible deposit']);
        $this->travelBack();
        $withdrawal = $this->createTransaction($account, 'withdrawal', ['money' => 80, 'is_pending' => true, 'note' => 'Pending withdrawal']);
        ManualTransaction::query()->create([
            'account_id' => $account->id,
            'correlation_id' => 'MANUAL-REF',
            'money' => 50,
            'note' => 'Manual correction',
        ]);
        $token = $this->createApiToken($user, ['accounts:read']);
        $from = now()->subDay()->toDateString();
        $to = now()->toDateString();

        $response = $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements?account_id={$account->id}&from={$from}&to={$to}&type=deposit")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.account', ['id' => $account->id, 'name' => 'Primary'])
            ->assertJsonPath('meta.filters', ['from' => $from, 'to' => $to, 'type' => 'deposit', 'status' => null]);

        $this->assertSame([
            'occurred_at' => $deposit->created_at->utc()->toIso8601String(),
            'type' => 'deposit',
            'type_label' => 'Deposit',
            'status' => 'completed',
            'status_label' => 'Completed',
            'direction' => 'incoming',
            'reference_id' => "TX-{$deposit->id}",
            'source_record_id' => "transaction:{$deposit->id}",
            'description' => 'Visible deposit',
            'resources' => $this->balances(250, ['coal' => 10]),
        ], $response->json('data.0'));

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements?account_id={$account->id}&status=pending")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference_id', "TX-{$withdrawal->id}")
            ->assertJsonPath('data.0.direction', 'outgoing')
            ->assertJsonPath('data.0.resources.money', -80);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/account-statements?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.account.id', $account->id)
            ->assertJsonPath('meta.filters.from', now()->subDays(90)->toDateString());
    }

    public function test_a_statement_is_only_available_for_the_callers_own_accounts(): void
    {
        [$user] = $this->createMember(950002);
        [, $foreign] = $this->createMember(950003);
        $this->createTransaction($foreign, 'deposit', ['note' => 'Private to someone else']);
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements?account_id={$foreign->id}")
            ->assertNotFound();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', ['account_id' => $foreign->id])
            ->assertNotFound();

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/account-statements?account_id=999999')
            ->assertNotFound();

        $this->assertSame(0, AccountStatementExport::query()->count());
        Queue::assertNotPushed(GenerateAccountStatementExport::class);
    }

    public function test_statement_filters_are_validated_like_the_website(): void
    {
        [$user, $account] = $this->createMember(950004);
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements?account_id={$account->id}&from=2026-05-10&to=2026-05-01&type=bribe&status=lost")
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'from' => 'The start date must be on or before the end date.',
                'type',
                'status',
            ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', ['from' => '01/05/2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'Choose the account to export.', 'from']);
    }

    public function test_a_member_with_no_accounts_is_told_so(): void
    {
        [$user, $account] = $this->createMember(950005);
        $account->delete();

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/account-statements')
            ->assertNotFound()
            ->assertJsonPath('code', 'no_accounts');
    }

    public function test_a_member_queues_an_export_and_an_identical_request_reuses_it(): void
    {
        [$user, $account] = $this->createMember(950006);
        $this->createTransaction($account, 'deposit');
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);
        $body = ['account_id' => $account->id, 'from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()];

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', $body)
            ->assertCreated()
            ->assertJsonPath('meta.created', true);

        $export = AccountStatementExport::query()->sole();

        $first->assertExactJson([
            'data' => [
                'id' => $export->public_id,
                'account_id' => $account->id,
                'status' => 'pending',
                'filters' => ['from' => $body['from'], 'to' => $body['to'], 'type' => null, 'status' => null],
                'row_count' => null,
                'failure_message' => null,
                'download_available' => false,
                'download_url' => null,
                'created_at' => $export->created_at->toIso8601String(),
                'started_at' => null,
                'completed_at' => null,
                'failed_at' => null,
                'expires_at' => null,
            ],
            'meta' => ['created' => true],
        ]);

        $this->assertSame($user->id, $export->user_id);
        Queue::assertPushed(GenerateAccountStatementExport::class, fn (GenerateAccountStatementExport $job): bool => $job->exportId === $export->id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'account_statement_export_requested',
            'subject_id' => (string) $export->id,
        ]);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', $body)
            ->assertOk()
            ->assertJsonPath('meta.created', false)
            ->assertJsonPath('data.id', $export->public_id);

        $this->assertSame(1, AccountStatementExport::query()->count());
        Queue::assertPushed(GenerateAccountStatementExport::class, 1);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements/exports/{$export->public_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $export->public_id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonMissingPath('data.path')
            ->assertJsonMissingPath('data.user_id');
    }

    public function test_a_finished_export_can_be_downloaded_as_csv(): void
    {
        Storage::fake('local');
        [$user, $account] = $this->createMember(950007);
        $this->createTransaction($account, 'deposit', ['note' => 'Queued row']);
        $token = $this->createApiToken($user, ['accounts:read', 'accounts:write']);

        $publicId = $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', ['account_id' => $account->id])
            ->assertCreated()
            ->json('data.id');
        $export = AccountStatementExport::query()->where('public_id', $publicId)->sole();

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements/exports/{$publicId}/download")
            ->assertStatus(409)
            ->assertJsonPath('message', 'This export is not ready to download.');

        (new GenerateAccountStatementExport($export->id))
            ->handle(app(MemberAccountStatementService::class), app(AuditLogger::class));

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements/exports/{$publicId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.row_count', 1)
            ->assertJsonPath('data.download_available', true)
            ->assertJsonPath('data.download_url', url("/api/v1/account-statements/exports/{$publicId}/download"));

        $download = $this->withPlainApiToken($token)
            ->get("/api/v1/account-statements/exports/{$publicId}/download")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString('no-store', (string) $download->headers->get('cache-control'));
        $this->assertStringContainsString("nexus-account-{$account->id}-", (string) $download->headers->get('content-disposition'));
        $this->assertStringContainsString('Queued row', $download->streamedContent());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'account_statement_export_downloaded',
            'subject_id' => (string) $export->id,
        ]);
    }

    public function test_an_expired_export_can_no_longer_be_downloaded(): void
    {
        Storage::fake('local');
        [$user, $account] = $this->createMember(950008);
        $export = $this->createExport($user, $account, [
            'status' => AccountStatementExport::STATUS_COMPLETED,
            'path' => "account-statements/{$user->id}/expired.csv",
            'row_count' => 5,
            'completed_at' => now()->subDay(),
            'expires_at' => now()->subMinute(),
        ]);
        $token = $this->createApiToken($user, ['accounts:read']);

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements/exports/{$export->public_id}/download")
            ->assertStatus(410)
            ->assertJsonPath('message', 'This export has expired. Create a new statement export.');

        $this->withPlainApiToken($token)
            ->getJson("/api/v1/account-statements/exports/{$export->public_id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.download_available', false)
            ->assertJsonPath('data.download_url', null);
    }

    public function test_another_members_export_answers_404(): void
    {
        Storage::fake('local');
        [$owner, $account] = $this->createMember(950009);
        [$other] = $this->createMember(950010);
        $export = $this->createExport($owner, $account, [
            'status' => AccountStatementExport::STATUS_COMPLETED,
            'path' => "account-statements/{$owner->id}/private.csv",
            'row_count' => 1,
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($export->path, 'private,rows');
        $token = $this->createApiToken($other, ['accounts:read']);

        $this->withPlainApiToken($token)->getJson("/api/v1/account-statements/exports/{$export->public_id}")->assertNotFound();
        $this->withPlainApiToken($token)->getJson("/api/v1/account-statements/exports/{$export->public_id}/download")->assertNotFound();
        $this->withPlainApiToken($token)->getJson("/api/v1/account-statements/exports/{$export->id}")->assertNotFound();
        $this->withPlainApiToken($token)->getJson('/api/v1/account-statements/exports/not-a-real-export')->assertNotFound();
    }

    public function test_exports_are_limited_to_five_requests_a_minute(): void
    {
        [$user, $account] = $this->createMember(950011);
        $token = $this->createApiToken($user, ['accounts:write']);

        foreach (range(1, 5) as $attempt) {
            $this->withPlainApiToken($token)
                ->postJson('/api/v1/account-statements/exports', ['account_id' => $account->id])
                ->assertSuccessful();
        }

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/account-statements/exports', ['account_id' => $account->id])
            ->assertStatus(429);

        $this->assertSame(1, AccountStatementExport::query()->count());
    }

    public function test_scopes_are_enforced(): void
    {
        [$user, $account] = $this->createMember(950012);
        $export = $this->createExport($user, $account);
        $unrelated = $this->createApiToken($user, ['profile:read']);

        foreach ([
            '/api/v1/account-statements',
            "/api/v1/account-statements/exports/{$export->public_id}",
            "/api/v1/account-statements/exports/{$export->public_id}/download",
        ] as $uri) {
            $this->withPlainApiToken($unrelated)
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'accounts:read');
        }

        $this->withApiToken($user, ['accounts:read'])
            ->postJson('/api/v1/account-statements/exports', ['account_id' => $account->id])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'accounts:write');

        $this->assertSame(1, AccountStatementExport::query()->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createExport(User $user, Account $account, array $attributes = []): AccountStatementExport
    {
        $filters = app(MemberAccountStatementService::class)->normalizeFilters([]);

        return AccountStatementExport::query()->create([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'status' => AccountStatementExport::STATUS_PENDING,
            'request_fingerprint' => hash('sha256', uniqid('export', true)),
            'filters' => $filters,
            ...$attributes,
        ]);
    }
}
