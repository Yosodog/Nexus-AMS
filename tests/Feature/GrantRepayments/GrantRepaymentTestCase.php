<?php

namespace Tests\Feature\GrantRepayments;

use App\Enums\GrantRepaymentProgram;
use App\Enums\LoanStatus;
use App\Models\Account;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Models\Loan;
use App\Models\Nation;
use App\Models\User;
use App\Services\Settings\FinancePolicySettings;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\BuildsTestUsers;
use Tests\TestCase;

abstract class GrantRepaymentTestCase extends TestCase
{
    use BuildsTestUsers;
    use RefreshDatabase;

    protected const ALLIANCE_ID = 777;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-29 12:00:00');
        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
    }

    protected function requireRepayment(int $days = 30, GrantRepaymentProgram ...$programs): void
    {
        foreach ($programs ?: GrantRepaymentProgram::cases() as $program) {
            app(FinancePolicySettings::class)->setGrantRepaymentPolicy($program, true, $days);
        }
    }

    protected function member(array $attributes = []): Nation
    {
        return Nation::factory()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            ...$attributes,
        ]);
    }

    protected function formerMember(array $attributes = []): Nation
    {
        return $this->member(['alliance_id' => null, 'alliance_position' => 'NOALLIANCE', ...$attributes]);
    }

    protected function account(Nation $nation): Account
    {
        return Account::query()->where('nation_id', $nation->id)->first()
            ?? Account::query()->forceCreate(['nation_id' => $nation->id, 'name' => 'Primary']);
    }

    protected function cityGrant(Nation $nation, ?CarbonInterface $stayUntil, array $attributes = []): CityGrantRequest
    {
        return CityGrantRequest::query()->create([
            'city_number' => 21,
            'grant_amount' => 150_000_000,
            'nation_id' => $nation->id,
            'account_id' => $this->account($nation)->id,
            'status' => 'approved',
            'approved_at' => now()->subDays(10),
            'stay_until' => $stayUntil,
            ...$attributes,
        ]);
    }

    protected function grant(Nation $nation, ?CarbonInterface $stayUntil, array $attributes = []): GrantApplication
    {
        $program = Grants::query()->where('slug', 'warchest')->first() ?? Grants::query()->forceCreate([
            'name' => 'Warchest',
            'slug' => 'warchest',
            'description' => 'Starter resources',
            'money' => 5_000_000,
            'steel' => 1_000,
            'is_enabled' => true,
            'is_one_time' => false,
        ]);

        return GrantApplication::query()->create([
            'grant_id' => $program->id,
            'program_name_snapshot' => 'Warchest',
            'program_version_snapshot' => 1,
            'nation_id' => $nation->id,
            'account_id' => $this->account($nation)->id,
            'status' => 'approved',
            'approved_at' => now()->subDays(5),
            'stay_until' => $stayUntil,
            'money' => 5_000_000,
            'steel' => 1_000,
            ...$attributes,
        ]);
    }

    protected function loan(Nation $nation, LoanStatus $status = LoanStatus::Approved): Loan
    {
        return Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $this->account($nation)->id,
            'amount' => 1_000_000,
            'remaining_balance' => 750_000,
            'accrued_interest_due' => 2_500,
            'interest_rate' => 5,
            'term_weeks' => 10,
            'status' => $status,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function staff(array $permissions, array $attributes = []): User
    {
        $admin = $this->grantPermissions(
            $this->createVerifiedAdmin(['nation_id' => $this->member()->id, ...$attributes]),
            $permissions,
        );
        $this->attachDiscordAccount($admin);

        return $this->enableTwoFactor($admin);
    }
}
