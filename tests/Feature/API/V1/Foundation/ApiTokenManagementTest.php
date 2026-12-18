<?php

namespace Tests\Feature\API\V1\Foundation;

use App\Services\Settings\ApiAccessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTestUsers;
use Tests\FeatureTestCase;

class ApiTokenManagementTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use RefreshDatabase;

    public function test_a_new_token_stores_exactly_the_chosen_scopes(): void
    {
        $user = $this->createVerifiedUser();

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.store'), [
                'name' => 'Sheet sync',
                'current_password' => 'password',
                'scopes' => ['accounts:read', 'loans:read'],
            ])
            ->assertRedirect(route('user.settings'))
            ->assertSessionHas('api-token');

        $this->assertSame(['accounts:read', 'loans:read'], $user->tokens()->sole()->abilities);
    }

    public function test_the_settings_page_offers_member_scopes_and_hides_staff_scopes_from_members(): void
    {
        $member = $this->createVerifiedUser();
        $member->createToken('Old tool', ['*']);
        $admin = $this->createVerifiedAdmin();

        $this->actingAs($member)
            ->get(route('user.settings'))
            ->assertOk()
            ->assertSee('accounts:read')
            ->assertSee('legacy access')
            ->assertDontSee('staff-finance:payouts');

        $this->actingAs($admin)
            ->get(route('user.settings'))
            ->assertOk()
            ->assertSee('staff-finance:payouts');
    }

    public function test_a_token_needs_at_least_one_known_scope(): void
    {
        $user = $this->createVerifiedUser();

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.store'), ['name' => 'Empty', 'current_password' => 'password'])
            ->assertSessionHasErrors('scopes');

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.store'), ['name' => 'Wild', 'current_password' => 'password', 'scopes' => ['*']])
            ->assertSessionHasErrors('scopes.0');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_members_cannot_grant_themselves_staff_scopes(): void
    {
        $user = $this->enableTwoFactor($this->createVerifiedUser());

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.store'), [
                'name' => 'Sneaky',
                'current_password' => 'password',
                'scopes' => ['staff-finance:payouts'],
            ])
            ->assertSessionHasErrors('scopes.0');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_staff_scopes_need_two_factor_authentication(): void
    {
        $admin = $this->createVerifiedAdmin();
        $payload = ['name' => 'Staff tool', 'current_password' => 'password', 'scopes' => ['staff-people:read']];

        $this->actingAs($admin)
            ->post(route('user.settings.api-tokens.store'), $payload)
            ->assertSessionHasErrors('scopes');

        $admin = $this->enableTwoFactor($admin);

        $this->actingAs($admin)
            ->post(route('user.settings.api-tokens.store'), $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(['staff-people:read'], $admin->tokens()->sole()->abilities);
    }

    public function test_regenerating_a_token_keeps_its_scopes(): void
    {
        $user = $this->createVerifiedUser();
        $token = $user->createToken('Old', ['grants:read'])->accessToken;

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.regenerate', $token->id), [
                'name' => 'Old',
                'current_password' => 'password',
                'scopes' => ['accounts:write'],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(['grants:read'], $user->tokens()->sole()->abilities);
    }

    public function test_the_token_limit_is_enforced(): void
    {
        config(['api.max_tokens_per_user' => 1]);
        $user = $this->createVerifiedUser();
        $user->createToken('First', ['profile:read']);

        $this->actingAs($user)
            ->post(route('user.settings.api-tokens.store'), [
                'name' => 'Second',
                'current_password' => 'password',
                'scopes' => ['profile:read'],
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_only_system_managers_can_change_api_access_and_it_needs_the_password(): void
    {
        $settings = app(ApiAccessSettings::class);
        $admin = $this->createVerifiedAdmin();
        $manager = $this->grantPermissions($this->createVerifiedAdmin(), ['manage-system']);
        $payload = [
            'api_token_access_mode' => ApiAccessSettings::MODE_READ_ONLY,
            'api_dangerous_endpoints_enabled' => '1',
            'current_password' => 'password',
        ];

        $this->actingAs($admin)->post(route('admin.settings.api-access'), $payload)->assertForbidden();

        $this->actingAs($manager)
            ->post(route('admin.settings.api-access'), [...$payload, 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertFalse($settings->dangerousEndpointsEnabled());

        $this->actingAs($manager)
            ->post(route('admin.settings.api-access'), $payload)
            ->assertSessionHasNoErrors();

        $this->assertTrue($settings->dangerousEndpointsEnabled());
        $this->assertSame(ApiAccessSettings::MODE_READ_ONLY, $settings->tokenAccessMode());

        $this->actingAs($manager)
            ->get(route('admin.settings.security-retention'))
            ->assertOk()
            ->assertSee('Enable dangerous API endpoints');
    }
}
