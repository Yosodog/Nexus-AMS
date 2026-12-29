<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\Account;
use App\Models\Grants;
use App\Models\Nation;
use App\Models\User;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\Settings\ApiAccessSettings;
use App\Services\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Fixtures shared by the staff aid-program API tests. The live Politics & War membership check
 * is replaced with a stub, as the web workflow tests for the same features do.
 */
trait BuildsProgramFixtures
{
    protected function setUpProgramFixtures(): void
    {
        Cache::flush();
        Cache::forever('alliances:membership:ids', [777]);
        Notification::fake();
        SettingService::setGrantApprovalsEnabled(true);
        SettingService::setCityAverage(15.0);
        SettingService::setCityAverageUpdatedAt(now());
        $this->app->instance(
            AuthoritativeNationMembershipService::class,
            $this->createStub(AuthoritativeNationMembershipService::class),
        );
    }

    /**
     * @param  array<string, mixed>  $nationAttributes
     * @return array{0: User, 1: Nation, 2: Account}
     */
    protected function createMemberWithAccount(int $nationId = 777001, bool $admin = false, array $nationAttributes = []): array
    {
        $nation = Nation::factory()->create([
            'id' => $nationId,
            'alliance_id' => 777,
            'alliance_position' => 'MEMBER',
            'alliance_position_id' => 2,
            'num_cities' => 5,
            ...$nationAttributes,
        ]);

        $user = ($admin ? User::factory()->verified()->admin() : User::factory()->verified())->create([
            'nation_id' => $nation->id,
        ]);

        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = 'Primary';
        $account->save();

        return [$user, $nation, $account];
    }

    /**
     * An administrator with a nation of their own and the given role permissions.
     *
     * @param  list<string>  $permissions
     */
    protected function createStaff(array $permissions, int $nationId = 777099): User
    {
        [$admin] = $this->createMemberWithAccount($nationId, admin: true);

        return $permissions === [] ? $admin : $this->grantPermissions($admin, $permissions);
    }

    /**
     * Turn the site switch for dangerous API endpoints on or off.
     */
    protected function allowDangerousEndpoints(bool $enabled = true): void
    {
        app(ApiAccessSettings::class)->setDangerousEndpointsEnabled($enabled);
    }

    /**
     * The scopes a token needs for the routes that credit accounts or change what a member owes.
     *
     * @return list<string>
     */
    protected function payoutScopes(): array
    {
        return ['staff-programs:write', 'staff-finance:payouts'];
    }

    /**
     * @return array<string, string>
     */
    protected function idempotencyHeaders(?string $key = null): array
    {
        return [EnsureApiIdempotency::HEADER => $key ?? (string) Str::uuid()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function createGrant(array $overrides = []): Grants
    {
        $grant = new Grants;
        $grant->name = $overrides['name'] ?? 'Growth Grant';
        $grant->slug = $overrides['slug'] ?? Str::slug($grant->name);
        $grant->description = $overrides['description'] ?? 'Support for growth.';
        $grant->money = $overrides['money'] ?? 100000;
        $grant->steel = $overrides['steel'] ?? 0;
        $grant->validation_rules = $overrides['validation_rules'] ?? [];
        $grant->is_enabled = $overrides['is_enabled'] ?? true;
        $grant->is_one_time = $overrides['is_one_time'] ?? false;
        $grant->save();

        return $grant->refresh();
    }
}
