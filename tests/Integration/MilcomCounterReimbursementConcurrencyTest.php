<?php

namespace Tests\Integration;

use App\Models\Account;
use App\Models\MilcomCounterReimbursement;
use App\Models\MilcomOperation;
use App\Models\Nation;
use App\Models\User;
use App\Services\Milcom\CounterReimbursementService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Feature\Milcom\Concerns\BuildsCounterReimbursementFixtures;
use Throwable;

class MilcomCounterReimbursementConcurrencyTest extends MySqlIntegrationTestCase
{
    use BuildsCounterReimbursementFixtures;

    private User $paymaster;

    private Nation $aggressor;

    private Nation $member;

    private Account $account;

    private MilcomOperation $counter;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('milcom.v2_enabled', true);
        Cache::forever('alliances:membership:ids', [777]);

        $this->paymaster = $this->createPaymaster();
        $this->aggressor = $this->createAggressor();
        $this->member = $this->createMember();
        $this->account = $this->createBankAccount($this->member);
        $this->counter = $this->createCounter($this->aggressor);
        $this->createIncomingWar(1001, $this->aggressor, $this->member);
    }

    public function test_concurrent_payments_cannot_exceed_the_remaining_losses(): void
    {
        $results = $this->runConcurrently(array_fill(0, 4, fn (): array => $this->payResult($this->counter, 600)));

        $this->assertCount(1, collect($results)->where('status', 'paid'), json_encode($results));
        $this->assertCount(3, collect($results)->where('class', ValidationException::class), json_encode($results));
        $this->assertPaid(600, 1);
    }

    public function test_concurrent_copies_of_one_payment_pay_once(): void
    {
        $key = (string) Str::uuid();
        $results = $this->runConcurrently(array_fill(0, 4, fn (): array => $this->payResult($this->counter, 200, $key)));

        $this->assertCount(1, collect($results)->where('status', 'paid'), json_encode($results));
        $this->assertCount(3, collect($results)->where('status', 'repeated'), json_encode($results));
        $this->assertPaid(200, 1);
    }

    public function test_concurrent_partial_payments_that_fit_are_all_kept(): void
    {
        $results = $this->runConcurrently(array_fill(0, 4, fn (): array => $this->payResult($this->counter, 250)));

        $this->assertCount(4, collect($results)->where('status', 'paid'), json_encode($results));
        $this->assertPaid(1000, 4);
        $this->assertSame([1, 2, 3, 4], MilcomCounterReimbursement::query()
            ->orderBy('payment_number')
            ->pluck('payment_number')
            ->all());
    }

    public function test_two_counters_cannot_pay_for_the_same_war_at_once(): void
    {
        $other = $this->createCounter($this->aggressor);

        $results = $this->runConcurrently([
            fn (): array => $this->payResult($this->counter, 1000),
            fn (): array => $this->payResult($other, 1000),
        ]);

        $this->assertCount(1, collect($results)->where('status', 'paid'), json_encode($results));
        $this->assertCount(1, collect($results)->where('class', ValidationException::class), json_encode($results));
        $this->assertPaid(1000, 1);
        $this->assertDatabaseCount('milcom_counter_reimbursement_wars', 1);
    }

    public function test_the_database_rejects_a_reused_payment_number(): void
    {
        $this->payResult($this->counter, 100);
        $payment = MilcomCounterReimbursement::query()->sole();

        $this->expectException(UniqueConstraintViolationException::class);

        MilcomCounterReimbursement::query()->create([
            ...$payment->only(['operation_id', 'nation_id', 'payment_number', 'account_id']),
            'idempotency_key' => 'different-key',
        ]);
    }

    private function assertPaid(float $money, int $payments): void
    {
        $this->assertSame($money, (float) $this->account->fresh()->money);
        $this->assertDatabaseCount('milcom_counter_reimbursements', $payments);
        $this->assertDatabaseCount('manual_transactions', $payments);
    }

    /** @return array{status: string} */
    private function payResult(MilcomOperation $counter, float $amount, ?string $key = null): array
    {
        $this->actingAs($this->paymaster);
        $payment = app(CounterReimbursementService::class)->pay(
            $counter,
            $this->paymaster,
            $this->paymentPayload($this->member, $this->account, [
                'infra_loss_cost' => $amount,
                'idempotency_key' => $key ?? (string) Str::uuid(),
            ]),
        );

        return ['status' => $payment->wasRecentlyCreated ? 'paid' : 'repeated'];
    }

    /**
     * @param  list<Closure(): array<string, mixed>>  $workers
     * @return list<array<string, mixed>>
     */
    private function runConcurrently(array $workers): array
    {
        $basePath = sys_get_temp_dir().'/nexus-reimbursement-'.Str::uuid();
        $gatePath = $basePath.'.gate';
        $processes = [];

        DB::disconnect('mysql');
        DB::purge('mysql');

        foreach ($workers as $index => $worker) {
            $processId = pcntl_fork();

            if ($processId === -1) {
                throw new RuntimeException('Unable to fork a reimbursement worker.');
            }

            if ($processId === 0) {
                while (! is_file($gatePath)) {
                    usleep(1_000);
                    clearstatcache(true, $gatePath);
                }

                DB::purge('mysql');
                DB::reconnect('mysql');

                try {
                    $result = $worker();
                } catch (Throwable $exception) {
                    $result = [
                        'status' => 'error',
                        'class' => $exception::class,
                        'message' => $exception->getMessage(),
                    ];
                }

                file_put_contents("{$basePath}.{$index}.json", json_encode($result, JSON_THROW_ON_ERROR));
                exit(0);
            }

            $processes[] = $processId;
        }

        file_put_contents($gatePath, 'go');

        foreach ($processes as $processId) {
            pcntl_waitpid($processId, $status);

            if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
                throw new RuntimeException("Reimbursement worker [{$processId}] failed.");
            }
        }

        DB::purge('mysql');
        DB::reconnect('mysql');

        try {
            return array_map(
                fn (int $index): array => json_decode(
                    (string) file_get_contents("{$basePath}.{$index}.json"),
                    true,
                    flags: JSON_THROW_ON_ERROR,
                ),
                array_keys($workers),
            );
        } finally {
            @unlink($gatePath);

            foreach (array_keys($workers) as $index) {
                @unlink("{$basePath}.{$index}.json");
            }
        }
    }
}
