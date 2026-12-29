<?php

namespace Tests\Feature\API\V1\Staff\Oversight;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class AuditLogsApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const READ = ['staff-oversight:read'];

    public function test_entries_are_returned_newest_first_with_only_the_columns_the_admin_page_shows(): void
    {
        $viewer = $this->admin(['view-diagnostic-info']);
        AuditLog::query()->delete();
        $older = $this->log(['occurred_at' => now()->subHours(2), 'action' => 'login']);
        $newer = $this->log([
            'occurred_at' => now()->subHour()->startOfSecond(),
            'request_id' => '0b2f8f3e-6d0c-4d0e-9a57-2a4b8f1f3a11',
            'ip' => '203.0.113.7',
            'user_agent' => 'SecretBrowser/1.0',
            'actor_type' => 'user',
            'actor_id' => 42,
            'actor_name' => 'Ada',
            'category' => 'finance',
            'action' => 'withdrawal.approved',
            'outcome' => 'success',
            'severity' => 'info',
            'message' => 'Withdrawal approved.',
            'subject_type' => 'transaction',
            'subject_id' => '981',
            'context' => ['amount' => 5000, 'token_id' => 7],
        ]);

        $response = $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 25)
            ->assertDontSee('SecretBrowser');

        $this->assertSame([
            'id' => $newer->id,
            'occurred_at' => $newer->occurred_at->toIso8601String(),
            'category' => 'finance',
            'action' => 'withdrawal.approved',
            'outcome' => 'success',
            'severity' => 'info',
            'actor' => ['type' => 'user', 'id' => 42, 'name' => 'Ada'],
            'subject' => ['type' => 'transaction', 'id' => '981'],
            'request_id' => '0b2f8f3e-6d0c-4d0e-9a57-2a4b8f1f3a11',
            'ip' => '203.0.113.7',
            'message' => 'Withdrawal approved.',
            'context' => ['amount' => 5000, 'token_id' => 7],
        ], $response->json('data.0'));
    }

    public function test_the_filters_match_the_admin_audit_log_page(): void
    {
        $token = $this->createApiToken($this->admin(['view-diagnostic-info']), self::READ);
        AuditLog::query()->delete();
        $this->log(['category' => 'finance', 'action' => 'withdrawal.approved', 'actor_id' => 42, 'actor_name' => 'Ada', 'message' => 'Withdrawal approved.']);
        $this->log(['category' => 'finance', 'action' => 'withdrawal.denied', 'outcome' => 'denied', 'severity' => 'warning', 'actor_id' => 43, 'actor_name' => 'Grace']);
        $this->log(['category' => 'security', 'action' => 'login', 'ip' => '203.0.113.7', 'subject_type' => 'user', 'subject_id' => '9']);

        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?category=finance')->assertOk()->assertJsonCount(2, 'data');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?category=finance&outcome=denied&severity=warning')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.actor.name', 'Grace');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?actor_type=user&actor_id=42')->assertOk()->assertJsonCount(1, 'data');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?subject_type=user&subject_id=9&ip=203.0.113.7')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'login');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?action=login')->assertOk()->assertJsonCount(1, 'data');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?q=withdrawal')->assertOk()->assertJsonCount(2, 'data');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?q=Grace')->assertOk()->assertJsonCount(1, 'data');
        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $this->withPlainApiToken($token)->getJson('/api/v1/admin/audit-logs?category[]=finance')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category');
    }

    public function test_the_admin_page_and_the_api_apply_a_filter_the_same_way(): void
    {
        $viewer = $this->admin(['view-diagnostic-info']);
        AuditLog::query()->delete();
        $this->log(['category' => 'finance', 'message' => 'Withdrawal approved for Lovelace.']);
        $this->log(['category' => 'security', 'message' => 'Password changed for Babbage.']);

        $this->actingAs($viewer, 'web')
            ->get(route('admin.audit-logs.index', ['category' => 'finance', 'q' => 'Lovelace']))
            ->assertOk()
            ->assertSee('Withdrawal approved for Lovelace.')
            ->assertDontSee('Password changed for Babbage.');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()
            ->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audit-logs?category=finance&q=Lovelace')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'Withdrawal approved for Lovelace.');
    }

    public function test_the_audit_log_needs_the_scope_an_administrator_and_the_diagnostic_permission(): void
    {
        $viewer = $this->admin(['view-diagnostic-info']);

        $this->withApiToken($viewer, ['staff-people:read'])
            ->getJson('/api/v1/admin/audit-logs')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-oversight:read');

        $this->withApiToken($this->createVerifiedUser(), self::READ)->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->withApiToken($this->createVerifiedAdmin(), self::READ)->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->withApiToken($this->admin(['view-audits', 'manage-audits']), self::READ)->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        $this->withApiToken($viewer, self::READ)->getJson('/api/v1/admin/audit-logs')->assertOk();
    }

    public function test_the_audit_log_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.audit-logs.');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function log(array $overrides = []): AuditLog
    {
        return AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'user',
            'category' => 'security',
            'action' => 'login',
            'outcome' => 'success',
            'severity' => 'info',
            ...$overrides,
        ]);
    }
}
