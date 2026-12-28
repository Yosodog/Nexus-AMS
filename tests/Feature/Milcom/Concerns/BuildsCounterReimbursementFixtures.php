<?php

namespace Tests\Feature\Milcom\Concerns;

use App\Domain\Milcom\Enums\AssignmentStatus;
use App\Domain\Milcom\Enums\ObjectiveStatus;
use App\Domain\Milcom\Enums\OperationStatus;
use App\Domain\Milcom\Enums\OperationType;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\MilcomOperation;
use App\Models\Nation;
use App\Models\TradePrice;
use App\Models\User;
use App\Models\War;
use App\Services\PWHelperService;
use Illuminate\Support\Str;

trait BuildsCounterReimbursementFixtures
{
    use BuildsMilcomFixtures;

    protected function createPaymaster(array $permissions = ['manage-war-room', 'manage-accounts']): User
    {
        $user = $this->createVerifiedAdmin(['nation_id' => 990001]);
        $this->attachDiscordAccount($user);

        return $this->grantPermissions($user, $permissions);
    }

    protected function createMember(): Nation
    {
        $alliance = Alliance::query()->find(777) ?? Alliance::factory()->create(['id' => 777]);

        return Nation::factory()->create(['alliance_id' => $alliance->id, 'alliance_position' => 'MEMBER']);
    }

    protected function createAggressor(): Nation
    {
        $alliance = Alliance::query()->find(888) ?? Alliance::factory()->create(['id' => 888]);

        return Nation::factory()->create(['alliance_id' => $alliance->id, 'alliance_position' => 'MEMBER']);
    }

    protected function createBankAccount(Nation $nation): Account
    {
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = 'Primary';
        $account->save();

        return $account;
    }

    protected function createCounter(Nation $aggressor, array $attributes = [], array $objectiveAttributes = []): MilcomOperation
    {
        $counter = $this->createMilcomOperation([
            'type' => OperationType::Counter,
            'status' => OperationStatus::Active,
            'name' => 'Counter: '.$aggressor->nation_name,
            'approved_at' => now(),
            ...$attributes,
        ]);
        $this->createMilcomObjective($counter, $aggressor, [
            'status' => ObjectiveStatus::Engaged,
            ...$objectiveAttributes,
        ]);

        return $counter;
    }

    protected function closeCounter(MilcomOperation $counter, OperationStatus $status = OperationStatus::Completed): void
    {
        $counter->objectives()->firstOrFail()->update([
            'status' => ObjectiveStatus::Completed,
            'completed_at' => now(),
        ]);
        $counter->update(['status' => $status, 'completed_at' => now()]);
    }

    protected function assignMember(MilcomOperation $counter, Nation $member, AssignmentStatus $status): void
    {
        $this->createAssignment($counter->objectives()->firstOrFail(), $member, ['status' => $status]);
    }

    /** An aggressor's war on a member that costs $50 in soldiers, $1,000 in infrastructure and 20 gasoline. */
    protected function createIncomingWar(int $id, Nation $aggressor, Nation $member, array $attributes = []): War
    {
        return $this->createWar($id, $aggressor, $member, [
            'def_soldiers_lost' => 10,
            'att_infra_destroyed_value' => 1000,
            'def_gas_used' => 20,
            ...$attributes,
        ]);
    }

    protected function createTradePrice(int $steel, int $aluminum): void
    {
        $price = new TradePrice;

        foreach (PWHelperService::resources(false, true) as $resource) {
            $price->{$resource} = 100;
        }

        $price->date = now();
        $price->steel = $steel;
        $price->aluminum = $aluminum;
        $price->save();
    }

    /** @return array<string, mixed> */
    protected function paymentPayload(Nation $member, Account $account, array $overrides = []): array
    {
        return [
            'nation_id' => $member->id,
            'account_id' => $account->id,
            'gasoline' => 0,
            'munitions' => 0,
            'steel' => 0,
            'aluminum' => 0,
            'unit_loss_cost' => 0,
            'infra_loss_cost' => 0,
            'idempotency_key' => (string) Str::uuid(),
            ...$overrides,
        ];
    }
}
