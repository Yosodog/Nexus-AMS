<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\Account;
use App\Models\Nation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PWHelperService;
use App\Services\Settings\ApiAccessSettings;
use App\Services\TransactionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fixtures and the shared guard assertions for the staff bank API tests.
 */
trait BuildsStaffFinanceFixtures
{
    protected const ALLIANCE_ID = 777;

    protected const READ = 'staff-finance:read';

    protected const WRITE = 'staff-finance:write';

    protected const PAYOUTS = 'staff-finance:payouts';

    private int $nextNationId = 778_100;

    protected function useAlliance(): void
    {
        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
    }

    protected function enableDangerousEndpoints(): void
    {
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(true);
    }

    /**
     * An administrator with their own nation and the given role permissions.
     *
     * @param  list<string>  $permissions
     */
    protected function staff(array $permissions): User
    {
        $admin = $this->createVerifiedAdmin(['nation_id' => $this->createNation()->id]);
        $this->attachDiscordAccount($admin);

        return $permissions === [] ? $admin : $this->grantPermissions($admin, $permissions);
    }

    protected function createNation(): Nation
    {
        return Nation::factory()->create([
            'id' => $this->nextNationId++,
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            'alliance_position_id' => 1,
        ]);
    }

    /**
     * A member, their nation and one account.
     *
     * @param  array<string, float|int>  $balances
     * @return array{0: User, 1: Nation, 2: Account}
     */
    protected function memberWithAccount(array $balances = []): array
    {
        $nation = $this->createNation();
        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);

        return [$user, $nation, $this->createAccount($nation, $balances)];
    }

    /**
     * @param  array<string, float|int>  $balances
     */
    protected function createAccount(Nation $nation, array $balances = [], string $name = 'Primary'): Account
    {
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = $name;

        foreach ($balances as $resource => $amount) {
            $account->{$resource} = $amount;
        }

        $account->save();

        return $account->refresh();
    }

    /**
     * A withdrawal to the nation that has already left the account balance.
     *
     * @param  array<string, float|int>  $resources
     */
    protected function createWithdrawal(Account $account, array $resources = ['money' => 100], bool $requiresApproval = false): Transaction
    {
        return TransactionService::createTransaction(
            collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => $resources[$resource] ?? 0])
                ->all(),
            (int) $account->nation_id,
            $account->id,
            'withdrawal',
            note: 'Member withdrawal',
            requiresAdminApproval: $requiresApproval,
            pendingReason: $requiresApproval ? 'Over the daily limit' : null,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyKey(?string $key = null): array
    {
        return [EnsureApiIdempotency::HEADER => $key ?? (string) Str::uuid()];
    }

    /**
     * Every dangerous endpoint must refuse, in this order: while the site setting is off, a token
     * without the payouts scope, an administrator without the role permission, and a request
     * without an Idempotency-Key. Leaves dangerous endpoints enabled for the rest of the test.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $permissions  every role permission the endpoint needs
     */
    protected function assertDangerousEndpointGuards(string $uri, array $payload, array $permissions): void
    {
        $staff = $this->staff($permissions);
        $allScopes = [self::WRITE, self::PAYOUTS];

        $this->withApiToken($staff, $allScopes)
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->enableDangerousEndpoints();

        $this->withApiToken($staff, [self::WRITE])
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::PAYOUTS);

        $this->withApiToken($staff, [self::READ, self::PAYOUTS])
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', self::WRITE);

        $this->withApiToken($this->staff([]), $allScopes)
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden();

        foreach ($permissions as $missing) {
            if (count($permissions) === 1) {
                break;
            }

            $this->withApiToken($this->staff(array_values(array_diff($permissions, [$missing]))), $allScopes)
                ->postJson($uri, $payload, $this->idempotencyKey())
                ->assertForbidden();
        }

        $this->withApiToken($this->createVerifiedUser(), $allScopes)
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden();

        $this->flushHeaders()
            ->withApiToken($staff, $allScopes)
            ->postJson($uri, $payload)
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->flushHeaders();
    }
}
