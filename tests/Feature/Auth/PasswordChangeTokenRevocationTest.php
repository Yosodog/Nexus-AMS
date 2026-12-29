<?php

namespace Tests\Feature\Auth;

use App\Models\Nation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

/**
 * Changing a password is how an owner locks out someone who got into the account, so every way
 * of changing it must also revoke the API tokens created before.
 */
class PasswordChangeTokenRevocationTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Correct-Horse-91-Battery';

    public function test_a_forgotten_password_reset_revokes_api_tokens(): void
    {
        $user = $this->createVerifiedUser();
        $token = $this->createApiToken($user, ['profile:read']);
        $bystander = $this->createVerifiedUser();
        $this->createApiToken($bystander, ['profile:read']);

        $this->post(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasNoErrors();

        $this->assertPasswordChangedAndTokenRejected($user, $token);
        $this->assertSame(1, $bystander->tokens()->count());
    }

    public function test_a_failed_password_reset_keeps_api_tokens(): void
    {
        $user = $this->createVerifiedUser();
        $this->createApiToken($user, ['profile:read']);

        $this->post(route('password.update'), [
            'token' => 'not-the-emailed-token',
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasErrors();

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_the_account_password_endpoint_revokes_api_tokens(): void
    {
        $user = $this->createVerifiedUser();
        $token = $this->createApiToken($user, ['profile:read']);

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])
            ->assertSessionHasNoErrors();

        $this->assertPasswordChangedAndTokenRejected($user, $token);
    }

    public function test_an_administrator_setting_a_password_revokes_that_users_api_tokens(): void
    {
        $actor = $this->grantPermissions($this->createVerifiedAdmin(), ['edit-users']);
        $this->createApiToken($actor, ['profile:read']);
        $user = $this->createVerifiedUser(['nation_id' => Nation::factory()->create()->id]);
        $token = $this->createApiToken($user, ['profile:read']);

        $this->actingAs($actor)
            ->put(route('admin.users.update', $user), $this->adminPayload($user))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $user->tokens()->count(), 'Saving a user without a new password must not revoke tokens.');

        $this->actingAs($actor)
            ->put(route('admin.users.update', $user), $this->adminPayload($user, [
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertPasswordChangedAndTokenRejected($user, $token);
        $this->assertSame(1, $actor->tokens()->count());
    }

    private function assertPasswordChangedAndTokenRejected(User $user, string $token): void
    {
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());

        $this->app['auth']->logout();
        $this->withPlainApiToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function adminPayload(User $user, array $overrides = []): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => '0',
            'disabled' => '0',
            'nation_id' => $user->nation_id,
            'verified_at' => '1',
            ...$overrides,
        ];
    }
}
