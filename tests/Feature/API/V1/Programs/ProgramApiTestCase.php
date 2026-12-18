<?php

namespace Tests\Feature\API\V1\Programs;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\Account;
use App\Models\Nation;
use App\Models\User;
use App\Services\AuthoritativeNationMembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

abstract class ProgramApiTestCase extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected const ALLIANCE_ID = 777;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
        Notification::fake();
        Queue::fake();
        $this->app->instance(
            AuthoritativeNationMembershipService::class,
            $this->createStub(AuthoritativeNationMembershipService::class),
        );
    }

    /**
     * @param  array<string, mixed>  $nationAttributes
     * @param  array<string, mixed>  $accountAttributes
     * @return array{0: User, 1: Nation, 2: Account}
     */
    protected function createMember(array $nationAttributes = [], array $accountAttributes = []): array
    {
        $nation = Nation::factory()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            'alliance_position_id' => 2,
            'vacation_mode_turns' => 0,
            'color' => 'blue',
            'num_cities' => 5,
            ...$nationAttributes,
        ]);

        $user = User::factory()->verified()->create(['nation_id' => $nation->id]);

        return [$user, $nation, $this->createAccount($nation, $accountAttributes)];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createAccount(Nation $nation, array $attributes = []): Account
    {
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = 'Primary';

        foreach ($attributes as $key => $value) {
            $account->{$key} = $value;
        }

        $account->save();

        return $account;
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyHeader(?string $key = null): array
    {
        return [EnsureApiIdempotency::HEADER => $key ?? (string) Str::uuid()];
    }

    /**
     * @return list<string>
     */
    protected function routeMiddleware(string $routeName): array
    {
        $route = Route::getRoutes()->getByName($routeName);

        $this->assertNotNull($route, "Route [{$routeName}] is not registered.");

        return array_values(array_filter(app('router')->gatherRouteMiddleware($route), is_string(...)));
    }
}
