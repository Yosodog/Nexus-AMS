<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\FeatureTestCase;

class LoginTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureIsolatedTestDatabase();
        Schema::dropAllTables();

        Schema::create('users', function ($table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->unsignedInteger('nation_id')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('disabled')->default(false);
            $table->timestamp('last_active_at')->nullable();
            $table->string('verification_code')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('discord_verification_token')->nullable()->unique();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function ($table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('protected')->default(false);
            $table->timestamps();
        });

        Schema::create('role_user', function ($table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('audit_logs', function ($table): void {
            $table->id();
            $table->timestamp('occurred_at')->index();
            $table->uuid('request_id')->nullable()->index();
            $table->string('ip', 45)->nullable()->index();
            $table->string('user_agent', 512)->nullable();
            $table->string('actor_type')->index();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->index(['actor_type', 'actor_id']);
            $table->string('category')->index();
            $table->string('action')->index();
            $table->string('outcome')->index();
            $table->string('severity')->index();
            $table->string('message')->nullable();
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->json('context')->nullable();
        });
    }

    public function test_users_can_log_in_with_mixed_case_usernames(): void
    {
        $user = User::query()->create([
            'name' => 'Browser Member',
            'email' => 'browser.member@example.test',
            'password' => Hash::make('password'),
            'verified_at' => now(),
            'email_verified_at' => now(),
        ]);

        $response = $this->post('/login', [
            'name' => 'Browser Member',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('user.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_sixth_login_attempt_in_a_minute_is_blocked(): void
    {
        $this->createUser('Browser Member');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->attemptLogin('Browser Member')->assertSessionHasErrors('name');
        }

        $this->attemptLogin('Browser Member', 'password')->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_username_case_variants_share_one_login_limit(): void
    {
        $this->createUser('Browser Member');

        foreach (['Browser Member', 'browser member', 'BROWSER MEMBER', 'bROWSER mEMBER', 'Browser member'] as $name) {
            $this->attemptLogin($name)->assertSessionHasErrors('name');
        }

        $this->attemptLogin('BrOwSeR MeMbEr', 'password')->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_the_login_limit_of_one_account_does_not_block_another(): void
    {
        $this->createUser('Browser Member');
        $other = $this->createUser('Other Member');

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->attemptLogin('Browser Member');
        }

        $this->attemptLogin('Other Member', 'password')->assertRedirect(route('user.dashboard'));
        $this->assertAuthenticatedAs($other);
    }

    public function test_unknown_usernames_are_rejected_and_limited(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->attemptLogin('Nobody')->assertRedirect()->assertSessionHasErrors('name');
        }

        $this->attemptLogin('nobody')->assertTooManyRequests();
    }

    #[DataProvider('invalidUsernames')]
    public function test_missing_and_non_string_usernames_fail_validation(mixed $name): void
    {
        $this->attemptLogin($name)->assertRedirect()->assertSessionHasErrors('name');
        $this->assertGuest();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidUsernames(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'list' => [['Browser Member']],
            'nested array' => [['name' => ['Browser Member']]],
        ];
    }

    private function createUser(string $name): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => Str::slug($name, '.').'@example.test',
            'password' => Hash::make('password'),
            'verified_at' => now(),
            'email_verified_at' => now(),
        ]);
    }

    private function attemptLogin(mixed $name, string $password = 'wrong-password'): TestResponse
    {
        return $this->post('/login', ['name' => $name, 'password' => $password]);
    }
}
