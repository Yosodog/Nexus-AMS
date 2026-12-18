<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\Account;
use App\Models\MemberTransfer;
use App\Models\Nation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

abstract class AccountsApiTestCase extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected const ALLIANCE_ID = 777;

    protected const RESOURCES = [
        'money', 'coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
        Notification::fake();
        Queue::fake();
    }

    /**
     * @param  array<string, float|int>  $balances
     * @return array{0: User, 1: Account}
     */
    protected function createMember(
        int $nationId,
        array $balances = [],
        int $allianceId = self::ALLIANCE_ID,
        bool $frozen = false,
    ): array {
        $nation = Nation::factory()->create([
            'id' => $nationId,
            'alliance_id' => $allianceId,
            'alliance_position' => 'MEMBER',
            'alliance_position_id' => 1,
        ]);

        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);

        return [$user, $this->createAccount($nation->id, 'Primary', $balances, $frozen)];
    }

    /**
     * @param  array<string, float|int>  $balances
     */
    protected function createAccount(int $nationId, string $name, array $balances = [], bool $frozen = false): Account
    {
        $account = new Account;
        $account->nation_id = $nationId;
        $account->name = $name;
        $account->frozen = $frozen;

        foreach ($balances as $resource => $amount) {
            $account->{$resource} = $amount;
        }

        $account->save();

        return $account->refresh();
    }

    protected function createPendingMemberTransfer(User $sender, Account $from, Account $to, float $money): MemberTransfer
    {
        return MemberTransfer::query()->create([
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'from_nation_id' => $from->nation_id,
            'to_nation_id' => $to->nation_id,
            'created_by' => $sender->id,
            'status' => MemberTransfer::STATUS_PENDING,
            'money' => $money,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createTransaction(Account $account, string $type, array $attributes = []): Transaction
    {
        $transaction = new Transaction;
        $transaction->nation_id = $account->nation_id;
        $transaction->transaction_type = $type;
        $transaction->is_pending = false;
        $transaction->money = 100;

        if ($type === 'deposit') {
            $transaction->to_account_id = $account->id;
        } else {
            $transaction->from_account_id = $account->id;
        }

        foreach ($attributes as $key => $value) {
            $transaction->{$key} = $value;
        }

        $transaction->save();

        return $transaction;
    }

    /**
     * Answer the blockade lookup the way Politics & War does.
     *
     * @param  list<array<string, int>>  $wars
     */
    protected function fakeWars(array $wars = []): void
    {
        config(['services.pw.api_key' => 'test-api-key']);

        Http::fake([
            '*' => Http::response([
                'data' => [
                    'wars' => [
                        'data' => $wars,
                        'paginatorInfo' => [
                            'perPage' => 1000,
                            'count' => count($wars),
                            'lastPage' => 1,
                        ],
                    ],
                ],
            ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyKey(?string $key = null): array
    {
        return [EnsureApiIdempotency::HEADER => $key ?? (string) Str::uuid()];
    }

    /**
     * Resource amounts as they come back from JSON, where a whole number decodes as an integer.
     *
     * @param  array<string, float|int>  $amounts
     * @return array<string, float|int>
     */
    protected function balances(float|int $money = 0, array $amounts = []): array
    {
        return json_decode(json_encode([
            ...array_fill_keys(self::RESOURCES, 0),
            'money' => $money,
            ...$amounts,
        ], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }
}
