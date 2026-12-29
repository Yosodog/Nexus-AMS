<?php

namespace Tests\Feature\API\V1\Member;

use App\Enums\AlertDeliveryStatus;
use App\Enums\AlertDestinationKind;
use App\Models\AlertDelivery;
use App\Models\AlertOccurrence;
use App\Models\AlertSubscription;
use App\Models\Alliance;
use App\Models\Nation;
use App\Models\User;
use App\Services\Alerts\AlertSubscriptionService;
use App\Services\AllianceMembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\ConfiguresDiscordQueueV2;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class AlertApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use ConfiguresDiscordQueueV2;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const SUBSCRIPTION_KEYS = [
        'id',
        'name',
        'type',
        'type_label',
        'target_id',
        'events',
        'market',
        'active',
        'status',
        'status_reason',
        'cooldown_minutes',
        'rearm_percent',
        'delivery_mode',
        'discord_enabled',
        'timezone',
        'expires_at',
        'last_evaluated_at',
        'last_triggered_at',
        'created_at',
        'updated_at',
    ];

    private Alliance $alliance;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDiscordQueueV2();
        $this->alliance = Alliance::factory()->create();
        config(['services.pw.alliance_id' => $this->alliance->id]);
        app(AllianceMembershipService::class)->refresh();

        $this->user = $this->createMember();
        $this->token = $this->createApiToken($this->user, ['alerts:read', 'alerts:write']);
    }

    public function test_a_member_can_create_list_update_pause_and_delete_an_alert(): void
    {
        $created = $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', $this->marketPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Cheap steel')
            ->assertJsonPath('data.type', 'market')
            ->assertJsonPath('data.target_id', null)
            ->assertJsonPath('data.market', ['resource' => 'steel', 'direction' => 'below', 'threshold' => 3000])
            ->assertJsonPath('data.events', [['key' => 'market.price.crossed', 'label' => 'Market price crossed']])
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.cooldown_minutes', 60)
            ->assertJsonPath('data.delivery_mode', 'immediate');
        $id = $created->json('data.id');

        $this->assertSame(self::SUBSCRIPTION_KEYS, array_keys($created->json('data')));
        $this->assertDatabaseHas('alert_subscriptions', ['id' => $id, 'user_id' => $this->user->id]);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.max_active_alerts', AlertSubscriptionService::MAX_ACTIVE_PER_USER)
            ->assertJsonPath('meta.options.nation_events.0', ['key' => 'nation.alliance.changed', 'label' => 'Nation alliance changed'])
            ->assertJsonPath('meta.options.alliance_events.1.key', 'alliance.treaty.changed')
            ->assertJsonFragment(['market_resources' => ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food', 'credits']]);

        $this->withPlainApiToken($this->token)
            ->putJson("/api/v1/alerts/{$id}", [
                'type' => 'nation',
                'name' => 'City watch',
                'target_id' => $this->user->nation_id,
                'events' => ['nation.city_count.changed', 'beige_exited'],
                'cooldown_minutes' => 90,
                'delivery_mode' => 'weekly',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.type', 'nation')
            ->assertJsonPath('data.target_id', $this->user->nation_id)
            ->assertJsonPath('data.market', null)
            ->assertJsonPath('data.events.0.key', 'nation.city_count.changed')
            ->assertJsonPath('data.events.1.key', 'nation.beige.exited')
            ->assertJsonPath('data.cooldown_minutes', 90)
            ->assertJsonPath('data.delivery_mode', 'weekly');

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/{$id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.active', false)
            ->assertJsonPath('data.status', 'paused')
            ->assertJsonPath('data.status_reason', 'user_paused');

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/{$id}/status", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.active', true);

        $this->withPlainApiToken($this->token)
            ->deleteJson("/api/v1/alerts/{$id}")
            ->assertOk()
            ->assertExactJson(['data' => ['deleted' => true]]);

        $this->assertDatabaseMissing('alert_subscriptions', ['id' => $id]);
    }

    public function test_alert_endpoints_need_their_scopes(): void
    {
        $subscription = $this->createSubscription($this->user);
        $delivery = $this->createWebDelivery($this->user);
        $readOnly = $this->createApiToken($this->user, ['alerts:read']);
        $writeOnly = $this->createApiToken($this->user, ['alerts:write']);
        $unrelated = $this->createApiToken($this->user, ['profile:read']);

        foreach (['/api/v1/alerts', '/api/v1/alerts/settings', '/api/v1/alerts/activity'] as $path) {
            $this->withPlainApiToken($unrelated)->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'alerts:read');
            $this->withPlainApiToken($writeOnly)->getJson($path)->assertForbidden();
        }

        $writes = [
            ['postJson', '/api/v1/alerts', $this->marketPayload()],
            ['postJson', '/api/v1/alerts/preview', $this->marketPayload()],
            ['postJson', '/api/v1/alerts/test', $this->marketPayload()],
            ['putJson', "/api/v1/alerts/{$subscription->id}", $this->marketPayload()],
            ['patchJson', "/api/v1/alerts/{$subscription->id}/status", ['is_active' => false]],
            ['postJson', "/api/v1/alerts/{$subscription->id}/test", []],
            ['deleteJson', "/api/v1/alerts/{$subscription->id}", []],
            ['putJson', '/api/v1/alerts/settings', $this->settingsPayload()],
            ['patchJson', "/api/v1/alerts/activity/{$delivery->id}/read", ['read' => true]],
        ];

        foreach ($writes as [$method, $path, $payload]) {
            $this->withPlainApiToken($readOnly)->{$method}($path, $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'alerts:write');
        }

        $this->assertDatabaseCount('alert_subscriptions', 1);
        $this->assertTrue($subscription->fresh()->is_active);
        $this->assertNull($delivery->fresh()->read_at);
    }

    public function test_another_members_alert_looks_like_it_does_not_exist(): void
    {
        $other = $this->createMember();
        $otherSubscription = $this->createSubscription($other);

        $this->withPlainApiToken($this->token)
            ->putJson("/api/v1/alerts/{$otherSubscription->id}", $this->marketPayload())
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/{$otherSubscription->id}/status", ['is_active' => false])
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->postJson("/api/v1/alerts/{$otherSubscription->id}/test")
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->deleteJson("/api/v1/alerts/{$otherSubscription->id}")
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->deleteJson('/api/v1/alerts/999999')
            ->assertNotFound();

        $fresh = $otherSubscription->fresh();
        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->is_active);
        $this->assertSame('nation', $fresh->type->value);
        $this->assertDatabaseCount('alert_occurrences', 0);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_creating_an_alert_validates_like_the_website(): void
    {
        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', ['type' => 'market', 'resource' => 'gold', 'direction' => 'sideways', 'threshold' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resource', 'direction', 'threshold']);

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', ['type' => 'nation'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['target_id', 'events']);

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', ['type' => 'nation', 'target_id' => $this->user->nation_id, 'events' => ['treaty_changed']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('events');

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', ['type' => 'alliance', 'target_id' => 987654321, 'events' => ['treaty_changed']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_id');

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', [...$this->marketPayload(), 'cooldown_minutes' => 1, 'expires_at' => now()->subDay()->toIso8601String()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cooldown_minutes', 'expires_at']);

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', [...$this->marketPayload(), 'submit_action' => 'preview'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('submit_action');

        $this->assertDatabaseCount('alert_subscriptions', 0);
    }

    public function test_duplicate_alerts_and_the_active_alert_limit_are_refused(): void
    {
        $this->withPlainApiToken($this->token)->postJson('/api/v1/alerts', $this->marketPayload())->assertCreated();
        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', $this->marketPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alert');

        AlertSubscription::factory()
            ->count(AlertSubscriptionService::MAX_ACTIVE_PER_USER - 1)
            ->create(['user_id' => $this->user->id]);
        $paused = $this->createSubscription($this->user, ['is_active' => false, 'status' => 'paused', 'active_fingerprint' => null]);

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts', $this->marketPayload(['resource' => 'food']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type')
            ->assertJsonPath('errors.type.0', 'You may have at most 25 active alerts.');

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/{$paused->id}/status", ['is_active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/{$paused->id}/status", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->assertSame(AlertSubscriptionService::MAX_ACTIVE_PER_USER, AlertSubscription::query()->whereBelongsTo($this->user)->active()->count());
    }

    public function test_members_who_may_not_use_alerts_are_refused_everywhere(): void
    {
        $applicant = $this->createMember(['alliance_position' => 'APPLICANT']);
        $withoutDiscord = $this->createMember(discord: false);
        $subscription = $this->createSubscription($applicant);

        foreach ([$applicant, $withoutDiscord] as $user) {
            $token = $this->createApiToken($user, ['alerts:read', 'alerts:write']);

            $this->withPlainApiToken($token)->getJson('/api/v1/alerts')->assertForbidden();
            $this->withPlainApiToken($token)->getJson('/api/v1/alerts/settings')->assertForbidden();
            $this->withPlainApiToken($token)->getJson('/api/v1/alerts/activity')->assertForbidden();
            $this->withPlainApiToken($token)->postJson('/api/v1/alerts', $this->marketPayload())->assertForbidden();
            $this->withPlainApiToken($token)->postJson('/api/v1/alerts/preview', $this->marketPayload())->assertForbidden();
            $this->withPlainApiToken($token)->postJson('/api/v1/alerts/test', $this->marketPayload())->assertForbidden();
            $this->withPlainApiToken($token)->putJson('/api/v1/alerts/settings', $this->settingsPayload())->assertForbidden();
            $this->withPlainApiToken($token)->deleteJson("/api/v1/alerts/{$subscription->id}")->assertForbidden();
        }

        $this->assertDatabaseCount('alert_subscriptions', 1);
        $this->assertDatabaseCount('alert_user_settings', 0);
    }

    public function test_a_draft_can_be_previewed_and_tested_without_being_saved(): void
    {
        $preview = $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts/preview', $this->marketPayload())
            ->assertOk()
            ->assertJsonPath('data.name', 'Cheap steel')
            ->assertJsonPath('data.type', 'market')
            ->assertJsonPath('data.condition', 'Steel below 3,000.00')
            ->assertJsonPath('data.can_save', true)
            ->assertJsonPath('data.delivery.mode', 'immediate');

        $this->assertSame(
            ['name', 'type', 'type_label', 'target_id', 'events', 'condition', 'cooldown_minutes', 'rearm_percent', 'expires_at', 'can_save', 'delivery'],
            array_keys($preview->json('data')),
        );
        $this->assertDatabaseCount('alert_subscriptions', 0);
        $this->assertDatabaseCount('alert_occurrences', 0);

        $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts/preview', ['type' => 'market'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resource', 'direction', 'threshold']);

        $test = $this->withPlainApiToken($this->token)
            ->postJson('/api/v1/alerts/test', $this->marketPayload())
            ->assertOk()
            ->assertJsonPath('data.is_test', true)
            ->assertJsonPath('data.event_key', 'market.price.crossed')
            ->assertJsonPath('data.deliveries.0.destination', 'web');

        $this->assertSame(['event_key', 'is_test', 'queued', 'deliveries'], array_keys($test->json('data')));
        $this->assertSame(
            ['id', 'alert_id', 'destination', 'delivery_mode', 'status', 'reason_code', 'scheduled_at', 'queued_at', 'delivered_at', 'failed_at'],
            array_keys($test->json('data.deliveries.0')),
        );
        $this->assertDatabaseCount('alert_subscriptions', 0);
        $this->assertDatabaseHas('alert_occurrences', ['is_test' => true, 'audience_user_id' => $this->user->id]);
    }

    public function test_alert_tests_share_one_limit_of_three_a_minute(): void
    {
        $subscription = $this->createSubscription($this->user);

        $this->withPlainApiToken($this->token)->postJson("/api/v1/alerts/{$subscription->id}/test")
            ->assertOk()
            ->assertJsonPath('data.is_test', true);
        $this->withPlainApiToken($this->token)->postJson('/api/v1/alerts/test', $this->marketPayload())->assertOk();
        $this->withPlainApiToken($this->token)->postJson("/api/v1/alerts/{$subscription->id}/test")->assertOk();

        $this->withPlainApiToken($this->token)->postJson("/api/v1/alerts/{$subscription->id}/test")
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'rate_limited')
            ->assertHeader('Retry-After');
        $this->withPlainApiToken($this->token)->postJson('/api/v1/alerts/test', $this->marketPayload())
            ->assertTooManyRequests();

        $this->assertDatabaseCount('alert_occurrences', 3);
    }

    public function test_settings_can_be_read_and_replaced(): void
    {
        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts/settings')
            ->assertOk()
            ->assertExactJson(['data' => [
                'timezone' => 'UTC',
                'quiet_hours_start' => null,
                'quiet_hours_end' => null,
                'default_digest_time' => '09:00',
                'default_digest_weekday' => 1,
                'discord_enabled' => false,
                'resource_shortfall_alerts_enabled' => false,
                'saved' => false,
            ]]);

        $this->withPlainApiToken($this->token)
            ->putJson('/api/v1/alerts/settings', $this->settingsPayload())
            ->assertOk()
            ->assertExactJson(['data' => [
                'timezone' => 'America/New_York',
                'quiet_hours_start' => '23:00',
                'quiet_hours_end' => '07:00',
                'default_digest_time' => '08:30',
                'default_digest_weekday' => 2,
                'discord_enabled' => true,
                'resource_shortfall_alerts_enabled' => false,
                'saved' => true,
            ]]);

        $this->assertDatabaseHas('alert_user_settings', ['user_id' => $this->user->id, 'timezone' => 'America/New_York']);

        $this->withPlainApiToken($this->token)
            ->putJson('/api/v1/alerts/settings', [...$this->settingsPayload(), 'timezone' => 'Mars/Olympus', 'quiet_hours_end' => '23:00', 'default_digest_weekday' => 9])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone', 'quiet_hours_end', 'default_digest_weekday']);

        $this->withPlainApiToken($this->token)
            ->putJson('/api/v1/alerts/settings', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone', 'default_digest_time', 'default_digest_weekday', 'discord_enabled']);
    }

    public function test_activity_lists_the_callers_inbox_without_the_raw_payload(): void
    {
        $first = $this->createWebDelivery($this->user, ['label' => 'Steel dropped', 'internal_reference' => 'secret-ref-123']);
        $second = $this->createWebDelivery($this->user, ['resource' => 'steel', 'direction' => 'below', 'threshold' => 3000, 'price' => 2900]);
        $this->createWebDelivery($this->createMember(), ['label' => 'Not yours']);

        $response = $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts/activity?limit=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.activity_id', $second->id)
            ->assertJsonPath('data.0.summary', 'Steel below 3,000.00')
            ->assertJsonPath('data.0.details', ['resource' => 'steel', 'direction' => 'below', 'threshold' => 3000])
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonPath('data.0.deliveries.0.destination', 'web')
            ->assertJsonPath('meta.next_cursor', $second->id);

        $this->assertSame(
            ['activity_id', 'event_key', 'event_label', 'severity', 'summary', 'details', 'is_test', 'occurred_at', 'observed_at', 'stale_at', 'read_at', 'deliveries'],
            array_keys($response->json('data.0')),
        );

        $next = $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts/activity?before_delivery_id='.$second->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.activity_id', $first->id)
            ->assertJsonPath('data.0.summary', 'Steel dropped')
            ->assertJsonPath('meta.next_cursor', null);

        $this->assertStringNotContainsString('secret-ref-123', $next->getContent());
        $this->assertStringNotContainsString('Not yours', $next->getContent());

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alerts/activity?limit=500')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('limit');
    }

    public function test_activity_can_be_marked_read_and_unread_but_only_the_callers_own(): void
    {
        $delivery = $this->createWebDelivery($this->user);
        $otherDelivery = $this->createWebDelivery($this->createMember());
        $discordDelivery = AlertDelivery::factory()->create([
            'recipient_user_id' => $this->user->id,
            'destination_kind' => AlertDestinationKind::DiscordDm,
        ]);

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/activity/{$delivery->id}/read", ['read' => true])
            ->assertOk()
            ->assertJsonPath('data.activity_id', $delivery->id);
        $this->assertNotNull($delivery->fresh()->read_at);

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/activity/{$delivery->id}/read", ['read' => false])
            ->assertOk()
            ->assertExactJson(['data' => ['activity_id' => $delivery->id, 'read_at' => null]]);

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/activity/{$delivery->id}/read", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('read');

        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/activity/{$otherDelivery->id}/read", ['read' => true])
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->patchJson("/api/v1/alerts/activity/{$discordDelivery->id}/read", ['read' => true])
            ->assertNotFound();
        $this->withPlainApiToken($this->token)
            ->patchJson('/api/v1/alerts/activity/999999/read', ['read' => true])
            ->assertNotFound();

        $this->assertNull($otherDelivery->fresh()->read_at);
        $this->assertNull($discordDelivery->fresh()->read_at);
    }

    public function test_the_alert_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.alerts.');
    }

    /**
     * @param  array<string, mixed>  $nationAttributes
     */
    private function createMember(array $nationAttributes = [], bool $discord = true): User
    {
        $nation = Nation::factory()->create([
            'alliance_id' => $this->alliance->id,
            'alliance_position' => 'MEMBER',
            ...$nationAttributes,
        ]);
        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);

        if ($discord) {
            $this->attachDiscordAccount($user, ['unlinked_at' => null]);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createSubscription(User $user, array $attributes = []): AlertSubscription
    {
        return AlertSubscription::factory()->create([
            'user_id' => $user->id,
            'target_id' => $user->nation_id,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createWebDelivery(User $user, array $payload = ['label' => 'Something happened']): AlertDelivery
    {
        $occurrence = AlertOccurrence::factory()->create([
            'audience_user_id' => $user->id,
            'event_key' => 'market.price.crossed',
            'payload' => $payload,
        ]);

        return AlertDelivery::factory()->create([
            'alert_occurrence_id' => $occurrence->id,
            'recipient_user_id' => $user->id,
            'destination_kind' => AlertDestinationKind::Web,
            'status' => AlertDeliveryStatus::Delivered,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function marketPayload(array $overrides = []): array
    {
        return [
            'type' => 'market',
            'name' => 'Cheap steel',
            'resource' => 'steel',
            'direction' => 'below',
            'threshold' => 3000,
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(): array
    {
        return [
            'timezone' => 'America/New_York',
            'quiet_hours_start' => '23:00',
            'quiet_hours_end' => '07:00',
            'default_digest_time' => '08:30',
            'default_digest_weekday' => 2,
            'discord_enabled' => true,
        ];
    }
}
