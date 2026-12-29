<?php

namespace Tests\Feature\API\V1\Member;

use App\Enums\LoanStatus;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\Loan;
use App\Models\MemberInactivityException;
use App\Models\Nation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class DashboardApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    public function test_the_dashboard_returns_the_callers_summary_in_a_fixed_shape(): void
    {
        [$user, $nation] = $this->createMemberWithNation();
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = 'Main account';
        $account->save();
        Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 1000,
            'remaining_balance' => 900,
            'scheduled_weekly_payment' => 100,
            'past_due_amount' => 125,
            'accrued_interest_due' => 15,
            'interest_rate' => 2,
            'term_weeks' => 10,
            'status' => LoanStatus::Missed,
            'next_due_date' => now()->subDay(),
        ]);
        MemberInactivityException::factory()->create(['nation_id' => $nation->id]);

        $response = $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/me/dashboard')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'nation' => ['id', 'nation_name', 'leader_name', 'alliance' => ['id', 'name'], 'num_cities', 'score', 'flag', 'updated_at', 'last_synced_at'],
                'finance' => [
                    'direct_deposit_last_30_days',
                    'tax_last_30_days',
                    'lifetime_cash_grants',
                    'outstanding_loan_principal',
                    'payroll' => ['active', 'enrolled', 'grade', 'weekly_amount', 'daily_amount', 'paid_last_30_days'],
                ],
                'readiness' => ['status', 'score', 'resources_met', 'units_met', 'tier_city_count', 'snapshot_at', 'resources', 'units'],
                'attention' => ['count', 'items' => [['id', 'urgency', 'intent', 'label', 'title', 'description', 'action', 'url', 'external', 'updated_at']]],
                'inactivity_exceptions' => [['category', 'reason', 'starts_at', 'ends_at', 'timezone', 'paused_actions']],
            ]])
            ->assertJsonPath('data.nation.id', $nation->id)
            ->assertJsonPath('data.nation.alliance.id', $nation->alliance_id)
            ->assertJsonPath('data.finance.outstanding_loan_principal', 900)
            ->assertJsonPath('data.finance.lifetime_cash_grants', 0)
            ->assertJsonPath('data.finance.payroll.enrolled', false)
            ->assertJsonPath('data.readiness.status', 'awaiting_sync')
            ->assertJsonPath('data.readiness.resources_met', false)
            ->assertJsonPath('data.attention.items.0.id', 'overdue-loans')
            ->assertJsonPath('data.attention.items.0.intent', 'failure')
            ->assertJsonPath('data.inactivity_exceptions.0.reason', 'Approved leave temporarily pauses the selected inactivity automations.');

        $this->assertSame(
            ['nation', 'finance', 'readiness', 'attention', 'inactivity_exceptions'],
            array_keys($response->json('data')),
        );
        $this->assertSame($response->json('data.attention.count'), count($response->json('data.attention.items')));
        $this->assertStringNotContainsString('Verified by staff.', $response->getContent());
        $this->assertStringNotContainsString('icon', $response->getContent());
    }

    public function test_the_dashboard_matches_what_the_web_dashboard_is_given(): void
    {
        [$user, $nation] = $this->createMemberWithNation();

        $api = $this->withApiToken($user, ['profile:read'])->getJson('/api/v1/me/dashboard')->assertOk();

        $this->app['auth']->forgetGuards();
        $web = $this->flushHeaders()->actingAs($user, 'web')->get(route('user.dashboard'))->assertOk();

        $this->assertSame($web->viewData('attentionCount'), $api->json('data.attention.count'));
        $this->assertSame(
            array_column($web->viewData('attentionItems'), 'id'),
            array_column($api->json('data.attention.items'), 'id'),
        );
        $this->assertEquals($web->viewData('loanTotal'), $api->json('data.finance.outstanding_loan_principal'));
        $this->assertEquals($web->viewData('grantTotal'), $api->json('data.finance.lifetime_cash_grants'));
        $this->assertSame($nation->id, $web->viewData('nation')->id);
    }

    public function test_the_dashboard_needs_the_profile_scope(): void
    {
        [$user] = $this->createMemberWithNation();

        $this->withApiToken($user, ['accounts:read'])
            ->getJson('/api/v1/me/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'profile:read');
    }

    public function test_the_dashboard_is_only_ever_the_callers_own_nation(): void
    {
        [$user, $nation] = $this->createMemberWithNation();
        [, $otherNation] = $this->createMemberWithNation();

        $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/me/dashboard?nation_id='.$otherNation->id)
            ->assertOk()
            ->assertJsonPath('data.nation.id', $nation->id);
    }

    public function test_a_user_whose_nation_has_not_synced_gets_a_404(): void
    {
        $user = $this->createVerifiedUser();

        $this->withApiToken($user, ['profile:read'])
            ->getJson('/api/v1/me/dashboard')
            ->assertNotFound();
    }

    public function test_the_profile_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.profile.');
    }

    /**
     * @return array{User, Nation}
     */
    private function createMemberWithNation(): array
    {
        $nation = Nation::factory()->create(['alliance_id' => Alliance::factory()->create()->id]);

        return [$this->createVerifiedUser(['nation_id' => $nation->id]), $nation];
    }
}
