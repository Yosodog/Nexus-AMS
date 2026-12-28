<?php

namespace Tests\Feature\War;

use App\Enums\WarAttackTypeEnum;
use App\Models\Nation;
use App\Models\WarAttack;
use App\Services\AllianceMembershipService;
use App\Services\War\RaidLeaderboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RaidLeaderboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $nextAttackId = 970_001;

    private Nation $enemy;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pw.alliance_id', 777);
        Cache::flush();
        app(AllianceMembershipService::class)->clear();

        $this->enemy = Nation::factory()->create(['id' => 9_001, 'alliance_id' => 888]);
    }

    public function test_victories_are_credited_to_the_victor_or_the_attacker_when_no_victor_is_recorded(): void
    {
        $closer = Nation::factory()->create(['id' => 501, 'alliance_id' => 777]);
        $fallbackCloser = Nation::factory()->create(['id' => 502, 'alliance_id' => 777]);

        $this->recordVictory(attackerId: $closer->id, victorId: $closer->id, moneyLooted: 1_000);
        $this->recordVictory(attackerId: $fallbackCloser->id, victorId: 0, moneyLooted: 500);
        $this->recordVictory(attackerId: $fallbackCloser->id, victorId: null, moneyLooted: 250);
        $this->recordVictory(attackerId: $closer->id, victorId: $this->enemy->id, moneyLooted: 9_999);
        $this->recordAttack(WarAttackTypeEnum::GROUND, attackerId: $closer->id);

        $leaderboard = app(RaidLeaderboardService::class)->buildLeaderboard(now()->subDays(7), now());

        $victories = collect($leaderboard['leaderboards']['victories'])->keyBy('id');

        $this->assertSame(1, $victories[$closer->id]['victories']);
        $this->assertSame(1_000.0, $victories[$closer->id]['money_looted']);
        $this->assertSame(2, $victories[$fallbackCloser->id]['victories']);
        $this->assertSame(750.0, $victories[$fallbackCloser->id]['money_looted']);
        $this->assertSame(3, $leaderboard['totals']['victories']);
        $this->assertSame($fallbackCloser->id, $leaderboard['totals']['top_closer']['id']);
    }

    public function test_victories_outside_the_range_are_ignored(): void
    {
        $closer = Nation::factory()->create(['id' => 503, 'alliance_id' => 777]);

        $this->recordVictory(attackerId: $closer->id, victorId: $closer->id, moneyLooted: 400, date: now()->subDays(30));

        $leaderboard = app(RaidLeaderboardService::class)->buildLeaderboard(now()->subDays(7), now());

        $this->assertSame(0, $leaderboard['totals']['victories']);
        $this->assertSame(0.0, (float) $leaderboard['totals']['money_looted']);
    }

    private function recordVictory(int $attackerId, ?int $victorId, float $moneyLooted, ?Carbon $date = null): void
    {
        $this->recordAttack(WarAttackTypeEnum::VICTORY, $attackerId, [
            'victor' => $victorId,
            'money_looted' => $moneyLooted,
            'date' => $date ?? now()->subDay(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordAttack(WarAttackTypeEnum $type, int $attackerId, array $attributes = []): void
    {
        WarAttack::query()->create(array_merge([
            'id' => $this->nextAttackId++,
            'war_id' => 880_001,
            'date' => now()->subDay(),
            'att_id' => $attackerId,
            'def_id' => $this->enemy->id,
            'type' => $type,
        ], $attributes));
    }
}
