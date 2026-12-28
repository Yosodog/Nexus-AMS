<?php

namespace Tests\Integration;

use App\Enums\WarAttackTypeEnum;
use App\Models\Nation;
use App\Models\WarAttack;
use App\Services\AllianceMembershipService;
use App\Services\War\RaidLeaderboardService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Guards behaviour that differs between MySQL 8 and MariaDB. CI runs this suite on both.
 */
class MariaDbCompatibilityTest extends MySqlIntegrationTestCase
{
    public function test_migrated_schema_has_no_self_updating_timestamp_columns(): void
    {
        $sessionSetting = DB::selectOne('SELECT @@SESSION.explicit_defaults_for_timestamp AS value');

        $this->assertSame(1, (int) $sessionSetting->value);

        $this->assertSame([], $this->selfUpdatingColumns()->all());
    }

    public function test_repair_migration_stops_legacy_timestamps_from_updating_themselves(): void
    {
        $columns = ['direct_deposit_enrollments' => 'enrolled_at', 'discord_accounts' => 'linked_at'];

        foreach ($columns as $table => $column) {
            DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }

        $this->assertSame(array_keys($columns), $this->selfUpdatingColumns()->pluck('TABLE_NAME')->sort()->values()->all());

        $migration = require database_path('migrations/2026_12_17_040308_stop_enrollment_and_link_timestamps_from_updating_themselves.php');
        $migration->up();
        $migration->up();

        $this->assertSame([], $this->selfUpdatingColumns()->all());

        foreach ($columns as $table => $column) {
            $definition = DB::table('information_schema.COLUMNS')
                ->whereRaw('TABLE_SCHEMA = DATABASE()')
                ->where('TABLE_NAME', $table)
                ->where('COLUMN_NAME', $column)
                ->first(['IS_NULLABLE', 'COLUMN_DEFAULT']);

            $this->assertSame('NO', $definition->IS_NULLABLE);
            $this->assertNull($definition->COLUMN_DEFAULT);
        }
    }

    public function test_raid_leaderboard_victory_totals_run_under_only_full_group_by(): void
    {
        config()->set('services.pw.alliance_id', 777);
        Cache::flush();
        app(AllianceMembershipService::class)->clear();

        $closer = Nation::factory()->create(['id' => 601, 'alliance_id' => 777]);
        $fallbackCloser = Nation::factory()->create(['id' => 602, 'alliance_id' => 777]);
        $enemy = Nation::factory()->create(['id' => 9_601, 'alliance_id' => 888]);

        foreach ([[$closer->id, $closer->id, 1_000], [$fallbackCloser->id, 0, 500], [$fallbackCloser->id, null, 250]] as $index => [$attackerId, $victorId, $moneyLooted]) {
            WarAttack::query()->create([
                'id' => 990_001 + $index,
                'war_id' => 880_001,
                'date' => now()->subDay(),
                'att_id' => $attackerId,
                'def_id' => $enemy->id,
                'type' => WarAttackTypeEnum::VICTORY,
                'victor' => $victorId,
                'money_looted' => $moneyLooted,
            ]);
        }

        $leaderboard = app(RaidLeaderboardService::class)->buildLeaderboard(now()->subDays(7), now());
        $victories = collect($leaderboard['leaderboards']['victories'])->keyBy('id');

        $this->assertSame(1, $victories[$closer->id]['victories']);
        $this->assertSame(2, $victories[$fallbackCloser->id]['victories']);
        $this->assertSame(750.0, $victories[$fallbackCloser->id]['money_looted']);
    }

    /**
     * @return Collection<int, object{TABLE_NAME: string, COLUMN_NAME: string}>
     */
    private function selfUpdatingColumns(): Collection
    {
        return DB::table('information_schema.COLUMNS')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('EXTRA', 'like', '%on update%')
            ->orderBy('TABLE_NAME')
            ->get(['TABLE_NAME', 'COLUMN_NAME']);
    }
}
