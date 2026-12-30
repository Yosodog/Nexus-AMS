<?php

namespace Tests\Feature\GrantRepayments;

use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use App\Models\GrantRepayment;
use App\Models\Grants;
use App\Models\Nation;
use App\Services\GrantRepayments\GrantRepaymentRecorder;
use App\Services\GrantRepayments\GrantStayPolicy;
use Illuminate\Support\Collection;

class GrantRepaymentPagesTest extends GrantRepaymentTestCase
{
    public function test_staff_turn_the_rule_on_for_one_program_and_cover_existing_grants(): void
    {
        $this->cityGrant($this->member(), null);

        $this->actingAs($this->staff(['view-city-grants', 'manage-city-grants']))
            ->post(route('admin.grants.repayments.policy', GrantRepaymentProgram::CityGrant), [
                'repayment_required' => '1',
                'repayment_days' => '45',
                'cover_existing' => '1',
            ])
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHas('alert-message', 'City grants approved from now on must be paid back if the member leaves within 45 days. 1 existing grant now covered.');

        $policy = app(GrantStayPolicy::class);
        $this->assertSame([GrantRepaymentProgram::CityGrant], $policy->requiredPrograms());
        $this->assertSame(45, $policy->days(GrantRepaymentProgram::CityGrant));
    }

    public function test_the_rule_needs_the_matching_permission_and_a_sensible_number_of_days(): void
    {
        $staff = $this->staff(['view-city-grants', 'manage-city-grants']);

        $this->actingAs($staff)
            ->post(route('admin.grants.repayments.policy', GrantRepaymentProgram::Grant), [
                'repayment_required' => '1',
                'repayment_days' => '45',
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->from(route('admin.grants.city'))
            ->post(route('admin.grants.repayments.policy', GrantRepaymentProgram::CityGrant), [
                'repayment_required' => '1',
                'repayment_days' => '0',
            ])
            ->assertSessionHasErrorsIn('grantRepaymentPolicy', ['repayment_days']);

        $this->assertSame([], app(GrantStayPolicy::class)->requiredPrograms());
    }

    public function test_both_grant_pages_show_the_rule(): void
    {
        $this->requireRepayment(45, GrantRepaymentProgram::Grant);
        $staff = $this->staff(['view-grants', 'manage-grants', 'view-city-grants', 'manage-city-grants']);

        $this->actingAs($staff)->get(route('admin.grants'))
            ->assertOk()
            ->assertSee('Members who leave within 45 days of being paid are flagged to pay the grant back.');
        $this->actingAs($staff)->get(route('admin.grants.city'))
            ->assertOk()
            ->assertSee('Members keep their city grants no matter when they leave.');
    }

    public function test_the_dashboard_and_repayments_page_show_what_a_former_member_owes(): void
    {
        $nation = $this->flaggedNation();
        $loan = $this->loan($nation);
        $staff = $this->staff(['view-grants', 'manage-grants', 'view-city-grants', 'manage-city-grants', 'view-loans']);

        foreach (['admin.dashboard', 'admin.grants.repayments'] as $route) {
            $this->actingAs($staff)->get(route($route))
                ->assertOk()
                ->assertSee('Departed Leader')
                ->assertSee('City #21 grant')
                ->assertSee('Warchest')
                ->assertSee('$155,000,000')
                ->assertSee('1,000 steel')
                ->assertSee('Mark all paid')
                ->assertSee('Loan #'.$loan->id)
                ->assertSee('$752,500.00');
        }
    }

    public function test_a_former_member_with_only_a_loan_is_listed_but_current_borrowers_are_not(): void
    {
        $this->loan($this->formerMember(['leader_name' => 'Gone Borrower']));
        $this->loan($this->member(['leader_name' => 'Loyal Borrower']));

        $this->actingAs($this->staff(['view-loans']))->get(route('admin.grants.repayments'))
            ->assertOk()
            ->assertSee('Gone Borrower')
            ->assertDontSee('Loyal Borrower');
    }

    public function test_staff_only_see_the_programs_they_can_view(): void
    {
        $nation = $this->flaggedNation();
        $this->loan($nation);

        $this->actingAs($this->staff(['view-grants']))->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Warchest')
            ->assertDontSee('City #21 grant')
            ->assertDontSee('Active loan')
            ->assertDontSee('Mark paid');

        $this->actingAs($this->staff(['view-members']))->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Departed Leader');
        $this->actingAs($this->staff(['view-members']))->get(route('admin.grants.repayments'))->assertForbidden();
    }

    public function test_staff_resolve_one_grant_or_all_of_them(): void
    {
        $this->flaggedNation();
        [$grant, $cityGrant] = GrantRepayment::query()->orderBy('id')->get()->all();
        $staff = $this->staff(['manage-grants', 'manage-city-grants']);

        $this->resolve($staff, [$grant->id], 'paid')->assertSessionHas('alert-type', 'success');

        $this->assertSame(GrantRepaymentStatus::Paid, $grant->fresh()->status);
        $this->assertSame($staff->id, $grant->fresh()->resolved_by_user_id);
        $this->assertNotNull($grant->fresh()->resolved_at);
        $this->assertSame(GrantRepaymentStatus::Outstanding, $cityGrant->fresh()->status);

        $this->resolve($staff, [$grant->id, $cityGrant->id], 'not_required')->assertSessionHas('alert-type', 'error');
        $this->assertSame(GrantRepaymentStatus::Outstanding, $cityGrant->fresh()->status);

        $this->resolve($staff, [$cityGrant->id], 'not_required')->assertSessionHas('alert-type', 'success');
        $this->assertSame(0, GrantRepayment::query()->outstanding()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_repayment_paid']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_repayment_not_required']);
    }

    public function test_resolving_needs_the_permission_for_every_grant_and_a_real_decision(): void
    {
        $this->flaggedNation();
        $ids = GrantRepayment::query()->pluck('id')->all();

        $this->resolve($this->staff(['manage-grants']), $ids, 'paid')->assertForbidden();
        $this->resolve($this->staff(['view-grants', 'view-city-grants']), $ids, 'paid')->assertForbidden();
        $this->resolve($this->staff(['manage-grants', 'manage-city-grants']), $ids, 'outstanding')
            ->assertSessionHasErrors('resolution');

        $this->assertSame(2, GrantRepayment::query()->outstanding()->count());
    }

    public function test_staff_cannot_resolve_their_own_repayment(): void
    {
        $nation = $this->flaggedNation();
        $nation->update(['alliance_id' => self::ALLIANCE_ID, 'alliance_position' => 'OFFICER']);
        $staff = $this->staff(['manage-grants', 'manage-city-grants'], ['nation_id' => $nation->id]);

        $this->resolve($staff, GrantRepayment::query()->pluck('id')->all(), 'not_required')->assertForbidden();

        $this->assertSame(2, GrantRepayment::query()->outstanding()->count());
    }

    public function test_a_dropped_grant_can_be_flagged_again_only_when_the_member_had_come_back(): void
    {
        $returned = $this->flaggedNation();
        $stayedAway = $this->flaggedNation();
        $returned->update(['alliance_id' => self::ALLIANCE_ID]);
        $staff = $this->staff(['view-grants', 'manage-grants', 'manage-city-grants']);

        $this->actingAs($staff)->get(route('admin.grants.repayments'))->assertSee('Rejoined');
        $this->resolve($staff, GrantRepayment::query()->pluck('id')->all(), 'not_required');

        $returned->update(['alliance_id' => null]);

        $this->assertCount(2, $this->flag($returned));
        $this->assertCount(0, $this->flag($stayedAway));
    }

    public function test_the_member_dashboard_lists_grants_to_repay_and_when_they_clear(): void
    {
        $this->requireRepayment();
        $nation = $this->member();
        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);
        $this->attachDiscordAccount($user);
        $this->enableTwoFactor($user);

        $this->actingAs($user)->get(route('user.dashboard'))
            ->assertOk()
            ->assertDontSee('Grants to repay if you leave');

        $this->grant($nation, now()->addDays(25));
        $this->cityGrant($nation, now()->addDays(20));

        $this->actingAs($user)->get(route('user.dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'Grants to repay if you leave',
                '$155,000,000',
                'City #21 grant',
                'Yours to keep on Jan 18, 2027',
                'Warchest',
                'Yours to keep on Jan 23, 2027',
            ]);
    }

    public function test_applicants_see_the_rule_before_they_apply(): void
    {
        $nation = $this->member();
        $user = $this->createVerifiedUser(['nation_id' => $nation->id]);
        $this->attachDiscordAccount($user);
        $this->enableTwoFactor($user);
        $grant = Grants::query()->forceCreate([
            'name' => 'Warchest',
            'slug' => 'warchest',
            'description' => 'Starter resources',
            'money' => 1,
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->get(route('grants.show_grants', $grant))->assertOk()->assertDontSee('or pay it back');
        $this->requireRepayment(45);
        $this->actingAs($user)->get(route('grants.show_grants', $grant))->assertOk()->assertSee('Stay 45 days or pay it back');
    }

    private function flaggedNation(): Nation
    {
        $this->requireRepayment();
        $nation = $this->formerMember(['leader_name' => 'Departed Leader']);
        $this->grant($nation, now()->addDays(25));
        $this->cityGrant($nation, now()->addDays(20));
        $this->flag($nation);

        return $nation;
    }

    /**
     * @return Collection<int, GrantRepayment>
     */
    private function flag(Nation $nation): Collection
    {
        return app(GrantRepaymentRecorder::class)->flagDeparture($nation, DepartureDetection::AllianceChange);
    }

    /**
     * @param  list<int>  $ids
     */
    private function resolve($staff, array $ids, string $resolution)
    {
        return $this->actingAs($staff)->post(route('admin.grants.repayments.resolve'), [
            'repayment_ids' => $ids,
            'resolution' => $resolution,
        ]);
    }
}
