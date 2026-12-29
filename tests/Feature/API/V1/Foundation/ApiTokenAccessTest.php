<?php

namespace Tests\Feature\API\V1\Foundation;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\User;
use App\Services\Settings\ApiAccessSettings;
use App\Services\Settings\SecurityRetentionSettings;
use App\Support\Api\ApiRouteStack;
use App\Support\Api\Docs\ApiDocRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class ApiTokenAccessTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', ...ApiRouteStack::staff(), 'can:manage-accounts', 'api.scope:staff-finance:write', 'api.dangerous', 'api.idempotent:required'])
            ->post('api/v1/_test/payout', fn () => response()->json(['data' => ['paid' => uniqid('', true)]]))
            ->name('api.v1.test.payout');
    }

    public function test_a_request_without_a_token_gets_a_json_401_even_without_an_accept_header(): void
    {
        $this->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_a_token_with_the_scope_can_call_the_endpoint(): void
    {
        $user = $this->createVerifiedUser();

        $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.password');
    }

    public function test_a_token_without_the_scope_is_refused_and_told_which_scope_it_needs(): void
    {
        $user = $this->createVerifiedUser();

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'profile:read');
    }

    public function test_a_legacy_wildcard_token_keeps_the_old_endpoints_but_gets_nothing_newer(): void
    {
        $user = $this->createVerifiedUser();
        $token = $this->createApiToken($user, ['*']);

        $this->withPlainApiToken($token)->getJson('/api/v1/user')->assertOk();
        $this->withPlainApiToken($token)->getJson('/api/v1/accounts')->assertOk();
        $this->withPlainApiToken($token)->getJson('/api/v1/token')
            ->assertOk()
            ->assertJsonPath('data.legacy', true);
        $this->withPlainApiToken($token)->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_a_token_on_a_disabled_account_is_rejected(): void
    {
        $user = $this->createVerifiedUser();
        $token = $this->createApiToken($user, ['profile:read']);

        $this->withPlainApiToken($token)->getJson('/api/v1/me')->assertOk();

        // Disable without model events, so the token row survives and the guard itself must refuse it.
        $user->newQuery()->whereKey($user->id)->update(['disabled' => true]);

        $this->withPlainApiToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_disabling_an_account_revokes_its_tokens(): void
    {
        $user = $this->createVerifiedUser();
        $other = $this->createVerifiedUser();
        $this->createApiToken($user, ['profile:read']);
        $this->createApiToken($other, ['profile:read']);

        $user->disabled = true;
        $user->save();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
    }

    public function test_the_inactive_account_sweep_revokes_tokens_of_the_accounts_it_disables(): void
    {
        $settings = app(SecurityRetentionSettings::class);
        $settings->setUserInactivityAutoDisableEnabled(true);
        $settings->setUserInactivityAutoDisableDays(30);

        $inactive = $this->createVerifiedUser(['last_active_at' => now()->subDays(90)]);
        $active = $this->createVerifiedUser(['last_active_at' => now()]);
        $this->createApiToken($inactive, ['profile:read']);
        $this->createApiToken($active, ['profile:read']);

        Artisan::call('users:disable-inactive');

        $this->assertTrue($inactive->fresh()->disabled);
        $this->assertSame(0, $inactive->tokens()->count());
        $this->assertSame(1, $active->tokens()->count());
    }

    public function test_an_unverified_account_gets_a_json_refusal_instead_of_a_redirect(): void
    {
        $user = User::factory()->create(['verified_at' => null]);

        $this->withApiToken($user, ['profile:read'])
            ->get('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_unverified');
    }

    public function test_administrators_can_turn_token_access_off_or_read_only(): void
    {
        $user = $this->createVerifiedUser();
        $token = $this->createApiToken($user, ['profile:read', 'defense:read']);
        $settings = app(ApiAccessSettings::class);

        $settings->setTokenAccessMode(ApiAccessSettings::MODE_READ_ONLY);
        $this->withPlainApiToken($token)->getJson('/api/v1/me')->assertOk();
        $this->withPlainApiToken($token)->postJson('/api/v1/simulators/run', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'api_read_only');

        $settings->setTokenAccessMode(ApiAccessSettings::MODE_DISABLED);
        $this->withPlainApiToken($token)->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'api_disabled');

        // The website's own session keeps working.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($user, 'web')->getJson('/api/v1/me')->assertOk();
    }

    public function test_requests_are_rate_limited_per_account_across_tokens(): void
    {
        config(['api.rate_limits.token_per_minute' => 2]);
        $user = $this->createVerifiedUser();
        $first = $this->createApiToken($user, ['profile:read']);
        $second = $this->createApiToken($user, ['profile:read']);

        $this->withPlainApiToken($first)->getJson('/api/v1/me')->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $this->withPlainApiToken($second)->getJson('/api/v1/me')->assertOk();
        $this->withPlainApiToken($first)->getJson('/api/v1/me')
            ->assertStatus(429)
            ->assertJsonPath('code', 'rate_limited')
            ->assertHeader('Retry-After');
    }

    public function test_staff_endpoints_need_an_administrator_with_the_role_permission(): void
    {
        $member = $this->createVerifiedUser();
        $adminWithoutPermission = $this->createVerifiedAdmin();
        $adminWithPermission = $this->grantPermissions($this->createVerifiedAdmin(), ['view-members']);

        $this->withApiToken($member, ['staff-people:read'])->getJson('/api/v1/members')->assertForbidden();
        $this->withApiToken($adminWithoutPermission, ['staff-people:read'])->getJson('/api/v1/members')->assertForbidden();
        $this->withApiToken($adminWithPermission, ['profile:read'])->getJson('/api/v1/members')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
        $this->withApiToken($adminWithPermission, ['staff-people:read'])->getJson('/api/v1/members')->assertOk();
    }

    public function test_dangerous_endpoints_need_the_site_setting_the_dangerous_scope_and_the_permission(): void
    {
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['manage-accounts']);
        $adminWithoutPermission = $this->createVerifiedAdmin();
        $headers = [EnsureApiIdempotency::HEADER => 'key-1'];
        $settings = app(ApiAccessSettings::class);

        $this->withApiToken($admin, ['staff-finance:write', 'staff-finance:payouts'])
            ->postJson('/api/v1/_test/payout', [], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'dangerous_endpoints_disabled');

        $settings->setDangerousEndpointsEnabled(true);

        $this->withApiToken($admin, ['staff-finance:write'])
            ->postJson('/api/v1/_test/payout', [], $headers)
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'staff-finance:payouts');

        $this->withApiToken($adminWithoutPermission, ['staff-finance:write', 'staff-finance:payouts'])
            ->postJson('/api/v1/_test/payout', [], $headers)
            ->assertForbidden();

        $this->withApiToken($admin, ['staff-finance:write', 'staff-finance:payouts'])
            ->postJson('/api/v1/_test/payout', [], $headers)
            ->assertOk();
    }

    public function test_a_legacy_wildcard_token_never_reaches_a_dangerous_endpoint(): void
    {
        config(['api.legacy_wildcard_routes' => ['api.v1.test.*']]);
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(true);
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['manage-accounts']);

        $this->withApiToken($admin, ['*'])
            ->postJson('/api/v1/_test/payout', [], [EnsureApiIdempotency::HEADER => 'key-1'])
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'staff-finance:payouts');
    }

    public function test_an_idempotency_key_replays_the_first_response_and_rejects_a_changed_body(): void
    {
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(true);
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['manage-accounts']);
        $token = $this->createApiToken($admin, ['staff-finance:write', 'staff-finance:payouts']);

        $this->withPlainApiToken($token)->postJson('/api/v1/_test/payout', ['amount' => 5])
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $first = $this->withPlainApiToken($token)
            ->postJson('/api/v1/_test/payout', ['amount' => 5], [EnsureApiIdempotency::HEADER => 'retry-1'])
            ->assertOk();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/_test/payout', ['amount' => 5], [EnsureApiIdempotency::HEADER => 'retry-1'])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.paid', $first->json('data.paid'));

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/_test/payout', ['amount' => 6], [EnsureApiIdempotency::HEADER => 'retry-1'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_reused');
    }

    public function test_website_only_endpoints_refuse_tokens_and_stay_out_of_the_docs(): void
    {
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['manage-war-room']);

        $this->withApiToken($admin, ['staff-military:write'])
            ->postJson('/api/v1/milcom/settings', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'website_only');

        $this->assertArrayNotHasKey(
            'api.milcom.settings.update',
            app(ApiDocRegistry::class)->publicRoutes(),
        );
    }

    public function test_the_token_endpoint_describes_the_token_without_needing_a_scope(): void
    {
        $user = $this->createVerifiedUser();

        $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/token')
            ->assertOk()
            ->assertJsonPath('data.type', 'personal_access_token')
            ->assertJsonPath('data.scopes', ['loans:read'])
            ->assertJsonPath('data.site.dangerous_endpoints_enabled', false);
    }
}
