<?php

namespace Tests\Feature\API\V1\Staff\People;

use App\Models\Nation;
use App\Models\Role;
use App\Models\User;
use App\Services\AllianceMembershipService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffUsersRolesApiTest extends FeatureTestCase
{
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const SECRET_FIELDS = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'verification_code',
        'discord_verification_token',
        'name_canonical',
        'tokens',
    ];

    public function test_a_user_viewer_gets_the_directory_without_emails_or_role_assignments(): void
    {
        [$target, $role, $nation] = $this->targetUser();
        $admin = $this->admin(['view-users']);
        $queries = $this->captureQueries();

        $response = $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=all&search=Directory+Boundary')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.summary.total_users', 2)
            ->assertJsonPath('meta.summary.admins', 1);

        $this->assertSame([
            'id' => $target->id,
            'name' => 'Directory Boundary User',
            'nation_id' => $nation->id,
            'is_admin' => false,
            'disabled' => false,
            'verified_at' => $target->verified_at->toIso8601String(),
            'last_active_at' => $target->last_active_at?->toIso8601String(),
            'is_alliance_member' => true,
            'nation' => [
                'id' => $nation->id,
                'leader_name' => 'Directory Boundary Leader',
                'nation_name' => $nation->nation_name,
                'alliance_id' => 777,
                'discord' => 'directory-boundary-discord',
            ],
        ], $response->json('data.0'));

        $this->assertStringNotContainsString('directory-boundary@example.test', $response->getContent());
        $this->assertStringNotContainsString($role->name, $response->getContent());

        $directoryQueries = $queries->filter(fn (string $query): bool => $this->isDirectoryUserQuery($query));
        $this->assertNotEmpty($directoryQueries);
        $this->assertTrue($directoryQueries->every(fn (string $query): bool => preg_match('/[`"]email[`"]/', $query) !== 1));
        $this->assertSame(0, $this->assignedRoleQueriesAfterDirectory($queries)->count());

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=all&search=directory-boundary@example.test')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_emails_need_edit_users_and_roles_need_view_roles(): void
    {
        [$target, $role] = $this->targetUser();

        $this->withApiToken($this->admin(['view-users', 'edit-users']), ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=all&search=directory-boundary@example.test')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.email', 'directory-boundary@example.test')
            ->assertJsonMissingPath('data.0.roles');

        $this->withApiToken($this->admin(['view-users', 'view-roles']), ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=all&search=Directory+Boundary')
            ->assertOk()
            ->assertJsonPath('data.0.roles', [['id' => $role->id, 'name' => $role->name]])
            ->assertJsonMissingPath('data.0.email');
    }

    public function test_the_directory_supports_the_admin_page_filters(): void
    {
        [$target] = $this->targetUser();
        $disabled = $this->createVerifiedUser(['name' => 'Disabled Person']);
        $disabled->forceFill(['disabled' => true])->save();
        $unverified = User::factory()->create(['name' => 'Unverified Person', 'verified_at' => null]);
        $admin = $this->admin(['view-users']);

        $ids = fn (string $query): array => collect(
            $this->withApiToken($admin, ['staff-people:read'])->getJson('/api/v1/admin/users?'.$query)->assertOk()->json('data')
        )->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$target->id, $unverified->id, $admin->id])->sort()->values()->all(), $ids(''));
        $this->assertSame([$disabled->id], $ids('status=disabled'));
        $this->assertSame([$admin->id], $ids('is_admin=1'));
        $this->assertSame([$target->id], $ids('alliance_member=1'));
        $this->assertSame([$unverified->id], $ids('verification=unverified'));
        $this->assertSame([$target->id], $ids('search='.$target->nation_id));
        $this->assertSame([$target->id], $ids('search=directory-boundary-discord'));

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=banned&verification=sometimes')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'verification']);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/users?status=all&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 4);
    }

    public function test_user_detail_follows_the_same_boundaries_and_never_exposes_secrets(): void
    {
        [$target, $role] = $this->targetUser();
        $this->enableTwoFactor($target);
        $target->forceFill(['verification_code' => 'VERIFY-123', 'discord_verification_token' => 'discord-token-123'])->save();
        $this->attachDiscordAccount($target, ['discord_id' => '555000111', 'discord_username' => 'boundary-discord']);

        $viewer = $this->withApiToken($this->admin(['view-users']), ['staff-people:read'])
            ->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.name', 'Directory Boundary User')
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.roles')
            ->assertJsonMissingPath('data.discord_account');

        $editor = $this->withApiToken($this->admin(['view-users', 'edit-users', 'view-roles']), ['staff-people:read'])
            ->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'directory-boundary@example.test')
            ->assertJsonPath('data.roles', [['id' => $role->id, 'name' => $role->name]])
            ->assertJsonPath('data.discord_account.discord_id', '555000111')
            ->assertJsonPath('data.discord_account.discord_username', 'boundary-discord');

        foreach ([$viewer, $editor] as $response) {
            foreach (self::SECRET_FIELDS as $field) {
                $response->assertJsonMissingPath("data.{$field}");
            }

            $this->assertStringNotContainsString('VERIFY-123', $response->getContent());
            $this->assertStringNotContainsString('discord-token-123', $response->getContent());
            $this->assertStringNotContainsString($target->fresh()->password, $response->getContent());
        }

        $this->withApiToken($this->admin(['view-users']), ['staff-people:read'])
            ->getJson('/api/v1/admin/users/999999999')
            ->assertNotFound();
    }

    public function test_the_linked_discord_account_is_hidden_when_the_caller_could_not_manage_the_user(): void
    {
        [$target] = $this->targetUser();
        $this->attachDiscordAccount($target, ['discord_id' => '555000222']);
        $superiorRole = Role::query()->create(['name' => 'superior role', 'protected' => false]);
        DB::table('role_permissions')->insert(['role_id' => $superiorRole->id, 'permission' => 'manage-accounts']);
        $target->roles()->attach($superiorRole);

        $editor = $this->admin(['view-users', 'edit-users']);

        $this->withApiToken($editor, ['staff-people:read'])
            ->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'directory-boundary@example.test')
            ->assertJsonMissingPath('data.discord_account');

        $this->withApiToken($editor, ['staff-people:read'])
            ->getJson("/api/v1/admin/users/{$editor->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.discord_account');
    }

    public function test_roles_list_permissions_and_member_counts(): void
    {
        [, $role] = $this->targetUser();
        DB::table('role_permissions')->insert([
            ['role_id' => $role->id, 'permission' => 'view-members'],
            ['role_id' => $role->id, 'permission' => 'view-accounts'],
        ]);
        $protected = Role::query()->create(['name' => 'zz owners', 'protected' => true]);
        $admin = $this->admin(['view-roles']);

        $response = $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/roles')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $protected->id)
            ->assertJsonPath('data.0.protected', true);

        $row = collect($response->json('data'))->firstWhere('id', $role->id);
        $this->assertSame([
            'id' => $role->id,
            'name' => 'restricted access role',
            'protected' => false,
            'permissions' => ['view-accounts', 'view-members'],
            'users_count' => 1,
        ], $row);
    }

    public function test_role_detail_lists_assigned_users_only_for_callers_who_can_view_users(): void
    {
        [$target, $role, $nation] = $this->targetUser();
        $queries = $this->captureQueries();

        $withoutUsers = $this->withApiToken($this->admin(['view-roles']), ['staff-people:read'])
            ->getJson("/api/v1/admin/roles/{$role->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $role->id)
            ->assertJsonPath('data.users_count', 1)
            ->assertJsonMissingPath('data.users');

        $this->assertStringNotContainsString($target->name, $withoutUsers->getContent());
        $this->assertSame(0, $this->assignedUserQueries($queries)->count());

        $withUsers = $this->withApiToken($this->admin(['view-roles', 'view-users']), ['staff-people:read'])
            ->getJson("/api/v1/admin/roles/{$role->id}")
            ->assertOk()
            ->assertJsonPath('data.users', [[
                'id' => $target->id,
                'name' => 'Directory Boundary User',
                'nation_id' => $nation->id,
                'nation_name' => $nation->nation_name,
            ]]);

        $this->assertStringNotContainsString('directory-boundary@example.test', $withUsers->getContent());
        $this->assertGreaterThan(0, $this->assignedUserQueries($queries)->count());
        $this->assertTrue($this->assignedUserQueries($queries)->every(
            fn (string $query): bool => preg_match('/[`"]email[`"]/', $query) !== 1
        ));

        $this->withApiToken($this->admin(['view-roles']), ['staff-people:read'])
            ->getJson('/api/v1/admin/roles/999999999')
            ->assertNotFound();
    }

    public function test_user_and_role_endpoints_need_the_scope_an_administrator_and_the_permission(): void
    {
        [$target, $role] = $this->targetUser();
        $paths = [
            '/api/v1/admin/users' => 'view-users',
            "/api/v1/admin/users/{$target->id}" => 'view-users',
            '/api/v1/admin/roles' => 'view-roles',
            "/api/v1/admin/roles/{$role->id}" => 'view-roles',
        ];

        foreach ($paths as $path => $permission) {
            $this->withApiToken($this->admin([$permission]), ['staff-people:write', 'profile:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-people:read');

            $this->withApiToken($this->createVerifiedUser(), ['staff-people:read'])->getJson($path)->assertForbidden();
            $this->withApiToken($this->admin(['view-members']), ['staff-people:read'])->getJson($path)->assertForbidden();
        }
    }

    public function test_users_and_roles_cannot_be_changed_through_the_api(): void
    {
        [$target, $role] = $this->targetUser();
        $admin = $this->admin(['view-users', 'edit-users', 'view-roles', 'edit-roles']);
        $scopes = ['staff-people:read', 'staff-people:write'];

        $attempts = [
            ['postJson', '/api/v1/admin/users'],
            ['putJson', "/api/v1/admin/users/{$target->id}"],
            ['patchJson', "/api/v1/admin/users/{$target->id}"],
            ['deleteJson', "/api/v1/admin/users/{$target->id}"],
            ['postJson', '/api/v1/admin/roles'],
            ['putJson', "/api/v1/admin/roles/{$role->id}"],
            ['deleteJson', "/api/v1/admin/roles/{$role->id}"],
        ];

        foreach ($attempts as [$method, $path]) {
            $status = $this->withApiToken($admin, $scopes)->{$method}($path, ['name' => 'Changed', 'is_admin' => true])->status();
            $this->assertContains($status, [404, 405], "{$method} {$path} must not exist.");
        }

        $this->assertSame('Directory Boundary User', $target->fresh()->name);
        $this->assertFalse((bool) $target->fresh()->is_admin);
        $this->assertSame('restricted access role', $role->fresh()->name);
    }

    /**
     * @return array{User, Role, Nation}
     */
    private function targetUser(): array
    {
        config()->set('services.pw.alliance_id', 777);
        app(AllianceMembershipService::class)->clear();

        $nation = Nation::factory()->create([
            'alliance_id' => 777,
            'leader_name' => 'Directory Boundary Leader',
            'discord' => 'directory-boundary-discord',
        ]);
        $target = $this->createVerifiedUser([
            'name' => 'Directory Boundary User',
            'email' => 'directory-boundary@example.test',
            'nation_id' => $nation->id,
        ]);
        $role = Role::query()->create([
            'name' => 'restricted access role',
            'protected' => false,
        ]);
        $target->roles()->attach($role);

        return [$target, $role, $nation];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }

    /**
     * @return Collection<int, string>
     */
    private function captureQueries(): Collection
    {
        $queries = collect();

        DB::listen(function (QueryExecuted $query) use ($queries): void {
            $queries->push(strtolower($query->sql));
        });

        return $queries;
    }

    private function isDirectoryUserQuery(string $query): bool
    {
        return preg_match('/from\s+[`"]users[`"]/', $query) === 1
            && str_contains($query, 'order by')
            && str_contains($query, 'last_active_at');
    }

    /**
     * @param  Collection<int, string>  $queries
     * @return Collection<int, string>
     */
    private function assignedRoleQueriesAfterDirectory(Collection $queries): Collection
    {
        $directoryQueryIndex = $queries->search(fn (string $query): bool => $this->isDirectoryUserQuery($query));

        if ($directoryQueryIndex === false) {
            return collect();
        }

        return $queries->slice($directoryQueryIndex + 1)->filter(
            fn (string $query): bool => preg_match('/from\s+[`"]roles[`"]\s+inner join\s+[`"]role_user[`"]/', $query) === 1
        );
    }

    /**
     * Queries that read the users holding a role. The member count is a `count(*)` subquery
     * on the roles query and reads no user rows, so it is not one of them.
     *
     * @param  Collection<int, string>  $queries
     * @return Collection<int, string>
     */
    private function assignedUserQueries(Collection $queries): Collection
    {
        return $queries->filter(
            fn (string $query): bool => preg_match('/^select\s+[`"]users[`"]\.[`"]id[`"].*from\s+[`"]users[`"]\s+inner join\s+[`"]role_user[`"]/s', $query) === 1
        );
    }
}
