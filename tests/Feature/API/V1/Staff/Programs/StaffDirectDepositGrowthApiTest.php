<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Jobs\AssignTaxBracket;
use App\Models\Account;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositTaxBracket;
use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use App\Models\Nation;
use App\Services\PWHelperService;
use App\Services\SettingService;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffDirectDepositGrowthApiTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
        Queue::fake();
    }

    public function test_direct_deposit_overview_lists_brackets_and_enrollments(): void
    {
        [$member, $nation, $account] = $this->createMemberWithAccount();
        $account->user()->associate($member)->save();
        $this->createBracket(0);
        $this->createBracket(10, ['money' => 12.5]);
        $enrollment = DirectDepositEnrollment::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 321,
            'enrolled_at' => now(),
        ]);
        $staff = $this->createStaff(['view-accounts', 'view-dd']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/direct-deposit')
            ->assertOk()
            ->assertJsonCount(2, 'data.brackets')
            ->assertJsonPath('data.brackets.0.city_number', 0)
            ->assertJsonPath('data.brackets.0.is_fallback', true)
            ->assertJsonPath('data.brackets.1.city_number', 10)
            ->assertJsonPath('data.brackets.1.is_fallback', false)
            ->assertJsonPath('data.brackets.1.rates.money', 12.5)
            ->assertJsonPath('data.brackets.1.rates.food', 10)
            ->assertJsonCount(1, 'data.enrollments')
            ->assertJsonPath('data.enrollments.0.id', $enrollment->id)
            ->assertJsonPath('data.enrollments.0.nation_id', $nation->id)
            ->assertJsonPath('data.enrollments.0.status', 'active')
            ->assertJsonPath('data.enrollments.0.account.name', 'Primary')
            ->assertJsonPath('data.enrollments.0.owner.id', $member->id)
            ->assertJsonMissingPath('data.enrollments.0.owner.email');

        $this->assertSame(
            ['id', 'nation_id', 'status', 'alliance_id', 'offshore', 'account', 'owner', 'enrolled_at', 'disenrollment_requested_at'],
            array_keys($response->json('data.enrollments.0')),
        );
        $this->assertSame(PWHelperService::resources(), array_keys($response->json('data.brackets.0.rates')));
    }

    public function test_direct_deposit_overview_needs_an_accounts_permission_and_view_dd_like_the_admin_page(): void
    {
        $onlyDirectDeposit = $this->createStaff(['view-dd'], 777098);
        $onlyAccounts = $this->createStaff(['view-accounts'], 777097);
        $managerOfAccounts = $this->createStaff(['manage-accounts', 'view-dd'], 777096);

        $this->withApiToken($onlyDirectDeposit, ['staff-programs:read'])
            ->getJson('/api/v1/admin/direct-deposit')
            ->assertForbidden();
        $this->withApiToken($onlyAccounts, ['staff-programs:read'])
            ->getJson('/api/v1/admin/direct-deposit')
            ->assertForbidden();
        $this->withApiToken($managerOfAccounts, ['staff-programs:read'])
            ->getJson('/api/v1/admin/direct-deposit')
            ->assertOk();
    }

    public function test_staff_can_create_a_bracket_with_the_default_rates(): void
    {
        $staff = $this->createStaff(['manage-dd']);
        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson('/api/v1/admin/direct-deposit/brackets', ['city_number' => 15], $this->idempotencyHeaders())
            ->assertCreated()
            ->assertJsonPath('data.city_number', 15)
            ->assertJsonPath('data.rates.money', 10)
            ->assertJsonPath('data.rates.steel', 10);

        $this->assertDatabaseHas('audit_logs', ['action' => 'direct_deposit_bracket_created', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson('/api/v1/admin/direct-deposit/brackets', ['city_number' => 15], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_number']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson('/api/v1/admin/direct-deposit/brackets', ['city_number' => -1], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['city_number']);

        $this->assertDatabaseCount('direct_deposit_tax_brackets', 1);
    }

    public function test_staff_can_update_rates_on_selected_brackets_only(): void
    {
        $first = $this->createBracket(5);
        $second = $this->createBracket(10);
        $untouched = $this->createBracket(15);
        $staff = $this->createStaff(['manage-dd']);
        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson('/api/v1/admin/direct-deposit/brackets', [
                'selected' => [$first->id, $second->id],
                'rates' => ['money' => 25.5, 'food' => 0],
            ], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('meta.updated_rates.money', 25.5)
            ->assertJsonPath('meta.updated_rates.food', 0)
            ->assertJsonCount(3, 'data.brackets')
            ->assertJsonPath('data.brackets.0.rates.money', 25.5)
            ->assertJsonPath('data.brackets.0.rates.food', 0)
            ->assertJsonPath('data.brackets.0.rates.steel', 10)
            ->assertJsonPath('data.brackets.2.rates.money', 10);

        $this->assertSame('10.00', $untouched->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'direct_deposit_brackets_updated', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson('/api/v1/admin/direct-deposit/brackets', [
                'selected' => [$first->id, 999999],
                'rates' => ['money' => 100.01, 'credits' => 5],
            ], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selected.1', 'rates']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson('/api/v1/admin/direct-deposit/brackets', [
                'selected' => [$first->id],
                'rates' => ['money' => null],
            ], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rates']);

        $this->assertSame('25.50', $first->fresh()->money);
    }

    public function test_deleting_brackets_never_removes_the_fallback_bracket(): void
    {
        $fallback = $this->createBracket(0);
        $bracket = $this->createBracket(10);
        $staff = $this->createStaff(['manage-dd']);
        $this->allowDangerousEndpoints();

        $this->withApiToken($staff, $this->payoutScopes())
            ->deleteJson('/api/v1/admin/direct-deposit/brackets', ['selected' => [$fallback->id, $bracket->id]], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('meta.deleted', 1)
            ->assertJsonCount(1, 'data.brackets')
            ->assertJsonPath('data.brackets.0.id', $fallback->id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'direct_deposit_brackets_deleted', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->deleteJson('/api/v1/admin/direct-deposit/brackets', ['selected' => [999999]], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selected.0']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->deleteJson('/api/v1/admin/direct-deposit/brackets', [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selected']);
    }

    public function test_growth_circle_overview_lists_enrollments_with_eligibility_and_totals(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount(777001, nationAttributes: ['color' => 'green', 'vacation_mode_turns' => 0]);
        [, $paused, $pausedAccount] = $this->createMemberWithAccount(777002, nationAttributes: ['color' => 'beige', 'vacation_mode_turns' => 0]);
        $enrollment = $this->enrollInGrowthCircles($nation, $account, now()->subDays(3));
        $this->enrollInGrowthCircles($paused, $pausedAccount, now()->subDay());
        $this->createDistribution($enrollment, now()->subDays(2)->toDateString(), ['food' => 100, 'coal' => 5]);
        $this->createDistribution($enrollment, now()->subDay()->toDateString(), ['food' => 50.5]);
        $this->createDistribution($enrollment, now()->subDays(30)->toDateString(), ['food' => 999]);
        $staff = $this->createStaff(['view-growth-circles']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/growth-circles')
            ->assertOk()
            ->assertJsonCount(2, 'data.enrollments')
            ->assertJsonPath('data.enrollments.0.id', $enrollment->id)
            ->assertJsonPath('data.enrollments.0.nation.id', $nation->id)
            ->assertJsonPath('data.enrollments.0.account.name', 'Primary')
            ->assertJsonPath('data.enrollments.0.eligible', true)
            ->assertJsonPath('data.enrollments.0.ineligible_reason', null)
            ->assertJsonPath('data.enrollments.0.last_distribution.cycle_date', now()->subDay()->toDateString())
            ->assertJsonPath('data.enrollments.0.last_distribution.resources.food', 50.5)
            ->assertJsonPath('data.enrollments.0.seven_day_resources.food', 150.5)
            ->assertJsonPath('data.enrollments.0.seven_day_resources.coal', 5)
            ->assertJsonPath('data.enrollments.1.eligible', false)
            ->assertJsonPath('data.enrollments.1.ineligible_reason', 'Not available while in beige.')
            ->assertJsonPath('data.enrollments.1.last_distribution', null);

        $this->assertSame(
            ['id', 'nation_id', 'nation', 'account', 'enrolled_at', 'eligible', 'ineligible_reason', 'last_distribution', 'seven_day_resources'],
            array_keys($response->json('data.enrollments.0')),
        );
    }

    public function test_growth_circle_history_is_paginated_and_filterable(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        [, $other, $otherAccount] = $this->createMemberWithAccount(777002);
        $enrollment = $this->enrollInGrowthCircles($nation, $account, now()->subDays(10));
        $otherEnrollment = $this->enrollInGrowthCircles($other, $otherAccount, now()->subDays(10));
        $this->createDistribution($enrollment, '2026-11-01', ['food' => 10]);
        $latest = $this->createDistribution($enrollment, '2026-11-03', ['food' => 30, 'uranium' => 2]);
        $this->createDistribution($otherEnrollment, '2026-11-02', ['food' => 20]);
        $staff = $this->createStaff(['view-growth-circles']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/growth-circles/history')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $latest->id)
            ->assertJsonPath('data.0.cycle_date', '2026-11-03')
            ->assertJsonPath('data.0.nation_id', $nation->id)
            ->assertJsonPath('data.0.account.name', 'Primary')
            ->assertJsonPath('data.0.resources.food', 30)
            ->assertJsonPath('data.0.resources.uranium', 2);

        $this->assertSame(
            ['id', 'cycle_date', 'nation_id', 'nation_name', 'account', 'resources', 'created_at'],
            array_keys($response->json('data.0')),
        );

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson("/api/v1/admin/growth-circles/history?from=2026-11-02&to=2026-11-03&nation_id={$other->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cycle_date', '2026-11-02');

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/growth-circles/history?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/growth-circles/history?from=yesterday')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from']);
    }

    public function test_staff_can_force_disenroll_a_nation(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $this->enrollInGrowthCircles($nation, $account, now()->subDays(3));
        $staff = $this->createStaff(['manage-growth-circles']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/growth-circles/enrollments/{$nation->id}/disenroll")
            ->assertOk()
            ->assertJsonPath('data.nation_id', $nation->id)
            ->assertJsonPath('data.enrolled', false);

        $this->assertDatabaseCount('growth_circle_enrollments', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_disenrolled', 'actor_id' => $staff->id]);
        Queue::assertPushed(AssignTaxBracket::class, 1);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson('/api/v1/admin/growth-circles/enrollments/999999/disenroll')
            ->assertNotFound();
    }

    public function test_reapplying_a_bracket_needs_the_diagnostic_permission_and_a_configured_bracket(): void
    {
        [, $nation] = $this->createMemberWithAccount();
        $manager = $this->createStaff(['manage-growth-circles'], 777098);
        $recovery = $this->createStaff(['manage-growth-circles', 'view-diagnostic-info'], 777097);

        $this->withApiToken($manager, ['staff-programs:write'])
            ->postJson("/api/v1/admin/growth-circles/enrollments/{$nation->id}/reapply-bracket")
            ->assertForbidden();

        SettingService::setGrowthCirclesTaxId(0);

        $this->withApiToken($recovery, ['staff-programs:write'])
            ->postJson("/api/v1/admin/growth-circles/enrollments/{$nation->id}/reapply-bracket")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'tax_bracket_not_configured');

        Queue::assertNothingPushed();
        SettingService::setGrowthCirclesTaxId(555);

        $this->withApiToken($recovery, ['staff-programs:write'])
            ->postJson("/api/v1/admin/growth-circles/enrollments/{$nation->id}/reapply-bracket")
            ->assertOk()
            ->assertJsonPath('data.nation_id', $nation->id)
            ->assertJsonPath('data.queued', true);

        Queue::assertPushed(AssignTaxBracket::class, 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bracket_reapplied', 'actor_id' => $recovery->id]);
    }

    /**
     * @param  array<string, float|int>  $rates
     */
    private function createBracket(int $cityNumber, array $rates = []): DirectDepositTaxBracket
    {
        return DirectDepositTaxBracket::query()->create([
            ...array_fill_keys(PWHelperService::resources(), 10),
            ...$rates,
            'city_number' => $cityNumber,
        ]);
    }

    private function enrollInGrowthCircles(Nation $nation, Account $account, DateTimeInterface $enrolledAt): GrowthCircleEnrollment
    {
        return GrowthCircleEnrollment::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 321,
            'enrolled_at' => $enrolledAt,
        ]);
    }

    /**
     * @param  array<string, float|int>  $resources
     */
    private function createDistribution(GrowthCircleEnrollment $enrollment, string $cycleDate, array $resources): GrowthCircleDistribution
    {
        return GrowthCircleDistribution::query()->create([
            'nation_id' => $enrollment->nation_id,
            'account_id' => $enrollment->account_id,
            'enrollment_id' => $enrollment->id,
            'cycle_date' => $cycleDate,
            ...$resources,
        ]);
    }
}
