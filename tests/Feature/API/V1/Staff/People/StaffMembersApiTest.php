<?php

namespace Tests\Feature\API\V1\Staff\People;

use App\Enums\MemberInactivityAutomation;
use App\Models\Account;
use App\Models\InactivityEvent;
use App\Models\MemberInactivityException;
use App\Models\Nation;
use App\Models\NationMilitary;
use App\Models\NationResources;
use App\Models\User;
use App\Services\AllianceMembershipService;
use App\Services\PWHelperService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffMembersApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const ALLIANCE_ID = 777;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.pw.alliance_id', self::ALLIANCE_ID);
        app(AllianceMembershipService::class)->clear();
    }

    public function test_every_people_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented(
            'api.v1.staff.members.',
            'api.v1.staff.users.',
            'api.v1.staff.roles.',
            'api.v1.staff.applications.',
            'api.v1.staff.recruitment.',
        );
    }

    public function test_the_roster_lists_members_without_bank_or_military_data_for_a_member_only_viewer(): void
    {
        $admin = $this->admin(['view-members']);
        $nation = $this->memberNation(['leader_name' => 'Roster Leader', 'nation_name' => 'Roster Nation', 'num_cities' => 12, 'score' => 2400.5, 'update_tz' => -5]);
        $this->memberNation(['alliance_position' => 'APPLICANT', 'leader_name' => 'Applicant Leader']);
        Nation::factory()->create(['leader_name' => 'Outsider Leader']);
        $this->account($nation, 'Hidden Vault');

        $queries = $this->captureQueries();

        $response = $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/members')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.summary.total_members', 1)
            ->assertJsonPath('meta.summary.total_cities', 12)
            ->assertJsonPath('meta.summary.inactive_members', 0);

        $this->assertSame([
            'nation_id' => $nation->id,
            'leader_name' => 'Roster Leader',
            'nation_name' => 'Roster Nation',
            'score' => 2400.5,
            'cities' => 12,
            'timezone' => -5,
            'is_inactive' => false,
            'inactive_since_at' => null,
            'last_active_at' => null,
            'inactivity' => null,
        ], $response->json('data.0'));

        foreach (['accounts', 'nation_resources', 'nation_military', 'nation_profitability_snapshots'] as $table) {
            $this->assertSame(0, $this->selectsFrom($queries, $table), "Unexpected query against {$table}.");
        }
    }

    public function test_the_roster_adds_bank_military_and_profitability_data_only_with_the_matching_permissions(): void
    {
        $nation = $this->memberNation(['num_cities' => 10]);
        $this->account($nation, 'Visible Vault', 5000);

        $accounts = $this->withApiToken($this->admin(['view-members', 'view-accounts']), ['staff-people:read'])
            ->getJson('/api/v1/admin/members')
            ->assertOk()
            ->assertJsonPath('data.0.resources.money.total', 5000)
            ->assertJsonPath('data.0.resources.money.in_nation', 0)
            ->assertJsonMissingPath('data.0.military')
            ->assertJsonMissingPath('data.0.spies')
            ->assertJsonMissingPath('data.0.profitability');
        $this->assertSame(['money', 'steel', 'gasoline', 'aluminum', 'munitions', 'uranium', 'food'], array_keys($accounts->json('data.0.resources')));

        $this->withApiToken($this->admin(['view-members', 'view-wars']), ['staff-people:read'])
            ->getJson('/api/v1/admin/members')
            ->assertOk()
            ->assertJsonPath('data.0.spies', 0)
            ->assertJsonPath('data.0.military.soldiers.units', 0)
            ->assertJsonPath('data.0.military.ships.percent_of_max', 0)
            ->assertJsonMissingPath('data.0.resources');

        $this->withApiToken($this->admin(['view-members', 'view-financial-reports']), ['staff-people:read'])
            ->getJson('/api/v1/admin/members')
            ->assertOk()
            ->assertJsonPath('data.0.profitability', null)
            ->assertJsonMissingPath('data.0.resources')
            ->assertJsonMissingPath('data.0.military');
    }

    public function test_the_roster_can_be_searched_filtered_by_inactivity_and_paginated(): void
    {
        $admin = $this->admin(['view-members']);
        $alpha = $this->memberNation(['leader_name' => 'Alpha Chief']);
        $bravo = $this->memberNation(['leader_name' => 'Bravo Chief']);
        $charlie = $this->memberNation(['leader_name' => 'Charlie Boss']);
        InactivityEvent::query()->create([
            'nation_id' => $bravo->id,
            'episode_started_at' => CarbonImmutable::parse('2026-12-01 10:00:00 UTC'),
            'detected_inactive_at' => CarbonImmutable::parse('2026-12-01 10:00:00 UTC'),
        ]);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/members?search=CHIEF')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nation_id', $alpha->id)
            ->assertJsonPath('data.1.nation_id', $bravo->id);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/members?inactive=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nation_id', $bravo->id)
            ->assertJsonPath('data.0.is_inactive', true)
            ->assertJsonPath('data.0.inactive_since_at', '2026-12-01T10:00:00+00:00')
            ->assertJsonPath('data.0.inactivity.episode_started_at', '2026-12-01T10:00:00+00:00')
            ->assertJsonPath('meta.summary.inactive_members', 1);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/members?inactive=0&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nation_id', $charlie->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.current_page', 2);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson('/api/v1/admin/members?inactive=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('inactive');
    }

    public function test_member_endpoints_need_the_scope_an_administrator_and_the_permission(): void
    {
        $nation = $this->memberNation();
        $withPermission = $this->admin(['view-members']);

        foreach (['/api/v1/admin/members', "/api/v1/admin/members/{$nation->id}"] as $path) {
            $this->withApiToken($withPermission, ['profile:read', 'staff-people:write'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-people:read');

            $this->withApiToken($this->createVerifiedUser(), ['staff-people:read'])->getJson($path)->assertForbidden();
            $this->withApiToken($this->admin(['view-users']), ['staff-people:read'])->getJson($path)->assertForbidden();
        }
    }

    public function test_member_detail_hides_every_gated_section_from_a_member_only_viewer(): void
    {
        $admin = $this->admin(['view-members']);
        $nation = $this->memberNation(['leader_name' => 'Detail Leader', 'num_cities' => 9, 'score' => 1800.25]);
        $this->account($nation, 'Hidden Vault');
        MemberInactivityException::factory()->create(['nation_id' => $nation->id, 'private_notes' => 'Staff eyes only.']);

        $queries = $this->captureQueries();

        $response = $this->withApiToken($admin, ['staff-people:read'])
            ->getJson("/api/v1/admin/members/{$nation->id}")
            ->assertOk()
            ->assertJsonPath('data.nation.id', $nation->id)
            ->assertJsonPath('data.nation.leader_name', 'Detail Leader')
            ->assertJsonPath('data.nation.alliance_id', self::ALLIANCE_ID)
            ->assertJsonPath('data.score', 1800.25)
            ->assertJsonPath('data.cities', 9)
            ->assertJsonPath('data.score_history', [])
            ->assertJsonPath('data.timeline.limit', 30)
            ->assertJsonPath('data.timeline.is_truncated', false);

        $this->assertSame(
            ['nation', 'score', 'cities', 'score_history', 'timeline'],
            array_keys($response->json('data')),
        );
        $this->assertStringNotContainsString('Hidden Vault', $response->getContent());
        $this->assertStringNotContainsString('Staff eyes only.', $response->getContent());
        $this->assertNotContains('finance', $response->json('data.timeline.available_categories'));

        foreach (['accounts', 'taxes', 'member_inactivity_exceptions'] as $table) {
            $this->assertSame(0, $this->selectsFrom($queries, $table), "Unexpected query against {$table}.");
        }
    }

    public function test_member_detail_adds_each_section_with_its_permission(): void
    {
        $nation = $this->memberNation();
        $this->account($nation, 'Visible Vault', 1234.5);
        $exception = MemberInactivityException::factory()->create(['nation_id' => $nation->id, 'private_notes' => 'Staff eyes only.']);

        $admin = $this->admin([
            'view-members', 'view-accounts', 'view-city-grants', 'view-grants', 'view-loans', 'view-mmr', 'view-taxes', 'manage-member-exceptions',
        ]);

        $response = $this->withApiToken($admin, ['staff-people:read'])
            ->getJson("/api/v1/admin/members/{$nation->id}")
            ->assertOk()
            ->assertJsonPath('data.taxes.last_30_days.total_money', 0)
            ->assertJsonPath('data.taxes.daily_history', [])
            ->assertJsonPath('data.taxes.last_7_days', [])
            ->assertJsonPath('data.resource_history', [])
            ->assertJsonPath('data.recent_loans', [])
            ->assertJsonPath('data.recent_grants', [])
            ->assertJsonPath('data.recent_city_grants', [])
            ->assertJsonPath('data.accounts.0.name', 'Visible Vault')
            ->assertJsonPath('data.accounts.0.frozen', false)
            ->assertJsonPath('data.accounts.0.resources.money', 1234.5)
            ->assertJsonPath('data.inactivity_exceptions.0.id', $exception->id)
            ->assertJsonPath('data.inactivity_exceptions.0.private_notes', 'Staff eyes only.')
            ->assertJsonPath('data.inactivity_exceptions.0.status', 'active');

        $this->assertContains('finance', $response->json('data.timeline.available_categories'));

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson("/api/v1/admin/members/{$nation->id}?timeline_filter=1&timeline_categories[]=membership")
            ->assertOk()
            ->assertJsonPath('data.timeline.selected_categories', ['membership']);

        $this->withApiToken($admin, ['staff-people:read'])
            ->getJson("/api/v1/admin/members/{$nation->id}?timeline_categories[]=gossip")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timeline_categories.0');
    }

    public function test_member_detail_returns_404_for_an_unknown_nation(): void
    {
        $this->withApiToken($this->admin(['view-members']), ['staff-people:read'])
            ->getJson('/api/v1/admin/members/999999999')
            ->assertNotFound();
    }

    public function test_staff_can_create_update_and_revoke_an_inactivity_exception(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-06 18:00:00 UTC'));
        $nation = Nation::factory()->create();
        $staff = $this->admin(['view-members', 'manage-member-exceptions']);

        $created = $this->withApiToken($staff, ['staff-people:write'])
            ->postJson("/api/v1/admin/members/{$nation->id}/inactivity-exceptions", $this->exceptionPayload([
                'starts_at' => '2026-08-07T12:00',
                'ends_at' => '2026-08-09T12:00',
                'timezone' => 'America/Chicago',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.nation_id', $nation->id)
            ->assertJsonPath('data.category', 'military_leave')
            ->assertJsonPath('data.category_label', 'Military leave')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.starts_at', '2026-08-07T17:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2026-08-09T17:00:00+00:00')
            ->assertJsonPath('data.timezone', 'America/Chicago')
            ->assertJsonPath('data.private_notes', 'Documentation reviewed.')
            ->assertJsonPath('data.affected_automations', [
                MemberInactivityAutomation::SendInGameMessage->value,
                MemberInactivityAutomation::DisableAccount->value,
            ])
            ->assertJsonPath('data.approved_by', ['id' => $staff->id, 'name' => $staff->name])
            ->assertJsonPath('data.revoked_at', null);

        $exceptionId = $created->json('data.id');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member_inactivity_exception_created',
            'actor_id' => $staff->id,
            'subject_id' => $exceptionId,
        ]);

        $this->withApiToken($staff, ['staff-people:write'])
            ->putJson("/api/v1/admin/members/{$nation->id}/inactivity-exceptions/{$exceptionId}", $this->exceptionPayload([
                'starts_at' => '2026-08-07T12:00',
                'ends_at' => '2026-08-12T12:00',
                'timezone' => 'America/Chicago',
                'member_reason' => 'Leave extended.',
            ]))
            ->assertOk()
            ->assertJsonPath('data.id', $exceptionId)
            ->assertJsonPath('data.ends_at', '2026-08-12T17:00:00+00:00')
            ->assertJsonPath('data.member_reason', 'Leave extended.');

        $this->withApiToken($staff, ['staff-people:write'])
            ->deleteJson("/api/v1/admin/members/{$nation->id}/inactivity-exceptions/{$exceptionId}", [
                'revocation_reason' => 'Returned early.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.revocation_reason', 'Returned early.')
            ->assertJsonPath('data.revoked_by', ['id' => $staff->id, 'name' => $staff->name]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'member_inactivity_exception_updated', 'subject_id' => $exceptionId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member_inactivity_exception_revoked', 'subject_id' => $exceptionId]);
    }

    public function test_inactivity_exceptions_need_the_write_scope_and_both_permissions(): void
    {
        $nation = Nation::factory()->create();
        $path = "/api/v1/admin/members/{$nation->id}/inactivity-exceptions";

        $this->withApiToken($this->admin(['view-members', 'manage-member-exceptions']), ['staff-people:read'])
            ->postJson($path, $this->exceptionPayload())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-people:write');

        $this->withApiToken($this->admin(['view-members']), ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload())
            ->assertForbidden();

        $this->withApiToken($this->admin(['manage-member-exceptions']), ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload())
            ->assertForbidden();

        $this->withApiToken($this->createVerifiedUser(), ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('member_inactivity_exceptions', 0);
    }

    public function test_inactivity_exceptions_enforce_the_same_validation_and_business_rules_as_the_admin_page(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-06 12:00:00 UTC'));
        $nation = Nation::factory()->create();
        $staff = $this->admin(['view-members', 'manage-member-exceptions']);
        $path = "/api/v1/admin/members/{$nation->id}/inactivity-exceptions";

        $this->withApiToken($staff, ['staff-people:write'])
            ->postJson($path, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category', 'starts_at', 'ends_at', 'member_reason', 'affected_automations']);

        $this->withApiToken($staff, ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload(['timezone' => 'Mars/Olympus_Mons']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timezone');

        $this->withApiToken($staff, ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload(['starts_at' => '2026-08-01T12:00', 'ends_at' => '2026-08-02T12:00']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at');

        $this->withApiToken($staff, ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload(['starts_at' => '2026-08-07T12:00', 'ends_at' => '2026-08-09T12:00']))
            ->assertCreated();

        $this->withApiToken($staff, ['staff-people:write'])
            ->postJson($path, $this->exceptionPayload(['starts_at' => '2026-08-08T12:00', 'ends_at' => '2026-08-10T12:00']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_at');

        $this->assertDatabaseCount('member_inactivity_exceptions', 1);
    }

    public function test_an_exception_cannot_be_changed_through_another_member(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-06 12:00:00 UTC'));
        $staff = $this->admin(['view-members', 'manage-member-exceptions']);
        $owner = Nation::factory()->create();
        $other = Nation::factory()->create();
        $exception = MemberInactivityException::factory()->create([
            'nation_id' => $owner->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(3),
        ]);

        $this->withApiToken($staff, ['staff-people:write'])
            ->putJson("/api/v1/admin/members/{$other->id}/inactivity-exceptions/{$exception->id}", $this->exceptionPayload())
            ->assertNotFound();

        $this->withApiToken($staff, ['staff-people:write'])
            ->deleteJson("/api/v1/admin/members/{$other->id}/inactivity-exceptions/{$exception->id}", ['revocation_reason' => 'Wrong member.'])
            ->assertNotFound();

        $this->assertNull($exception->fresh()->revoked_at);
    }

    public function test_an_expired_exception_cannot_be_revoked(): void
    {
        $staff = $this->admin(['view-members', 'manage-member-exceptions']);
        $nation = Nation::factory()->create();
        $exception = MemberInactivityException::factory()->create([
            'nation_id' => $nation->id,
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->subDay(),
        ]);

        $this->withApiToken($staff, ['staff-people:write'])
            ->deleteJson("/api/v1/admin/members/{$nation->id}/inactivity-exceptions/{$exception->id}", ['revocation_reason' => 'Too late.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('revocation_reason');

        $this->withApiToken($staff, ['staff-people:write'])
            ->deleteJson("/api/v1/admin/members/{$nation->id}/inactivity-exceptions/{$exception->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('revocation_reason');
    }

    public function test_the_older_member_list_nulls_and_never_queries_sections_the_viewer_may_not_see(): void
    {
        $nation = $this->nationWithRestrictedData();
        $queries = $this->captureQueries();

        $this->withApiToken($this->admin(['view-members']), ['staff-people:read'])
            ->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonCount(1, 'members')
            ->assertJsonPath('members.0.nation.id', $nation->id)
            ->assertJsonPath('members.0.nation.leader_name', 'Older Format Leader')
            ->assertJsonPath('members.0.nation.resources', null)
            ->assertJsonPath('members.0.nation.military', null)
            ->assertJsonPath('members.0.nation.discord_id', null)
            ->assertJsonMissingPath('members.0.nation.user')
            ->assertJsonPath('members.0.discord', [
                'nation_handle' => 'ada',
                'nation_discord_id' => null,
                'account' => null,
            ]);

        foreach (['nation_resources', 'nation_military', 'discord_accounts'] as $table) {
            $this->assertSame(0, $this->selectsFrom($queries, $table), "Unexpected query against {$table}.");
        }

        $this->withApiToken($this->admin(['view-members']), ['*'])
            ->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonPath('members.0.nation.resources', null)
            ->assertJsonPath('members.0.nation.military', null);
    }

    public function test_the_older_member_list_adds_each_section_with_its_permission(): void
    {
        $this->nationWithRestrictedData();

        $this->withApiToken($this->admin(['view-members', 'view-accounts']), ['staff-people:read'])
            ->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonPath('members.0.nation.resources.money', 777)
            ->assertJsonPath('members.0.nation.military', null)
            ->assertJsonPath('members.0.discord.account', null);

        foreach (['view-mmr', 'view-wars'] as $permission) {
            $this->withApiToken($this->admin(['view-members', $permission]), ['staff-people:read'])
                ->getJson('/api/v1/members')
                ->assertOk()
                ->assertJsonPath('members.0.nation.military.spies', 42)
                ->assertJsonPath('members.0.nation.resources', null)
                ->assertJsonPath('members.0.discord.account', null);
        }

        $this->withApiToken($this->admin(['view-members', 'edit-users']), ['staff-people:read'])
            ->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonPath('members.0.nation.discord_id', '314159')
            ->assertJsonPath('members.0.discord.nation_discord_id', '314159')
            ->assertJsonPath('members.0.discord.account.discord_id', '271828')
            ->assertJsonPath('members.0.nation.resources', null)
            ->assertJsonPath('members.0.nation.military', null);
    }

    public function test_the_older_member_list_hides_discord_links_of_users_the_viewer_may_not_manage(): void
    {
        $nation = $this->nationWithRestrictedData();
        $this->grantPermissions($nation->user, ['manage-loans']);

        $this->withApiToken($this->admin(['view-members', 'edit-users']), ['staff-people:read'])
            ->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonPath('members.0.nation.discord_id', null)
            ->assertJsonPath('members.0.discord.nation_discord_id', null)
            ->assertJsonPath('members.0.discord.account', null);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function memberNation(array $attributes = []): Nation
    {
        return Nation::factory()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'alliance_position' => 'MEMBER',
            ...$attributes,
        ]);
    }

    /**
     * A member with in-nation resources, military units and a linked Discord account.
     */
    private function nationWithRestrictedData(): Nation
    {
        $nation = $this->memberNation(['leader_name' => 'Older Format Leader', 'discord' => 'ada', 'discord_id' => '314159']);

        (new NationResources)->forceFill([
            ...array_fill_keys(PWHelperService::resources(), 5),
            'credits' => 0,
            'nation_id' => $nation->id,
            'money' => 777,
        ])->save();

        $units = array_diff(Schema::getColumnListing('nation_military'), ['id', 'nation_id', 'created_at', 'updated_at', 'deleted_at']);
        (new NationMilitary)->forceFill([...array_fill_keys($units, 0), 'nation_id' => $nation->id, 'spies' => 42])->save();

        $this->attachDiscordAccount($this->createVerifiedUser(['nation_id' => $nation->id]), ['discord_id' => '271828']);

        return $nation;
    }

    private function account(Nation $nation, string $name, float $money = 123456.78): Account
    {
        $account = new Account;
        $account->forceFill([
            'nation_id' => $nation->id,
            'name' => $name,
            'money' => $money,
        ])->save();

        return $account;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function exceptionPayload(array $overrides = []): array
    {
        return [
            'category' => 'military_leave',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            'timezone' => 'UTC',
            'member_reason' => 'Approved leave pauses the selected inactivity actions.',
            'private_notes' => 'Documentation reviewed.',
            'affected_automations' => [
                MemberInactivityAutomation::SendInGameMessage->value,
                MemberInactivityAutomation::DisableAccount->value,
            ],
            ...$overrides,
        ];
    }

    /**
     * @return \ArrayObject<int, string>
     */
    private function captureQueries(): \ArrayObject
    {
        $queries = new \ArrayObject;

        DB::listen(function (QueryExecuted $query) use ($queries): void {
            $queries->append(strtolower($query->sql));
        });

        return $queries;
    }

    /**
     * @param  \ArrayObject<int, string>  $queries
     */
    private function selectsFrom(\ArrayObject $queries, string $table): int
    {
        $pattern = '/from\s+[`"]?'.preg_quote($table, '/').'[`"]?/i';

        return collect($queries->getArrayCopy())->filter(fn (string $query): bool => preg_match($pattern, $query) === 1)->count();
    }
}
