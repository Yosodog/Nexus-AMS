<?php

namespace Tests\Feature\Migrations;

use App\Models\Nation;
use App\Models\WarCounter;
use App\Models\WarPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConfiguresDiscordQueueV2;
use Tests\TestCase;

class ArchiveOpenLegacyMilcomRecordsMigrationTest extends TestCase
{
    use ConfiguresDiscordQueueV2;
    use RefreshDatabase;

    public function test_open_plans_and_counters_are_archived_and_their_rooms_are_queued_once(): void
    {
        $this->configureDiscordQueueV2();
        $planning = WarPlan::query()->create(['name' => 'Open plan', 'status' => 'planning']);
        $active = WarPlan::query()->create(['name' => 'Active plan', 'status' => 'active']);
        $draftCounter = $this->createCounter('draft', '423456789012345678');
        $activeCounter = $this->createCounter('active');

        $this->migration()->up();
        $this->migration()->up();

        foreach ([$planning, $active, $draftCounter, $activeCounter] as $record) {
            $this->assertSame('archived', $record->fresh()->status);
            $this->assertNotNull($record->fresh()->archived_at);
        }

        $this->assertNull($draftCounter->fresh()->active_key);
        $this->assertNull($activeCounter->fresh()->active_key);
        $this->assertDatabaseCount('discord_queue', 1);
        $this->assertDatabaseHas('discord_queue', [
            'action' => 'WAR_ROOM_ARCHIVE',
            'lane' => 'side_effects',
            'payload->discord_channel_id' => '423456789012345678',
            'dedupe_key' => "legacy-war-counter:{$draftCounter->id}:archive:v2-cutover",
        ]);
    }

    public function test_records_archived_earlier_keep_their_archive_time_and_queue_nothing(): void
    {
        $this->configureDiscordQueueV2();
        $archivedAt = now()->subMonth()->startOfSecond();
        $plan = WarPlan::query()->create([
            'name' => 'Old plan',
            'status' => 'archived',
            'archived_at' => $archivedAt,
        ]);
        $counter = $this->createCounter('archived', '423456789012345678', ['archived_at' => $archivedAt]);

        $this->migration()->up();

        $this->assertTrue($plan->fresh()->archived_at->equalTo($archivedAt));
        $this->assertTrue($counter->fresh()->archived_at->equalTo($archivedAt));
        $this->assertDatabaseCount('discord_queue', 0);
    }

    public function test_counters_are_archived_when_discord_is_not_connected(): void
    {
        $counter = $this->createCounter('active', '423456789012345678');

        $this->migration()->up();

        $this->assertSame('archived', $counter->fresh()->status);
        $this->assertNull($counter->fresh()->active_key);
        $this->assertDatabaseCount('discord_queue', 0);
    }

    /** @param  array<string, mixed>  $attributes */
    private function createCounter(string $status, ?string $channelId = null, array $attributes = []): WarCounter
    {
        return WarCounter::query()->create([
            'aggressor_nation_id' => Nation::factory()->create()->id,
            'status' => $status,
            'team_size' => 3,
            'war_declaration_type' => 'ordinary',
            'discord_channel_id' => $channelId,
            ...$attributes,
        ]);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_27_231944_archive_open_legacy_milcom_records.php');
    }
}
