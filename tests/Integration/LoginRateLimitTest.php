<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * The database collation decides which usernames match an account, so SQLite cannot cover these cases.
 */
class LoginRateLimitTest extends MySqlIntegrationTestCase
{
    public function test_usernames_that_match_the_same_account_share_one_login_limit(): void
    {
        User::factory()->verified()->create(['name' => 'Browser Member']);

        foreach ([
            'Browser Member',
            "Browser\u{200B} Member",
            "Brow\u{200B}ser Member",
            "Browser Mem\u{200D}ber",
            "BROWSER\u{2060} MEMBER",
        ] as $name) {
            $this->attemptLogin($name)->assertSessionHasErrors('name');
        }

        $this->attemptLogin("B\u{200B}rowser Member", 'password')->assertTooManyRequests();
        $this->attemptLogin('Browser Member', 'password')->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_the_login_limit_is_keyed_to_the_account_that_signs_in(): void
    {
        User::factory()->verified()->create(['name' => 'Other Member']);
        $user = User::factory()->verified()->create(['name' => 'Browser Member']);

        foreach ([
            'exact' => 'Browser Member',
            'lowercase' => 'browser member',
            'mixed case' => 'bRoWsEr MeMbEr',
            'accented' => 'Brówser Member',
            'zero-width space' => "Brow\u{200B}ser Member",
            'zero-width joiner' => "Browser Mem\u{200D}ber",
            'word joiner' => "Browser\u{2060} Member",
        ] as $variant => $name) {
            $request = Request::create('/login', 'POST', ['name' => $name, 'password' => 'password']);

            $this->assertTrue($user->is(call_user_func(Fortify::$authenticateUsingCallback, $request)), $variant);
            $this->assertSame(
                'user:'.$user->id.'|'.$request->ip(),
                app(LoginRateLimiter::class)->throttleKeyFor($request),
                $variant,
            );
        }
    }

    private function attemptLogin(string $name, string $password = 'wrong-password'): TestResponse
    {
        return $this->post('/login', ['name' => $name, 'password' => $password]);
    }
}
