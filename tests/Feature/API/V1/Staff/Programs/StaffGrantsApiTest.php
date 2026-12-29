<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Enums\GrantDecisionReason;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Models\Nation;
use App\Notifications\GrantNotification;
use App\Services\PWHealthService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffGrantsApiTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const REQUIREMENTS = [
        'group' => 'all',
        'rules' => [[
            'field' => 'num_cities',
            'operator' => 'gte',
            'value' => 5,
            'message' => '',
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
        $this->allowDangerousEndpoints();
    }

    public function test_staff_can_list_and_read_grants(): void
    {
        $grant = $this->createGrant(['money' => 250000, 'steel' => 40, 'validation_rules' => self::REQUIREMENTS]);
        $staff = $this->createStaff(['view-grants']);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grants')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $grant->id);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson("/api/v1/admin/grants/{$grant->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Growth Grant')
            ->assertJsonPath('data.slug', 'growth-grant')
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.is_one_time', false)
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.payout.money', 250000)
            ->assertJsonPath('data.payout.steel', 40)
            ->assertJsonPath('data.validation_rules.group', 'all')
            ->assertJsonCount(1, 'data.requirement_summary');

        $this->assertSame(
            ['id', 'name', 'slug', 'description', 'is_enabled', 'is_one_time', 'version', 'payout', 'validation_rules', 'requirement_summary', 'created_at', 'updated_at'],
            array_keys($response->json('data')),
        );
    }

    public function test_staff_can_create_a_grant_with_json_native_input(): void
    {
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/grants', [
                'name' => 'Starter Grant',
                'description' => 'Helps new members.',
                'money' => 500000,
                'food' => 1000,
                'is_enabled' => true,
                'is_one_time' => false,
                'validation_rules' => self::REQUIREMENTS,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Starter Grant')
            ->assertJsonPath('data.slug', 'starter-grant')
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.is_one_time', false)
            ->assertJsonPath('data.payout.money', 500000)
            ->assertJsonPath('data.payout.food', 1000)
            ->assertJsonPath('data.validation_rules.rules.0.field', 'num_cities');

        $grant = Grants::query()->sole();
        $this->assertSame(self::REQUIREMENTS, $grant->validation_rules);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_created', 'actor_id' => $staff->id]);
    }

    public function test_creating_a_grant_also_accepts_the_admin_forms_json_string_field(): void
    {
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/grants', [
                'name' => 'Starter Grant',
                'description' => 'Helps new members.',
                'validation_rules_json' => json_encode(self::REQUIREMENTS, JSON_THROW_ON_ERROR),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_enabled', false);

        $this->assertSame(self::REQUIREMENTS, Grants::query()->sole()->validation_rules);
    }

    public function test_grant_validation_matches_the_admin_form(): void
    {
        $this->createGrant(['name' => 'Taken']);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/grants', [
                'name' => 'Taken',
                'money' => -5,
                'validation_rules' => ['group' => 'nonsense', 'rules' => 'nope'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'description', 'money', 'validation_rules']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/grants', [
                'name' => 'Broken',
                'description' => 'Bad rules.',
                'validation_rules_json' => '{invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['validation_rules']);

        $this->assertSame(1, Grants::query()->count());
    }

    public function test_updating_a_grant_replaces_it_and_raises_the_version(): void
    {
        $grant = $this->createGrant(['money' => 100000, 'steel' => 25]);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->putJson("/api/v1/admin/grants/{$grant->id}", [
                'name' => 'Growth Grant',
                'description' => 'Updated program policy.',
                'money' => 150000,
                'is_enabled' => true,
                'is_one_time' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.payout.money', 150000)
            ->assertJsonPath('data.payout.steel', 0)
            ->assertJsonPath('data.is_one_time', true)
            ->assertJsonPath('data.description', 'Updated program policy.');

        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_updated', 'actor_id' => $staff->id]);
    }

    public function test_toggling_a_grant_flips_it_and_counts_as_an_edit(): void
    {
        $grant = $this->createGrant(['money' => 100000]);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grants/{$grant->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.payout.money', 100000);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grants/{$grant->id}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.version', 3);

        $this->assertSame(2, AuditLog::query()->where('action', 'grant_updated')->count());
    }

    public function test_application_list_filters_and_hides_internal_notes_from_view_only_staff(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $grant = $this->createGrant();
        $pending = $this->createGrantApplication($grant, $nation, $account);
        GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'program_name_snapshot' => 'Recorded Program',
            'program_version_snapshot' => 2,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'denied',
            'pending_key' => null,
            'decision_reason_code' => GrantDecisionReason::MoreInformationRequired,
            'decision_explanation' => 'Please attach the missing account details.',
            'decision_internal_note' => 'Internal reviewer context only.',
            'submitted_at' => now()->subDay(),
            'denied_at' => now(),
            'decided_at' => now(),
            'money' => 75000,
        ]);

        $viewer = $this->createStaff(['view-grants'], 777098);
        $manager = $this->createStaff(['view-grants', 'manage-grants'], 777097);

        $response = $this->withApiToken($viewer, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grant-applications?status=denied')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.approvals_enabled', true)
            ->assertJsonPath('meta.pending_count', 1)
            ->assertJsonPath('data.0.status', 'denied')
            ->assertJsonPath('data.0.program_name', 'Recorded Program')
            ->assertJsonPath('data.0.program_version', 2)
            ->assertJsonPath('data.0.payout_source', 'application')
            ->assertJsonPath('data.0.payout.money', 75000)
            ->assertJsonPath('data.0.nation.id', $nation->id)
            ->assertJsonPath('data.0.account.name', 'Primary')
            ->assertJsonPath('data.0.decision.reason_code', 'more_information_required')
            ->assertJsonPath('data.0.decision.explanation', 'Please attach the missing account details.')
            ->assertJsonMissingPath('data.0.decision.internal_note');

        $this->assertStringNotContainsString('Internal reviewer context only.', $response->getContent());

        $this->withApiToken($manager, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grant-applications?status=denied')
            ->assertOk()
            ->assertJsonPath('data.0.decision.internal_note', 'Internal reviewer context only.');

        $this->withApiToken($viewer, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grant-applications?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.payout_source', 'current_grant')
            ->assertJsonPath('data.0.payout.money', 100000);

        $this->withApiToken($viewer, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grant-applications?status=everything')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_approving_pays_the_member_once_and_a_second_approve_pays_nothing(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $grant = $this->createGrant(['money' => 250000]);
        $application = $this->createGrantApplication($grant, $nation, $account);
        $staff = $this->createStaff(['manage-grants']);
        $headers = $this->idempotencyHeaders();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [
                'decision_internal_note' => 'Checked by hand.',
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $application->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.decision.reason_code', 'approved')
            ->assertJsonPath('data.decision.internal_note', 'Checked by hand.')
            ->assertJsonPath('data.decision.reviewer.id', $staff->id);

        $this->assertSame(250000.0, (float) $account->fresh()->money);
        $this->assertNull($application->fresh()->pending_key);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_application_approved', 'actor_id' => $staff->id]);
        Notification::assertSentTo($nation, GrantNotification::class);

        // Retrying with the same key replays the first answer without running again.
        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [
                'decision_internal_note' => 'Checked by hand.',
            ], $headers)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.status', 'approved');

        // A brand new request for the same application is refused.
        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'not_pending');

        $this->assertSame(250000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_approving_requires_an_idempotency_key(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve")
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approving_is_dangerous_and_denying_is_not(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);
        $url = "/api/v1/admin/grant-applications/{$application->id}";

        $this->allowDangerousEndpoints(false);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("{$url}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("{$url}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-finance:payouts');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(1, $application->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
        Notification::assertNothingSent();

        $this->allowDangerousEndpoints(false);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("{$url}/deny", ['reason_code' => GrantDecisionReason::EligibilityNotMet->value])
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approving_is_refused_while_grant_approvals_are_paused(): void
    {
        SettingService::setGrantApprovalsEnabled(false);
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Grant approvals are currently paused.');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(1, $application->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        Notification::assertNothingSent();
    }

    public function test_approving_is_refused_when_the_grant_is_disabled(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(['is_enabled' => false]), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This grant is currently disabled.');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_staff_cannot_decide_their_own_application_without_the_bypass_permission(): void
    {
        [$staff, $nation, $account] = $this->createMemberWithAccount(777050, admin: true);
        $staff = $this->grantPermissions($staff, ['manage-grants']);
        $application = $this->createGrantApplication($this->createGrant(['money' => 90000]), $nation, $account);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve your own grant request.');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/deny", [
                'reason_code' => GrantDecisionReason::EligibilityNotMet->value,
            ])
            ->assertForbidden();

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        $staff = $this->grantPermissions($staff, ['bypass-self-restrictions']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame(90000.0, (float) $account->fresh()->money);
    }

    public function test_an_approval_that_ends_in_a_denial_is_reported_as_not_approved(): void
    {
        [, $nation] = $this->createMemberWithAccount();
        [, , $foreignAccount] = $this->createMemberWithAccount(777002);
        $application = $this->createGrantApplication($this->createGrant(), $nation, $foreignAccount);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertStatus(409)
            ->assertJsonPath('code', 'not_approved')
            ->assertJsonPath('status', 'denied');

        $this->assertSame('denied', $application->fresh()->status);
        $this->assertSame(0.0, (float) $foreignAccount->fresh()->money);
    }

    public function test_approving_is_blocked_while_politics_and_war_is_down(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);
        Cache::put(PWHealthService::CACHE_KEY_STATUS, false, 600);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/approve", [], $this->idempotencyHeaders())
            ->assertStatus(503)
            ->assertJsonPath('code', 'game_api_unavailable');

        $this->assertSame('pending', $application->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_denying_needs_a_member_safe_reason_and_records_the_decision(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $application = $this->createGrantApplication($this->createGrant(), $nation, $account);
        $staff = $this->createStaff(['manage-grants']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/deny", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason_code']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/deny", [
                'reason_code' => GrantDecisionReason::OtherPolicyReason->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decision_explanation']);

        $this->assertSame('pending', $application->fresh()->status);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/deny", [
                'reason_code' => GrantDecisionReason::EligibilityNotMet->value,
                'decision_explanation' => 'Reach five cities first.',
                'decision_internal_note' => 'Applied two days after joining.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'denied')
            ->assertJsonPath('data.decision.reason_code', 'eligibility_not_met')
            ->assertJsonPath('data.decision.explanation', 'Reach five cities first.')
            ->assertJsonPath('data.decision.internal_note', 'Applied two days after joining.');

        $this->assertNull($application->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_application_denied', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/grant-applications/{$application->id}/deny", [
                'reason_code' => GrantDecisionReason::EligibilityNotMet->value,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'not_pending');
    }

    public function test_unknown_records_return_404(): void
    {
        $staff = $this->createStaff(['view-grants', 'manage-grants']);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/grants/999999')
            ->assertNotFound();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson('/api/v1/admin/grant-applications/999999/approve', [], $this->idempotencyHeaders())
            ->assertNotFound();
    }

    private function createGrantApplication(Grants $grant, Nation $nation, Account $account): GrantApplication
    {
        return GrantApplication::query()->create([
            'grant_id' => $grant->id,
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'status' => 'pending',
            'pending_key' => 1,
        ]);
    }
}
