<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Exceptions\OffshoreTransferException;
use App\Exceptions\PWQueryFailedException;
use App\Models\Alliance;
use App\Models\AuditLog;
use App\Models\Offshore;
use App\Models\OffshoreTransfer;
use App\Services\AllianceMembershipService;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use App\Services\OffshoreTransferService;
use App\Services\PWHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;
use Throwable;

class StaffOffshoresApiTest extends FeatureTestCase
{
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const SCOPES = [self::WRITE, self::PAYOUTS];

    private const API_KEY = 'offshore-api-key-secret-value';

    private const MUTATION_KEY = 'offshore-mutation-key-secret-value';

    /** @var OffshoreTransferService&object{dispatchCount: int, failWith: Throwable|null} */
    private OffshoreTransferService $transfers;

    /** @var array<string, float> */
    private array $mainBankBalances = ['money' => 5000.0, 'steel' => 25.0];

    protected function setUp(): void
    {
        parent::setUp();

        $this->useAlliance();
        config()->set('services.pw.alliance_id', self::ALLIANCE_ID);
        Event::fake();

        $membership = app(AllianceMembershipService::class);

        $offshoreService = new class($membership) extends OffshoreService
        {
            protected function fetchLiveBalances(Offshore $offshore): array
            {
                return ['money' => 750000.0, 'food' => 12.0];
            }
        };
        $this->app->instance(OffshoreService::class, $offshoreService);

        $test = $this;
        $mainBank = new class($membership, self::ALLIANCE_ID) extends MainBankService
        {
            /** @var callable(): array<string, float> */
            public $balances;

            protected function fetchLiveBalances(): array
            {
                return ($this->balances)();
            }
        };
        $mainBank->balances = fn (): array => $test->mainBankBalances;
        $this->app->instance(MainBankService::class, $mainBank);

        $this->transfers = new class($offshoreService, $membership, self::ALLIANCE_ID) extends OffshoreTransferService
        {
            public int $dispatchCount = 0;

            public ?Throwable $failWith = null;

            protected function sendFromMainToOffshore(Offshore $offshore, array $payload, string $note): void
            {
                $this->dispatch();
            }

            protected function sendFromOffshoreToMain(Offshore $offshore, array $payload, string $note): void
            {
                $this->dispatch();
            }

            private function dispatch(): void
            {
                $this->dispatchCount++;

                if ($this->failWith !== null) {
                    throw $this->failWith;
                }
            }
        };
        $this->app->instance(OffshoreTransferService::class, $this->transfers);
    }

    public function test_offshore_list_never_contains_stored_api_keys(): void
    {
        $offshore = $this->createOffshore('Vault One');
        $offshore->guardrails()->create(['resource' => 'money', 'minimum_amount' => 1000000]);
        Cache::forever("offshores:{$offshore->id}:balances", ['balances' => ['money' => 42.5], 'cached_at' => now()]);
        Cache::forever('offshores:main:balances', ['balances' => ['money' => 900.0], 'cached_at' => now()]);
        $transfer = OffshoreTransfer::query()->create([
            'user_id' => $this->staff([])->id,
            'source_type' => OffshoreTransfer::TYPE_MAIN,
            'destination_type' => OffshoreTransfer::TYPE_OFFSHORE,
            'destination_offshore_id' => $offshore->id,
            'payload' => ['money' => 100.0],
            'status' => OffshoreTransfer::STATUS_COMPLETED,
            'meta' => ['note' => 'Weekly move'],
            'completed_at' => now(),
        ]);

        $response = $this->withApiToken($this->staff(['view-offshores']), [self::READ])
            ->getJson('/api/v1/admin/offshores')
            ->assertOk()
            ->assertJsonPath('data.main_bank.balances.money', 900)
            ->assertJsonPath('data.offshores.0.id', $offshore->id)
            ->assertJsonPath('data.offshores.0.name', 'Vault One')
            ->assertJsonPath('data.offshores.0.alliance_id', $offshore->alliance_id)
            ->assertJsonPath('data.offshores.0.enabled', true)
            ->assertJsonPath('data.offshores.0.priority', 1)
            ->assertJsonPath('data.offshores.0.guardrails.money', 1000000)
            ->assertJsonPath('data.offshores.0.balances.money', 42.5)
            ->assertJsonPath('data.recent_transfers.0.id', $transfer->id)
            ->assertJsonPath('data.recent_transfers.0.status', 'completed')
            ->assertJsonPath('data.recent_transfers.0.resources.money', 100)
            ->assertJsonPath('data.recent_transfers.0.note', 'Weekly move')
            ->assertJsonPath('data.recent_transfers.0.destination_offshore.name', 'Vault One');

        $this->assertSame(
            ['id', 'name', 'alliance_id', 'enabled', 'priority', 'direct_deposit_enabled', 'guardrails', 'balances', 'balances_cached_at'],
            array_keys($response->json('data.offshores.0')),
        );

        $body = $response->getContent();
        $this->assertStringNotContainsString(self::API_KEY, $body);
        $this->assertStringNotContainsString(self::MUTATION_KEY, $body);
        $this->assertStringNotContainsString('api_key', $body);
        $this->assertStringNotContainsString('mutation_key', $body);
        $this->assertStringNotContainsString((string) $offshore->getRawOriginal('api_key'), $body);
    }

    public function test_offshore_list_needs_the_view_permission_and_the_read_scope(): void
    {
        $this->createOffshore();

        $this->withApiToken($this->staff(['manage-offshores']), [self::READ])->getJson('/api/v1/admin/offshores')->assertForbidden();
        $this->withApiToken($this->staff(['view-accounts']), [self::READ])->getJson('/api/v1/admin/offshores')->assertForbidden();
        $this->withApiToken($this->createVerifiedUser(), [self::READ])->getJson('/api/v1/admin/offshores')->assertForbidden();
        $this->withApiToken($this->staff(['view-offshores']), [self::WRITE])->getJson('/api/v1/admin/offshores')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_refreshing_balances_reads_the_game_and_writes_the_admin_page_audit_entries(): void
    {
        $offshore = $this->createOffshore();
        $manager = $this->staff(['manage-offshores']);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson("/api/v1/admin/offshores/{$offshore->id}/refresh")
            ->assertOk()
            ->assertJsonPath('data.refreshed', true)
            ->assertJsonPath('data.balances.money', 750000)
            ->assertJsonPath('data.balances.food', 12);

        $this->withApiToken($manager, [self::WRITE])
            ->postJson('/api/v1/admin/offshores/main-bank/refresh')
            ->assertOk()
            ->assertJsonPath('data.refreshed', true)
            ->assertJsonPath('data.balances.money', 5000);

        $this->assertDatabaseHas('audit_logs', ['action' => 'offshore_balances_refreshed', 'actor_id' => $manager->id, 'subject_id' => (string) $offshore->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'main_bank_balances_refreshed', 'actor_id' => $manager->id]);

        $this->withApiToken($this->staff(['view-offshores']), [self::WRITE])
            ->postJson("/api/v1/admin/offshores/{$offshore->id}/refresh")
            ->assertForbidden();
        $this->withApiToken($manager, [self::READ])
            ->postJson('/api/v1/admin/offshores/main-bank/refresh')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_offshore_transfers_are_guarded_as_a_dangerous_endpoint(): void
    {
        $offshore = $this->createOffshore();

        $this->assertDangerousEndpointGuards('/api/v1/admin/offshores/transfers', $this->mainToOffshore($offshore), ['manage-offshores']);

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    public function test_a_transfer_has_the_same_effects_as_the_admin_page_and_a_replay_does_not_send_twice(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        $manager = $this->staff(['manage-offshores']);
        $payload = $this->mainToOffshore($offshore);

        $this->actingAs($manager, 'web')
            ->post(route('admin.offshores.transfer'), $payload)
            ->assertSessionHas('alert-type', 'success');

        $token = $this->createApiToken($manager, self::SCOPES);
        $key = $this->idempotencyKey('transfer-1');

        $response = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertCreated()
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.transfer.status', 'completed')
            ->assertJsonPath('data.transfer.source_type', 'main')
            ->assertJsonPath('data.transfer.destination_type', 'offshore')
            ->assertJsonPath('data.transfer.destination_offshore.id', $offshore->id)
            ->assertJsonPath('data.transfer.resources.money', 1500)
            ->assertJsonPath('data.transfer.resources.steel', 5)
            ->assertJsonPath('data.transfer.note', 'Top up')
            ->assertJsonPath('data.transfer.requested_by.id', $manager->id);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.transfer.id', $response->json('data.transfer.id'));

        [$webTransfer, $apiTransfer] = OffshoreTransfer::query()->orderBy('id')->get()->all();
        $compared = ['user_id', 'source_type', 'source_offshore_id', 'destination_type', 'destination_offshore_id', 'payload', 'status', 'message', 'meta'];

        $this->assertDatabaseCount('offshore_transfers', 2);
        $this->assertSame(2, $this->transfers->dispatchCount);
        $this->assertEquals($webTransfer->only($compared), $apiTransfer->only($compared));
        $this->assertNull($webTransfer->idempotency_key);
        $this->assertNotNull($apiTransfer->idempotency_key);
        $this->assertEquals(
            $this->auditShape('offshore_transfer_manual', $webTransfer),
            $this->auditShape('offshore_transfer_manual', $apiTransfer),
        );
    }

    public function test_a_lost_idempotency_cache_still_cannot_send_a_transfer_twice(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        $token = $this->createApiToken($this->staff(['manage-offshores']), self::SCOPES);
        $payload = $this->mainToOffshore($offshore);
        $key = $this->idempotencyKey('transfer-durable');

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertCreated();

        Cache::flush();
        $this->useAlliance();
        $this->enableDangerousEndpoints();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertOk()
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.transfer.id', $first->json('data.transfer.id'));

        $this->assertSame(1, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'offshore_transfer_manual')->count());
    }

    public function test_offshore_to_offshore_transfers_are_rejected_before_anything_is_sent(): void
    {
        $this->enableDangerousEndpoints();
        $source = $this->createOffshore('Source');
        $destination = $this->createOffshore('Destination', 2);

        $this->withApiToken($this->staff(['manage-offshores']), self::SCOPES)
            ->postJson('/api/v1/admin/offshores/transfers', [
                'source_type' => 'offshore',
                'source_offshore_id' => $source->id,
                'destination_type' => 'offshore',
                'destination_offshore_id' => $destination->id,
                'resources' => ['money' => 100],
            ], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('destination_type')
            ->assertJsonPath('errors.destination_type.0', fn (string $message): bool => str_contains($message, 'cannot be completed atomically'));

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    public function test_transfer_input_is_validated_with_the_admin_page_rules(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        $manager = $this->staff(['manage-offshores']);

        $this->withApiToken($manager, self::SCOPES)
            ->postJson('/api/v1/admin/offshores/transfers', [
                'source_type' => 'main',
                'destination_type' => 'offshore',
                'resources' => ['money' => 0],
            ], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['destination_offshore_id', 'resources']);

        $this->withApiToken($manager, self::SCOPES)
            ->postJson('/api/v1/admin/offshores/transfers', [
                ...$this->mainToOffshore($offshore),
                'resources' => ['money' => -5],
            ], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('resources.money');

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    public function test_a_refused_transfer_fails_and_an_unconfirmed_one_needs_reconciliation(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        $token = $this->createApiToken($this->staff(['manage-offshores']), self::SCOPES);
        $payload = $this->mainToOffshore($offshore);

        $this->transfers->failWith = new OffshoreTransferException(
            'Not enough money.',
            previous: new PWQueryFailedException('Not enough money.'),
        );

        $failedKey = $this->idempotencyKey('transfer-refused');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $failedKey)
            ->assertStatus(422)
            ->assertJsonPath('code', 'transfer_failed')
            ->assertJsonPath('message', 'Transfer failed: Not enough money.')
            ->assertJsonPath('transfer_status', 'failed');

        Cache::flush();
        $this->useAlliance();
        $this->enableDangerousEndpoints();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $failedKey)
            ->assertStatus(422)
            ->assertJsonPath('code', 'transfer_failed')
            ->assertJsonPath('transfer_status', 'failed');
        $this->assertSame(1, $this->transfers->dispatchCount);

        $this->transfers->failWith = new OffshoreTransferException(
            'Connection error while executing the transfer.',
            previous: new ConnectionException('Response was lost after commit.'),
        );
        $key = $this->idempotencyKey('transfer-ambiguous');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertStatus(409)
            ->assertJsonPath('code', 'reconciliation_required')
            ->assertJsonPath('transfer_status', 'reconciliation_required');

        $this->assertSame(2, $this->transfers->dispatchCount);

        Cache::flush();
        $this->useAlliance();
        $this->enableDangerousEndpoints();
        $this->transfers->failWith = null;

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/offshores/transfers', $payload, $key)
            ->assertStatus(409)
            ->assertJsonPath('code', 'reconciliation_required');

        $this->assertSame(2, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 2);
        $this->assertSame(0, AuditLog::query()->where('action', 'offshore_transfer_manual')->count());
    }

    public function test_sweeping_the_main_bank_is_guarded_as_a_dangerous_endpoint(): void
    {
        $offshore = $this->createOffshore();

        $this->assertDangerousEndpointGuards("/api/v1/admin/offshores/{$offshore->id}/sweep", [], ['manage-offshores']);

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    public function test_a_sweep_has_the_same_effects_as_the_admin_page_and_hides_amounts_from_staff_who_cannot_see_balances(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore('Vault One');
        $manager = $this->staff(['manage-offshores']);

        $this->actingAs($manager, 'web')
            ->post(route('admin.offshores.sweep', $offshore))
            ->assertSessionHas('alert-type', 'success');

        $token = $this->createApiToken($manager, self::SCOPES);
        $key = $this->idempotencyKey('sweep-1');
        $uri = "/api/v1/admin/offshores/{$offshore->id}/sweep";

        $response = $this->withPlainApiToken($token)->postJson($uri, [], $key)
            ->assertCreated()
            ->assertJsonPath('data.swept', true)
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.message', 'Main bank sweep dispatched to Vault One.')
            ->assertJsonPath('data.transfer.status', 'completed')
            ->assertJsonPath('data.transfer.destination_offshore.id', $offshore->id)
            ->assertJsonPath('data.transfer.resources', null)
            ->assertJsonPath('data.transfer.resources_hidden', true);

        $this->withPlainApiToken($token)->postJson($uri, [], $key)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.transfer.id', $response->json('data.transfer.id'));

        [$webTransfer, $apiTransfer] = OffshoreTransfer::query()->orderBy('id')->get()->all();
        $compared = ['user_id', 'source_type', 'source_offshore_id', 'destination_type', 'destination_offshore_id', 'payload', 'status', 'message', 'meta'];

        $this->assertDatabaseCount('offshore_transfers', 2);
        $this->assertSame(2, $this->transfers->dispatchCount);
        $this->assertEquals($webTransfer->only($compared), $apiTransfer->only($compared));
        $this->assertEquals(['money' => 5000.0, 'steel' => 25.0], $apiTransfer->payload);
        $this->assertSame('Main bank sweep into Vault One', $apiTransfer->meta['note']);
        $this->assertEquals($this->auditShape('main_bank_sweep', $webTransfer), $this->auditShape('main_bank_sweep', $apiTransfer));

        $this->withApiToken($this->staff(['manage-offshores', 'view-offshores']), self::SCOPES)
            ->postJson($uri, [], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.transfer.resources.money', 5000)
            ->assertJsonPath('data.transfer.resources_hidden', false);
    }

    public function test_a_sweep_of_an_empty_main_bank_sends_nothing(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        $this->mainBankBalances = ['money' => 0.0];

        $this->withApiToken($this->staff(['manage-offshores']), self::SCOPES)
            ->postJson("/api/v1/admin/offshores/{$offshore->id}/sweep", [], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.swept', false)
            ->assertJsonPath('data.transfer', null);

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    public function test_nothing_is_sent_while_the_game_api_is_down(): void
    {
        $this->enableDangerousEndpoints();
        $offshore = $this->createOffshore();
        Cache::forever(PWHealthService::CACHE_KEY_STATUS, false);
        $manager = $this->staff(['manage-offshores']);

        foreach ([
            ['/api/v1/admin/offshores/transfers', $this->mainToOffshore($offshore)],
            ["/api/v1/admin/offshores/{$offshore->id}/sweep", []],
        ] as [$uri, $payload]) {
            $this->withApiToken($manager, self::SCOPES)
                ->postJson($uri, $payload, $this->idempotencyKey())
                ->assertStatus(503)
                ->assertJsonPath('code', 'game_api_unavailable');
        }

        $this->assertSame(0, $this->transfers->dispatchCount);
        $this->assertDatabaseCount('offshore_transfers', 0);
    }

    private function createOffshore(string $name = 'Test Offshore', int $priority = 1): Offshore
    {
        return Offshore::query()->create([
            'name' => $name,
            'alliance_id' => Alliance::factory()->create()->id,
            'enabled' => true,
            'priority' => $priority,
            'api_key' => self::API_KEY,
            'mutation_key' => self::MUTATION_KEY,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mainToOffshore(Offshore $offshore): array
    {
        return [
            'source_type' => 'main',
            'destination_type' => 'offshore',
            'destination_offshore_id' => $offshore->id,
            'resources' => ['money' => 1500, 'steel' => 5],
            'note' => 'Top up',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditShape(string $action, OffshoreTransfer $transfer): array
    {
        $log = AuditLog::query()->where('action', $action)->where('subject_id', (string) $transfer->id)->sole();

        return [
            ...$log->only(['category', 'action', 'outcome', 'severity', 'message', 'subject_type', 'actor_type', 'actor_id']),
            'related' => $log->context['related'] ?? null,
            'data' => $log->context['data'] ?? null,
        ];
    }
}
