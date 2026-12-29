<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Enums\LoanStatus;
use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Jobs\AssignTaxBracket;
use App\Models\DirectDepositTaxBracket;
use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MarketResource;
use App\Models\MMRTier;
use App\Models\TradePrice;
use App\Models\User;
use App\Services\PWHelperService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsTestUsers;
use Tests\FeatureTestCase;

/**
 * The admin pages now call the services they share with the public API. These tests pin the
 * web behaviour of the actions that had no coverage of their own before that extraction.
 */
class AdminPagesStillWorkTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
        SettingService::setLoanPaymentsEnabled(true);
        Queue::fake();
    }

    public function test_loan_pages_render_with_the_shared_figures(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 250000,
            'term_weeks' => 12,
            'status' => LoanStatus::Approved,
            'pending_key' => null,
            'remaining_balance' => 250000,
            'weekly_interest_paid' => 0,
            'scheduled_weekly_payment' => 22000,
            'past_due_amount' => 0,
            'accrued_interest_due' => 0,
            'interest_rate' => 5,
            'approved_at' => now(),
            'next_due_date' => now()->addWeek(),
        ]);
        LoanPayment::query()->create([
            'loan_id' => $loan->id,
            'account_id' => $account->id,
            'amount' => 22000,
            'principal_paid' => 9500,
            'interest_paid' => 12500,
            'payment_date' => now(),
        ]);
        $admin = $this->webAdmin(['view-loans']);

        $this->actingAs($admin)
            ->get(route('admin.loans'))
            ->assertOk()
            ->assertViewHas('portfolioStats', fn (array $stats): bool => $stats['active_count'] === 1
                && $stats['outstanding_principal'] === 250000.0
                && $stats['total_payoff_now'] === 250000.0)
            ->assertViewHas('activeLoans', fn ($loans): bool => (float) $loans->first()->total_owed_now === 250000.0
                && (float) $loans->first()->cycle_paid === 22000.0
                && (int) $loans->first()->days_to_due === 7);

        $this->actingAs($admin)
            ->get(route('admin.loans.view', ['Loan' => $loan->id]))
            ->assertOk()
            ->assertViewHas('totals', ['paid_total' => 22000.0, 'paid_principal' => 9500.0, 'paid_interest' => 12500.0])
            ->assertViewHas('scheduledWeeklyPayment', 22000.0)
            ->assertViewHas('weeksElapsed', 0)
            ->assertViewHas('loanPaymentsEnabled', true)
            ->assertViewHas('amortizationSchedule', fn (array $schedule): bool => count($schedule) === 12);
    }

    public function test_growth_circle_pages_and_actions_work(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount(777001, nationAttributes: ['color' => 'green', 'vacation_mode_turns' => 0]);
        $enrollment = GrowthCircleEnrollment::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'previous_tax_id' => 321,
            'enrolled_at' => now()->subDays(3),
        ]);
        GrowthCircleDistribution::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'enrollment_id' => $enrollment->id,
            'cycle_date' => now()->subDay()->toDateString(),
            'food' => 50.5,
        ]);
        SettingService::setGrowthCirclesTaxId(555);
        $admin = $this->webAdmin(['view-growth-circles', 'manage-growth-circles', 'view-diagnostic-info']);

        $this->actingAs($admin)
            ->get(route('admin.growth-circles.index'))
            ->assertOk()
            ->assertViewHas('rows', fn ($rows): bool => $rows->count() === 1
                && $rows->first()['eligibility']['eligible'] === true
                && $rows->first()['seven_day_resources']['food'] === 50.5);

        $this->actingAs($admin)
            ->get(route('admin.growth-circles.history', ['nation_id' => $nation->id]))
            ->assertOk()
            ->assertViewHas('rows', fn ($rows): bool => $rows->total() === 1);

        $this->actingAs($admin)
            ->get(route('admin.growth-circles.history', ['nation_id' => 999999]))
            ->assertOk()
            ->assertViewHas('rows', fn ($rows): bool => $rows->total() === 0);

        $this->actingAs($admin)
            ->from(route('admin.growth-circles.index'))
            ->post(route('admin.growth-circles.reapply-bracket', ['nation' => $nation->id]))
            ->assertRedirect(route('admin.growth-circles.index'))
            ->assertSessionHas('alert-type', 'success');

        $this->assertDatabaseHas('audit_logs', ['action' => 'bracket_reapplied']);

        $this->actingAs($admin)
            ->from(route('admin.growth-circles.index'))
            ->post(route('admin.growth-circles.force-disenroll', ['nation' => $nation->id]))
            ->assertRedirect(route('admin.growth-circles.index'))
            ->assertSessionHas('alert-type', 'success');

        $this->assertDatabaseCount('growth_circle_enrollments', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_disenrolled']);
        Queue::assertPushed(AssignTaxBracket::class, 2);

        SettingService::setGrowthCirclesTaxId(0);

        $this->actingAs($admin)
            ->from(route('admin.growth-circles.index'))
            ->post(route('admin.growth-circles.reapply-bracket', ['nation' => $nation->id]))
            ->assertRedirect(route('admin.growth-circles.index'))
            ->assertSessionHas('alert-type', 'error')
            ->assertSessionHas('alert-message', 'Growth Circles tax bracket is not configured.');
    }

    public function test_reapplying_a_growth_circle_bracket_on_the_website_still_needs_both_permissions(): void
    {
        [, $nation] = $this->createMemberWithAccount();
        SettingService::setGrowthCirclesTaxId(555);

        $this->actingAs($this->webAdmin(['manage-growth-circles']))
            ->post(route('admin.growth-circles.reapply-bracket', ['nation' => $nation->id]))
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_market_page_and_actions_work(): void
    {
        TradePrice::query()->create([
            'date' => now()->toDateString(),
            ...array_fill_keys(PWHelperService::resources(false, true), 100),
        ]);
        $resource = MarketResource::query()->create(['resource' => 'steel', 'is_enabled' => false, 'adjustment_percent' => 0, 'buy_cap_remaining' => 0]);
        $admin = $this->webAdmin(['view-market', 'manage-market']);

        $this->actingAs($admin)
            ->get(route('admin.market.index'))
            ->assertOk()
            ->assertViewHas('recentTransactions', fn ($transactions): bool => $transactions->isEmpty());

        $this->actingAs($admin)
            ->from(route('admin.market.index'))
            ->post(route('admin.market.resource.toggle', ['marketResource' => $resource->id]))
            ->assertRedirect(route('admin.market.index').'#market-resources')
            ->assertSessionHas('alert-type', 'success');

        $this->assertTrue($resource->fresh()->is_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resource_toggled']);

        $this->actingAs($admin)
            ->from(route('admin.market.index'))
            ->post(route('admin.market.resource.update', ['marketResource' => $resource->id]), [
                'adjustment_percent' => '-12.50',
                'buy_cap_remaining' => '25000',
            ])
            ->assertRedirect(route('admin.market.index').'#market-resources')
            ->assertSessionHas('alert-type', 'success');

        $this->assertSame('-12.50', $resource->fresh()->adjustment_percent);
        $this->assertSame('25000.00', $resource->fresh()->buy_cap_remaining);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resource_updated']);

        $this->actingAs($this->webAdmin(['view-market']))
            ->post(route('admin.market.resource.toggle', ['marketResource' => $resource->id]))
            ->assertForbidden();
    }

    public function test_direct_deposit_bracket_actions_work(): void
    {
        $fallback = DirectDepositTaxBracket::query()->create([...array_fill_keys(PWHelperService::resources(), 10), 'city_number' => 0]);
        $admin = $this->webAdmin(['manage-dd']);

        $this->actingAs($admin)
            ->post(route('admin.dd.brackets.create'), ['city_number' => 15])
            ->assertRedirect(route('admin.accounts.dashboard'))
            ->assertSessionHas('alert-message', 'Tax bracket created with default 10% rates.');

        $bracket = DirectDepositTaxBracket::query()->where('city_number', 15)->sole();
        $this->assertSame('10.00', $bracket->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'direct_deposit_bracket_created']);

        $this->actingAs($admin)
            ->from(route('admin.accounts.dashboard'))
            ->post(route('admin.dd.brackets.create'), ['city_number' => 15])
            ->assertRedirect(route('admin.accounts.dashboard'))
            ->assertSessionHasErrors('city_number');

        $this->actingAs($admin)
            ->post(route('admin.dd.brackets.update'), ['selected' => [$bracket->id], 'rates' => ['money' => '25.5']])
            ->assertRedirect(route('admin.accounts.dashboard'))
            ->assertSessionHas('alert-message', 'Selected brackets updated successfully.');

        $this->assertSame('25.50', $bracket->fresh()->money);
        $this->assertSame('10.00', $bracket->fresh()->food);
        $this->assertSame('10.00', $fallback->fresh()->money);

        $this->actingAs($admin)
            ->post(route('admin.dd.brackets.delete'), ['selected' => [$fallback->id, $bracket->id]])
            ->assertRedirect(route('admin.accounts.dashboard'))
            ->assertSessionHas('alert-message', '1 bracket(s) deleted successfully.');

        $this->assertSame([0], DirectDepositTaxBracket::query()->pluck('city_number')->all());

        $viewer = $this->webAdmin(['view-dd', 'view-accounts']);

        $this->actingAs($viewer)->post(route('admin.dd.brackets.create'), ['city_number' => 20])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.dd.brackets.delete'), ['selected' => [$fallback->id]])->assertForbidden();
    }

    public function test_mmr_page_and_tier_actions_work(): void
    {
        $fallback = MMRTier::query()->create([...array_fill_keys(UpdateAllMMRTiersRequest::FIELDS, 0), 'city_count' => 0]);
        $admin = $this->webAdmin(['view-mmr', 'manage-mmr']);

        $this->actingAs($admin)
            ->get(route('admin.mmr.index'))
            ->assertOk()
            ->assertViewHas('nations', fn ($nations): bool => $nations->isEmpty())
            ->assertViewHas('evaluations', fn ($evaluations): bool => $evaluations->isEmpty());

        $this->actingAs($admin)
            ->post(route('admin.mmr.store'), ['city_count' => 12])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-message', 'Tier for 12 cities created.');

        $tier = MMRTier::query()->where('city_count', 12)->sole();
        $this->assertSame(0, $tier->money);

        $this->actingAs($admin)
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.store'), ['city_count' => 12])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors('city_count');

        $this->actingAs($admin)
            ->delete(route('admin.mmr.destroy'), ['tier_id' => $fallback->id])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-message', 'Invalid or protected tier.');

        $this->actingAs($admin)
            ->delete(route('admin.mmr.destroy'), ['tier_id' => $tier->id])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-message', 'Tier deleted.');

        $this->assertSame([0], MMRTier::query()->pluck('city_count')->all());

        $this->actingAs($this->webAdmin(['view-mmr']))
            ->post(route('admin.mmr.store'), ['city_count' => 14])
            ->assertForbidden();
    }

    public function test_mmr_weight_form_keeps_its_validation_and_messages(): void
    {
        $admin = $this->webAdmin(['manage-mmr']);
        $weights = ['money' => 40, 'steel' => 10, 'aluminum' => 10, 'munitions' => 10, 'gasoline' => 10, 'uranium' => 10, 'food' => 10];

        $this->actingAs($admin)
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.weights.update'), ['weights' => [...$weights, 'money' => 50]])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors(['weights' => 'Weights must add up to 100%. Current total: 110.00%.'])
            ->assertSessionHasInput('weights.money', 50);

        $this->actingAs($admin)
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.weights.update'), ['weights' => [...$weights, 'food' => 'lots']])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors(['weights.food' => 'Weight must be a non-negative number.']);

        $this->actingAs($admin)
            ->post(route('admin.mmr.weights.update'), ['weights' => $weights])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-message', 'Resource weightings updated.');

        $this->assertEquals($weights, SettingService::getMMRResourceWeights());
        $this->assertDatabaseHas('audit_logs', ['action' => 'mmr_resource_weights_updated']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function webAdmin(array $permissions): User
    {
        $admin = $this->createVerifiedAdmin(['nation_id' => fake()->unique()->numberBetween(930_000, 939_999)]);
        $this->attachDiscordAccount($admin);

        return $this->grantPermissions($admin, $permissions);
    }
}
