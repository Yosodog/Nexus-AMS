<?php

namespace Tests\Feature\GrantRepayments;

use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\GrantRepayments\GrantRepaymentRecorder;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\GrantService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Notification;

class GrantStayPolicyTest extends GrantRepaymentTestCase
{
    public function test_the_rule_is_off_until_staff_turn_it_on(): void
    {
        $policy = app(GrantStayPolicy::class);

        $this->assertSame([], $policy->requiredPrograms());
        $this->assertNull($policy->stayUntil(GrantRepaymentProgram::Grant, now()));
        $this->assertNull($policy->noticeDays(GrantRepaymentProgram::CityGrant));
    }

    public function test_an_approved_grant_keeps_the_date_it_was_paid_under_when_the_days_change(): void
    {
        Notification::fake();
        SettingService::setGrantApprovalsEnabled(true);
        $this->app->instance(
            AuthoritativeNationMembershipService::class,
            $this->createStub(AuthoritativeNationMembershipService::class),
        );
        $this->requireRepayment(30, GrantRepaymentProgram::Grant);
        $application = $this->grant($this->member(), null, [
            'status' => 'pending',
            'pending_key' => 1,
            'approved_at' => null,
        ]);
        $this->actingAs($this->staff(['manage-grants']));

        GrantService::approveGrant($application);
        $this->requireRepayment(90, GrantRepaymentProgram::Grant);

        $this->assertSame('2027-01-28 12:00:00', $application->fresh()->stay_until->toDateTimeString());
    }

    public function test_covering_existing_grants_skips_former_members_expired_windows_and_dated_grants(): void
    {
        $member = $this->member();
        $recent = $this->cityGrant($member, null);
        $old = $this->cityGrant($member, null, ['approved_at' => now()->subDays(31)]);
        $dated = $this->cityGrant($member, now()->addDays(3));
        $former = $this->cityGrant($this->formerMember(), null);
        $pending = $this->cityGrant($member, null, ['status' => 'pending', 'approved_at' => null]);

        $covered = app(GrantStayPolicy::class)->update(GrantRepaymentProgram::CityGrant, true, 30, coverExisting: true);

        $this->assertSame(1, $covered);
        $this->assertSame('2027-01-18 12:00:00', $recent->fresh()->stay_until->toDateTimeString());
        $this->assertNull($old->fresh()->stay_until);
        $this->assertSame('2027-01-01 12:00:00', $dated->fresh()->stay_until->toDateTimeString());
        $this->assertNull($former->fresh()->stay_until);
        $this->assertNull($pending->fresh()->stay_until);
    }

    public function test_existing_grants_are_left_alone_unless_staff_ask_for_them(): void
    {
        $recent = $this->cityGrant($this->member(), null);

        app(GrantStayPolicy::class)->update(GrantRepaymentProgram::CityGrant, true, 30, coverExisting: false);

        $this->assertNull($recent->fresh()->stay_until);
    }

    public function test_commitments_list_only_live_windows_of_programs_that_are_on(): void
    {
        $this->requireRepayment(30, GrantRepaymentProgram::CityGrant);
        $member = $this->member();
        $this->cityGrant($member, now()->addDays(20), ['city_number' => 22]);
        $this->cityGrant($member, now()->addDays(2));
        $this->cityGrant($member, now()->subMinute());
        $this->grant($member, now()->addDays(20));
        $this->cityGrant($this->member(), now()->addDays(20));

        $commitments = app(GrantStayPolicy::class)->commitmentsFor($member);

        $this->assertSame(['City #21 grant', 'City #22 grant'], $commitments->pluck('label')->all());
        $this->assertSame(['money' => 150_000_000], $commitments->first()->amounts);
    }

    public function test_a_grant_that_was_already_paid_back_is_not_listed_after_rejoining(): void
    {
        $this->requireRepayment();
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));
        app(GrantRepaymentRecorder::class)
            ->flagDeparture($nation, DepartureDetection::AllianceChange)
            ->first()
            ->update(['status' => GrantRepaymentStatus::Paid]);
        $nation->update(['alliance_id' => self::ALLIANCE_ID]);

        $this->assertCount(0, app(GrantStayPolicy::class)->commitmentsFor($nation));
    }
}
