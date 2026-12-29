<?php

namespace Tests\Feature\API\V1\Defense;

use App\Models\Account;
use App\Models\DiscordAccount;
use App\Models\Nation;
use App\Models\NationAccount;
use App\Models\NationMilitary;
use App\Models\User;
use App\Models\War;
use App\Services\AllianceMembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

/**
 * Fixtures shared by the member defense API tests. The alliance under test is 777.
 */
abstract class DefenseApiTestCase extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected const ALLIANCE_ID = 777;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Notification::fake();
        config()->set('services.pw.alliance_id', self::ALLIANCE_ID);
        Cache::flush();
        app(AllianceMembershipService::class)->clear();
    }

    /**
     * @param  array<string, mixed>  $nationAttributes
     * @return array{0: User, 1: Nation}
     */
    protected function member(array $nationAttributes = [], bool $withDiscord = false): array
    {
        $nation = $this->nation([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            ...$nationAttributes,
        ]);
        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);

        if ($withDiscord) {
            DiscordAccount::factory()->create([
                'user_id' => $user->id,
                'discord_id' => (string) (200000000000000000 + $nation->id),
                'unlinked_at' => null,
            ]);
        }

        return [$user, $nation];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, int>  $military
     */
    protected function nation(array $attributes = [], array $military = []): Nation
    {
        $nation = Nation::factory()->create([
            'alliance_id' => 999,
            'alliance_position' => 'MEMBER',
            'vacation_mode_turns' => 0,
            'offensive_wars_count' => 0,
            'defensive_wars_count' => 0,
            ...$attributes,
        ]);

        NationAccount::query()->create(['nation_id' => $nation->id, 'last_active' => now()->subHour()]);
        NationMilitary::query()->create([
            'nation_id' => $nation->id,
            ...array_fill_keys([
                'missiles', 'nukes', 'spies',
                'soldiers_today', 'tanks_today', 'aircraft_today', 'ships_today', 'missiles_today', 'nukes_today', 'spies_today',
                'soldier_casualties', 'soldier_kills', 'tank_casualties', 'tank_kills', 'aircraft_casualties', 'aircraft_kills',
                'ship_casualties', 'ship_kills', 'missile_casualties', 'missile_kills', 'nuke_casualties', 'nuke_kills',
                'spy_casualties', 'spy_kills', 'spy_attacks',
            ], 0),
            'soldiers' => 100000,
            'tanks' => 5000,
            'aircraft' => 1000,
            'ships' => 50,
            ...$military,
        ]);

        return $nation;
    }

    protected function account(Nation $nation, string $name = 'Primary'): Account
    {
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = $name;
        $account->save();

        return $account;
    }

    /**
     * An active war in which the attacker blockades the defender.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function war(Nation $attacker, Nation $defender, array $attributes = []): War
    {
        return War::query()->create([
            'att_id' => $attacker->id,
            'def_id' => $defender->id,
            'att_alliance_id' => $attacker->alliance_id,
            'def_alliance_id' => $defender->alliance_id,
            'reason' => 'API test war',
            'turns_left' => 60,
            'naval_blockade' => $attacker->id,
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyKey(string $key = 'defense-test-key-1'): array
    {
        return ['Idempotency-Key' => $key];
    }
}
