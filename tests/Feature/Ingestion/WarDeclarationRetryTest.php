<?php

namespace Tests\Feature\Ingestion;

use App\Events\WarDeclared;
use App\Jobs\GenerateMilcomRecommendationsJob;
use App\Listeners\IngestMilcomIncident;
use App\Listeners\SendWarDeclaredDiscordNotification;
use App\Models\Nation;
use App\Services\SettingService;
use App\Services\SubscriptionEventProcessor;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WarDeclarationRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_war_side_effects_roll_back_the_receipt_and_retry_once(): void
    {
        cache()->forever('alliances:membership:ids', [321]);
        $payload = $this->warPayload();
        $attempts = 0;
        $listener = Mockery::mock(IngestMilcomIncident::class);
        $listener->shouldReceive('handle')
            ->andReturnUsing(function () use (&$attempts): void {
                $attempts++;

                if ($attempts === 1) {
                    throw new RuntimeException('Incident side effect failed.');
                }
            });
        $this->app->instance(IngestMilcomIncident::class, $listener);
        $processor = app(SubscriptionEventProcessor::class);

        try {
            $processor->process('war', 'create', $payload);
            $this->fail('A failed war-declaration side effect was swallowed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Incident side effect failed.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('war_declaration_receipts', ['war_id' => 901]);

        $processor->process('war', 'create', $payload);
        $attemptsAfterSuccess = $attempts;
        $processor->process('war', 'create', $payload);

        $this->assertDatabaseHas('war_declaration_receipts', ['war_id' => 901]);
        $this->assertSame($attemptsAfterSuccess, $attempts);
    }

    public function test_notification_queue_failure_does_not_roll_back_the_incident_or_receipt(): void
    {
        cache()->forever('alliances:membership:ids', [999]);
        SettingService::setDiscordWarAlertEnabled(true);
        SettingService::setDiscordWarAlertChannelId('war-alerts');
        Nation::factory()->create(['id' => 1001]);
        Nation::factory()->create(['id' => 2002]);
        Queue::fake([GenerateMilcomRecommendationsJob::class]);
        $notificationDispatcher = Mockery::mock(NotificationDispatcher::class);
        $notificationDispatcher->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Discord queue is unavailable.'));
        $this->app->instance(NotificationDispatcher::class, $notificationDispatcher);

        app(SubscriptionEventProcessor::class)->process('war', 'create', $this->warPayload());

        $this->assertDatabaseHas('war_declaration_receipts', ['war_id' => 901]);
        $this->assertDatabaseHas('milcom_incidents', [
            'war_id' => 901,
            'aggressor_nation_id' => 1001,
        ]);
        Queue::assertPushed(GenerateMilcomRecommendationsJob::class, 1);
    }

    public function test_missing_discord_nation_data_skips_the_alert_without_failing_the_declaration(): void
    {
        cache()->forever('alliances:membership:ids', [999]);
        SettingService::setDiscordWarAlertEnabled(true);
        SettingService::setDiscordWarAlertChannelId('war-alerts');
        Nation::factory()->create(['id' => 1001]);

        app(SendWarDeclaredDiscordNotification::class)->handle(new WarDeclared(
            warId: 901,
            attackerNationId: 1001,
            attackerAllianceId: 321,
            attackerAlliancePosition: 'MEMBER',
            defenderNationId: 2002,
            defenderAllianceId: 999,
            defenderAlliancePosition: 'MEMBER',
        ));

        $this->assertDatabaseCount('discord_queue', 0);
    }

    /** @return array<string, int|string> */
    private function warPayload(): array
    {
        return [
            'id' => 901,
            'date' => '2026-03-01 12:00:00',
            'reason' => 'Counter',
            'war_type' => 'ORDINARY',
            'turns_left' => 12,
            'att_id' => 1001,
            'att_alliance_id' => 321,
            'att_alliance_position' => 'MEMBER',
            'def_id' => 2002,
            'def_alliance_id' => 999,
            'def_alliance_position' => 'MEMBER',
        ];
    }
}
