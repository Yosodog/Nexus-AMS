<?php

namespace Tests\Feature\API\V1\Staff\Military;

use App\Models\Account;
use App\Models\Alliance;
use App\Models\Nation;
use App\Models\User;
use App\Services\AllianceMembershipService;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\Settings\ApiAccessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

/**
 * Fixtures shared by the staff military API tests. The alliance under test is 777.
 */
abstract class StaffMilitaryApiTestCase extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected const ALLIANCE_ID = 777;

    protected const READ = 'staff-military:read';

    protected const WRITE = 'staff-military:write';

    protected const PAYOUTS = 'staff-finance:payouts';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Notification::fake();
        Cache::flush();
        config()->set('services.pw.alliance_id', self::ALLIANCE_ID);
        app(AllianceMembershipService::class)->clear();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);
        $this->app->instance(
            AuthoritativeNationMembershipService::class,
            $this->createStub(AuthoritativeNationMembershipService::class),
        );
    }

    /**
     * An administrator holding exactly the given role permissions.
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function staff(array $permissions, array $attributes = []): User
    {
        $admin = $this->createVerifiedAdmin($attributes);

        return $permissions === [] ? $admin : $this->grantPermissions($admin, $permissions);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function alliance(array $attributes = []): Alliance
    {
        return Alliance::factory()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function memberNation(array $attributes = []): Nation
    {
        return Nation::factory()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            'alliance_position_id' => 1,
            'num_cities' => 5,
            ...$attributes,
        ]);
    }

    protected function account(Nation $nation, string $name = 'Primary'): Account
    {
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = $name;
        $account->save();

        return $account;
    }

    /**
     * Turn on the admin setting that lets tokens with the payouts scope reach dangerous endpoints.
     */
    protected function enableDangerousEndpoints(): void
    {
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(true);
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyKey(string $key = 'staff-military-key-1'): array
    {
        return ['Idempotency-Key' => $key];
    }

    /**
     * Assert the endpoint refuses a member, an administrator without the permission and a token without the scope.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    protected function assertStaffGate(
        string $method,
        string $uri,
        string $scope,
        string $permission,
        array $payload = [],
        array $headers = [],
    ): void {
        $otherScope = $scope === self::READ ? self::WRITE : self::READ;

        $this->withApiToken($this->createVerifiedUser(), [$scope])
            ->json($method, $uri, $payload, $headers)
            ->assertForbidden();

        $this->withApiToken($this->staff([]), [$scope])
            ->json($method, $uri, $payload, $headers)
            ->assertForbidden();

        $this->withApiToken($this->staff([$permission]), [$otherScope])
            ->json($method, $uri, $payload, $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', $scope);
    }
}
