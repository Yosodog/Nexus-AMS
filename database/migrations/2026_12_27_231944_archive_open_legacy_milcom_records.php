<?php

use App\Enums\DiscordQueueAction;
use App\Enums\DiscordQueueLane;
use App\Services\Discord\DiscordQueueService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Milcom v1 no longer has screens or jobs that can close its plans and counters, so any that are
 * still open move to the read-only archive here. This replaces the removed `milcom:v2-cutover`
 * command and changes nothing on installs that already ran it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->queueDiscordRoomArchives();

        $archivedAt = now();

        DB::table('war_plans')
            ->whereIn('status', ['planning', 'active'])
            ->update([
                'status' => 'archived',
                'archived_at' => $archivedAt,
                'updated_at' => $archivedAt,
            ]);

        DB::table('war_counters')
            ->whereIn('status', ['draft', 'active'])
            ->update([
                'status' => 'archived',
                'active_key' => null,
                'archived_at' => $archivedAt,
                'updated_at' => $archivedAt,
            ]);
    }

    /**
     * The previous status is not recorded, and the previous release reads archived rows correctly.
     */
    public function down(): void
    {
        //
    }

    /**
     * Rooms are queued before the counters close so that a rerun after an interruption still finds
     * them; the dedupe key stops a second command. An install without a working Discord connection
     * must still be able to upgrade, so a room that cannot be queued is logged and left open.
     */
    private function queueDiscordRoomArchives(): void
    {
        DB::table('war_counters')
            ->whereIn('status', ['draft', 'active'])
            ->whereNotNull('discord_channel_id')
            ->orderBy('id')
            ->get(['id', 'discord_channel_id'])
            ->each(function (object $counter): void {
                $channelId = trim((string) $counter->discord_channel_id);

                if ($channelId === '') {
                    return;
                }

                try {
                    app(DiscordQueueService::class)->enqueue(
                        action: DiscordQueueAction::WarRoomArchive,
                        payload: [
                            'discord_channel_id' => $channelId,
                            'source' => [
                                'type' => 'war_counter',
                                'id' => (int) $counter->id,
                            ],
                            'archive' => [
                                'lock' => true,
                                'title_prefix' => '[Archived] ',
                            ],
                            'archived_at' => now()->toIso8601String(),
                        ],
                        lane: DiscordQueueLane::SideEffects,
                        dedupeKey: "legacy-war-counter:{$counter->id}:archive:v2-cutover",
                    );
                } catch (Throwable $exception) {
                    Log::warning('A Milcom v1 Discord room could not be queued for archiving.', [
                        'war_counter_id' => (int) $counter->id,
                        'discord_channel_id' => $channelId,
                        'exception_class' => $exception::class,
                        'message' => $exception->getMessage(),
                    ]);
                }
            });
    }
};
