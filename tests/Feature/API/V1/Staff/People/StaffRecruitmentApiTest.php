<?php

namespace Tests\Feature\API\V1\Staff\People;

use App\Models\Nation;
use App\Models\RecruitedNation;
use App\Models\RecruitmentMessage;
use App\Models\User;
use App\Services\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffRecruitmentApiTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        config()->set('services.pw.alliance_id', 777);

        // The migrations seed a default pitch and a follow-up template; start from an empty table.
        RecruitmentMessage::query()->withTrashed()->forceDelete();
    }

    public function test_the_overview_returns_messages_stats_and_recent_recipients_without_settings(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00 UTC'));
        SettingService::setRecruitmentFollowUpSubject('Secret follow-up subject');
        $active = RecruitmentMessage::factory()->create([
            'name' => 'High Growth Pitch',
            'subject' => 'Join us',
            'message' => '<p>Apply at {apply_link}</p>',
            'lifetime_sends' => 100,
            'lifetime_clicks' => 20,
            'current_sends' => 50,
            'current_clicks' => 10,
        ]);
        $paused = RecruitmentMessage::factory()->inactive()->create([
            'lifetime_sends' => 100,
            'lifetime_clicks' => 10,
            'current_sends' => 40,
            'current_clicks' => 4,
        ]);
        RecruitmentMessage::factory()->followUp()->create(['name' => 'Follow-up template']);
        $joined = Nation::factory()->create(['alliance_id' => 777, 'leader_name' => 'Joined Leader']);
        RecruitedNation::query()->create([
            'nation_id' => $joined->id,
            'recruitment_message_id' => $active->id,
            'primary_sent_at' => now()->subHour(),
            'follow_up_scheduled_for' => now()->addDays(2),
        ]);

        $response = $this->withApiToken($this->admin(['view-recruitment']), ['staff-people:read'])
            ->getJson('/api/v1/admin/recruitment')
            ->assertOk()
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.id', $paused->id)
            ->assertJsonPath('data.messages.1.is_active', false)
            ->assertJsonPath('data.stats', [
                'active_messages' => 1,
                'cohort_started_at' => null,
                'current_sends' => 50,
                'current_clicks' => 10,
                'current_click_rate' => 20,
                'lifetime_sends' => 200,
                'lifetime_clicks' => 30,
                'lifetime_click_rate' => 15,
            ])
            ->assertJsonPath('data.recent_recipients', [[
                'nation_id' => $joined->id,
                'leader_name' => 'Joined Leader',
                'joined' => true,
                'message_id' => $active->id,
                'message_name' => 'High Growth Pitch',
                'sent_at' => '2026-12-10T11:00:00+00:00',
                'follow_up_scheduled_for' => '2026-12-12T12:00:00+00:00',
                'follow_up_sent_at' => null,
            ]]);

        $this->assertSame([
            'id' => $active->id,
            'name' => 'High Growth Pitch',
            'subject' => 'Join us',
            'message' => '<p>Apply at {apply_link}</p>',
            'is_active' => true,
            'tracking_url' => $active->tracking_url,
            'current_sends' => 50,
            'current_clicks' => 10,
            'current_click_rate' => 20,
            'lifetime_sends' => 100,
            'lifetime_clicks' => 20,
            'lifetime_click_rate' => 20,
            'created_at' => $active->created_at->toIso8601String(),
            'updated_at' => $active->updated_at->toIso8601String(),
        ], $response->json('data.messages.0'));

        $this->assertSame(['messages', 'stats', 'recent_recipients'], array_keys($response->json('data')));
        $this->assertStringNotContainsString('Secret follow-up subject', $response->getContent());
        $this->assertStringNotContainsString('Follow-up template', $response->getContent());
    }

    public function test_creating_a_message_resets_the_current_test_and_is_audited(): void
    {
        $admin = $this->admin(['view-recruitment', 'manage-recruitment']);
        $existing = RecruitmentMessage::factory()->create([
            'lifetime_sends' => 150,
            'lifetime_clicks' => 30,
            'current_sends' => 60,
            'current_clicks' => 12,
        ]);

        $response = $this->withApiToken($admin, ['staff-people:write'])
            ->postJson('/api/v1/admin/recruitment/messages', [
                'name' => 'New Challenger',
                'subject' => 'Fresh Offer',
                'message' => '<p>Perks at {apply_link}</p>',
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'New Challenger')
            ->assertJsonPath('data.subject', 'Fresh Offer')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.current_sends', 0)
            ->assertJsonPath('data.lifetime_sends', 0);

        $existing->refresh();
        $this->assertSame(150, $existing->lifetime_sends);
        $this->assertSame(0, $existing->current_sends);
        $this->assertSame(0, $existing->current_clicks);
        $this->assertNotNull(SettingService::getRecruitmentCurrentCohortStartedAt());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'recruitment_message_created',
            'actor_id' => $admin->id,
        ]);
        $this->assertNotEmpty(RecruitmentMessage::query()->findOrFail($response->json('data.id'))->tracking_key);

        $this->withApiToken($admin, ['staff-people:write'])
            ->postJson('/api/v1/admin/recruitment/messages', [
                'name' => 'Paused Challenger',
                'subject' => 'Paused Offer',
                'message' => '<p>Body</p>',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_message_validation_matches_the_admin_form(): void
    {
        $admin = $this->admin(['manage-recruitment']);
        $message = RecruitmentMessage::factory()->create();

        $this->withApiToken($admin, ['staff-people:write'])
            ->postJson('/api/v1/admin/recruitment/messages', ['subject' => str_repeat('x', 51)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'subject', 'message'])
            ->assertJsonPath('errors.subject.0', 'The subject may not exceed 50 characters (Politics & War in-game limit).');

        $this->withApiToken($admin, ['staff-people:write'])
            ->putJson("/api/v1/admin/recruitment/messages/{$message->id}", ['name' => 'Only a name'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subject', 'message']);

        $this->assertDatabaseCount('recruitment_messages', 1);
    }

    public function test_a_message_can_be_updated_toggled_and_deleted(): void
    {
        $admin = $this->admin(['manage-recruitment']);
        $message = RecruitmentMessage::factory()->create(['name' => 'Old Title', 'is_active' => true, 'current_sends' => 7]);
        $path = "/api/v1/admin/recruitment/messages/{$message->id}";

        $this->withApiToken($admin, ['staff-people:write'])
            ->putJson($path, ['name' => 'New Title', 'subject' => 'New Subject', 'message' => '<p>New body</p>'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Title')
            ->assertJsonPath('data.subject', 'New Subject')
            ->assertJsonPath('data.message', '<p>New body</p>')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.current_sends', 7);

        $this->withApiToken($admin, ['staff-people:write'])
            ->putJson($path, ['name' => 'New Title', 'subject' => 'New Subject', 'message' => '<p>New body</p>', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->withApiToken($admin, ['staff-people:write'])
            ->postJson($path.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->withApiToken($admin, ['staff-people:write'])
            ->postJson($path.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->withApiToken($admin, ['staff-people:write'])
            ->deleteJson($path)
            ->assertOk()
            ->assertJsonPath('data', ['id' => $message->id, 'deleted' => true]);

        $this->assertSoftDeleted('recruitment_messages', ['id' => $message->id]);
        $this->withApiToken($admin, ['staff-people:write'])->deleteJson($path)->assertNotFound();

        foreach (['recruitment_message_updated', 'recruitment_message_status_toggled', 'recruitment_message_deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'actor_id' => $admin->id]);
        }
    }

    public function test_recruitment_endpoints_need_the_scope_an_administrator_and_the_permission(): void
    {
        $message = RecruitmentMessage::factory()->create(['is_active' => true]);
        $payload = ['name' => 'Name', 'subject' => 'Subject', 'message' => '<p>Body</p>'];
        $writes = [
            ['postJson', '/api/v1/admin/recruitment/messages'],
            ['putJson', "/api/v1/admin/recruitment/messages/{$message->id}"],
            ['postJson', "/api/v1/admin/recruitment/messages/{$message->id}/toggle"],
            ['deleteJson', "/api/v1/admin/recruitment/messages/{$message->id}"],
        ];

        $this->withApiToken($this->admin(['view-recruitment']), ['staff-people:write'])
            ->getJson('/api/v1/admin/recruitment')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-people:read');
        $this->withApiToken($this->createVerifiedUser(), ['staff-people:read'])->getJson('/api/v1/admin/recruitment')->assertForbidden();
        $this->withApiToken($this->admin(['view-applications']), ['staff-people:read'])->getJson('/api/v1/admin/recruitment')->assertForbidden();

        foreach ($writes as [$method, $path]) {
            $this->withApiToken($this->admin(['view-recruitment', 'manage-recruitment']), ['staff-people:read'])
                ->{$method}($path, $payload)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-people:write');

            $this->withApiToken($this->admin(['view-recruitment']), ['staff-people:write'])->{$method}($path, $payload)->assertForbidden();
            $this->withApiToken($this->createVerifiedUser(), ['staff-people:write'])->{$method}($path, $payload)->assertForbidden();
        }

        $this->assertDatabaseCount('recruitment_messages', 1);
        $this->assertTrue($message->fresh()->is_active);
    }

    public function test_recruitment_settings_cohort_reset_and_test_send_are_not_reachable_with_a_token(): void
    {
        $admin = $this->admin(['view-recruitment', 'manage-recruitment']);
        $message = RecruitmentMessage::factory()->create(['current_sends' => 9]);

        foreach (['/api/v1/admin/recruitment', '/api/v1/admin/recruitment/reset-cohort', '/api/v1/admin/recruitment/test'] as $path) {
            $status = $this->withApiToken($admin, ['staff-people:read', 'staff-people:write'])
                ->postJson($path, ['recruitment_enabled' => true, 'type' => 'primary'])
                ->status();

            $this->assertContains($status, [404, 405], "POST {$path} must not exist.");
        }

        $this->assertSame(9, $message->fresh()->current_sends);
    }

    public function test_the_follow_up_template_cannot_be_changed_through_the_message_endpoints(): void
    {
        $admin = $this->admin(['view-recruitment', 'manage-recruitment']);
        $followUp = RecruitmentMessage::factory()->followUp()->create(['message' => '<p>Original follow-up</p>']);
        $path = "/api/v1/admin/recruitment/messages/{$followUp->id}";

        $this->withApiToken($admin, ['staff-people:write'])
            ->putJson($path, ['name' => 'Hijacked', 'subject' => 'Hijacked', 'message' => '<p>Hijacked</p>'])
            ->assertNotFound();
        $this->withApiToken($admin, ['staff-people:write'])->postJson($path.'/toggle')->assertNotFound();
        $this->withApiToken($admin, ['staff-people:write'])->deleteJson($path)->assertNotFound();

        $followUp->refresh();
        $this->assertSame('<p>Original follow-up</p>', $followUp->message);
        $this->assertNull($followUp->deleted_at);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'recruitment_message_updated']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }
}
