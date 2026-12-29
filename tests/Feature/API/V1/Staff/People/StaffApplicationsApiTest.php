<?php

namespace Tests\Feature\API\V1\Staff\People;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffApplicationsApiTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_applications_are_listed_newest_first_with_an_exact_shape(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00 UTC'));
        $older = $this->application(['nation_id' => 877001, 'created_at' => now()->subDays(2)]);
        $newer = $this->application([
            'nation_id' => 877002,
            'leader_name_snapshot' => 'Newer Leader',
            'discord_user_id' => '2000002',
            'discord_username' => 'newer-user',
            'discord_channel_id' => '3000002',
            'status' => ApplicationStatus::Approved,
            'pending_key' => null,
            'approved_at' => now()->subHour(),
            'approved_by_discord_id' => '9000001',
            'approval_request_id' => 'internal-approval-request',
            'discord_reconcile_issues' => ['internal_issue'],
            'created_at' => now()->subDay(),
        ]);

        $response = $this->withApiToken($this->admin(['view-applications']), ['staff-people:read'])
            ->getJson('/api/v1/admin/applications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.id', $older->id);

        $this->assertSame([
            'id' => $newer->id,
            'nation_id' => 877002,
            'leader_name' => 'Newer Leader',
            'status' => 'APPROVED',
            'status_label' => 'Approved',
            'discord_user_id' => '2000002',
            'discord_username' => 'newer-user',
            'discord_channel_id' => '3000002',
            'submitted_at' => '2026-12-09T12:00:00+00:00',
            'updated_at' => $newer->fresh()->updated_at->toIso8601String(),
            'approved_at' => '2026-12-10T11:00:00+00:00',
            'approved_by_discord_id' => '9000001',
            'denied_at' => null,
            'denied_by_discord_id' => null,
            'cancelled_at' => null,
            'cancelled_by_discord_id' => null,
        ], $response->json('data.0'));

        $this->assertStringNotContainsString('internal-approval-request', $response->getContent());
        $this->assertStringNotContainsString('internal_issue', $response->getContent());
    }

    public function test_applications_can_be_filtered_by_status_and_nation(): void
    {
        $firstPending = $this->application(['nation_id' => 877011, 'created_at' => now()->subDays(3)]);
        $secondPending = $this->application(['nation_id' => 877012, 'discord_user_id' => '2000012', 'created_at' => now()->subDay()]);
        $denied = $this->application([
            'nation_id' => 877011,
            'discord_user_id' => '2000013',
            'status' => ApplicationStatus::Denied,
            'pending_key' => null,
            'denied_at' => now(),
        ]);
        $admin = $this->admin(['view-applications']);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/applications?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $firstPending->id)
            ->assertJsonPath('data.1.id', $secondPending->id);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/applications?status=DENIED')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $denied->id);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/applications?nation_id=877011&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/applications?status=archived')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_application_detail_includes_the_interview_transcript_in_order(): void
    {
        $application = $this->application(['discord_channel_id' => '3000021']);
        $this->message($application, 'Second message', now()->subMinutes(5), true);
        $this->message($application, 'First message', now()->subMinutes(10), false);

        $this->withApiToken($this->admin(['view-applications']), ['staff-people:read'])
            ->getJson("/api/v1/admin/applications/{$application->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.0.content', 'First message')
            ->assertJsonPath('data.messages.0.is_staff', false)
            ->assertJsonPath('data.messages.1.content', 'Second message')
            ->assertJsonPath('data.messages.1.is_staff', true)
            ->assertJsonPath('data.messages.1.discord_username', 'interviewer');

        $this->withApiToken($this->admin(['view-applications']), ['staff-people:read'])
            ->getJson('/api/v1/admin/applications/999999999')
            ->assertNotFound();
    }

    public function test_a_manager_can_cancel_a_pending_application(): void
    {
        $application = $this->application();
        $admin = $this->admin(['view-applications', 'manage-applications']);
        $this->attachDiscordAccount($admin, ['discord_id' => '9000031']);

        $this->withApiToken($admin, ['staff-people:write'])
            ->postJson("/api/v1/admin/applications/{$application->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.cancelled_by_discord_id', '9000031');

        $application->refresh();
        $this->assertSame(ApplicationStatus::Cancelled, $application->status);
        $this->assertNull($application->pending_key);
        $this->assertNotNull($application->cancelled_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'application_cancelled',
            'actor_id' => $admin->id,
            'subject_id' => $application->id,
        ]);
    }

    public function test_only_pending_applications_can_be_cancelled(): void
    {
        $application = $this->application([
            'status' => ApplicationStatus::Approved,
            'pending_key' => null,
            'approved_at' => now(),
        ]);

        $this->withApiToken($this->admin(['manage-applications']), ['staff-people:write'])
            ->postJson("/api/v1/admin/applications/{$application->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_status')
            ->assertJsonPath('message', 'Only pending applications may be cancelled.');

        $this->assertSame(ApplicationStatus::Approved, $application->fresh()->status);
    }

    public function test_cancelling_needs_the_write_scope_and_the_manage_permission(): void
    {
        $application = $this->application();
        $path = "/api/v1/admin/applications/{$application->id}/cancel";

        $this->withApiToken($this->admin(['view-applications', 'manage-applications']), ['staff-people:read'])
            ->postJson($path)
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-people:write');

        $this->withApiToken($this->admin(['view-applications']), ['staff-people:write'])->postJson($path)->assertForbidden();
        $this->withApiToken($this->createVerifiedUser(), ['staff-people:write'])->postJson($path)->assertForbidden();

        $this->assertSame(ApplicationStatus::Pending, $application->fresh()->status);
    }

    public function test_reading_applications_needs_the_scope_an_administrator_and_the_permission(): void
    {
        $application = $this->application();

        foreach (['/api/v1/admin/applications', "/api/v1/admin/applications/{$application->id}"] as $path) {
            $this->withApiToken($this->admin(['view-applications']), ['staff-people:write'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing');

            $this->withApiToken($this->createVerifiedUser(), ['staff-people:read'])->getJson($path)->assertForbidden();
            $this->withApiToken($this->admin(['view-recruitment']), ['staff-people:read'])->getJson($path)->assertForbidden();
        }
    }

    public function test_application_settings_are_not_reachable_with_a_token(): void
    {
        $admin = $this->admin(['view-applications', 'manage-applications']);

        $status = $this->withApiToken($admin, ['staff-people:read', 'staff-people:write'])
            ->postJson('/api/v1/admin/applications/settings', ['applications_enabled' => false])
            ->status();

        $this->assertContains($status, [404, 405]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function application(array $attributes = []): Application
    {
        $application = new Application;
        $application->forceFill([
            'nation_id' => 877000,
            'leader_name_snapshot' => 'Applicant Leader',
            'discord_user_id' => '2000001',
            'discord_username' => 'applicant-user',
            'status' => ApplicationStatus::Pending,
            'pending_key' => 1,
            ...$attributes,
        ])->save();

        return $application;
    }

    private function message(Application $application, string $content, \DateTimeInterface $sentAt, bool $isStaff): ApplicationMessage
    {
        return ApplicationMessage::query()->create([
            'application_id' => $application->id,
            'discord_message_id' => (string) fake()->unique()->numberBetween(1_000_000, 9_999_999),
            'discord_user_id' => $isStaff ? '9000099' : $application->discord_user_id,
            'discord_username' => $isStaff ? 'interviewer' : $application->discord_username,
            'discord_channel_id' => '3000021',
            'content' => $content,
            'is_staff' => $isStaff,
            'sent_at' => $sentAt,
        ]);
    }
}
