<?php

namespace Tests\Feature\GrantRepayments;

use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use App\Enums\LoanStatus;
use App\Events\NationAllianceChanged;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\DiscordQueue;
use App\Models\GrantRepayment;
use App\Models\Nation;
use App\Services\GrantRepayments\GrantRepaymentRecorder;
use App\Services\SettingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Concerns\ConfiguresDiscordQueueV2;

class AllianceDepartureTest extends GrantRepaymentTestCase
{
    use ConfiguresDiscordQueueV2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDiscordQueueV2();
        SettingService::setDiscordAllianceDepartureEnabled(true);
        SettingService::setDiscordAllianceDepartureChannelId('123456789012345678');
        Alliance::factory()->create(['id' => self::ALLIANCE_ID, 'name' => 'Home']);
    }

    public function test_leaving_flags_live_grants_and_lists_them_with_loans_in_the_alert(): void
    {
        $this->requireRepayment();
        $nation = $this->formerMember();
        $this->grant($nation, now()->addDays(25));
        $this->cityGrant($nation, now()->addDays(20));
        $this->cityGrant($nation, now()->subDay(), ['city_number' => 20]);
        $loan = $this->loan($nation, LoanStatus::Missed);
        $this->loan($nation, LoanStatus::Paid);

        $this->leave($nation);

        $this->assertSame(
            ['Warchest', 'City #21 grant'],
            GrantRepayment::query()->orderBy('id')->pluck('label')->all(),
        );

        $payload = $this->departureAlert()->payload;
        $this->assertSame('alliance_change', $payload['detected_by']);
        $this->assertSame(['City #21 grant', 'Warchest'], array_column($payload['debts']['grants'], 'label'));
        $this->assertEquals(['money' => 155_000_000, 'steel' => 1_000], $payload['debts']['grant_total']);
        $this->assertEquals([['id' => $loan->id, 'balance' => 752_500, 'status' => 'missed']], $payload['debts']['loans']);
        $this->assertSame(route('admin.grants.repayments'), $payload['debts']['review_url']);
        $this->assertTrue(Account::query()->where('nation_id', $nation->id)->get()->every(fn ($account) => (bool) $account->frozen));
    }

    public function test_grants_are_flagged_even_when_the_discord_alert_is_off(): void
    {
        SettingService::setDiscordAllianceDepartureEnabled(false);
        $this->requireRepayment();
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));

        $this->leave($nation);

        $this->assertSame(1, GrantRepayment::query()->outstanding()->count());
        $this->assertSame(0, DiscordQueue::query()->where('action', 'ALLIANCE_DEPARTURE')->count());
    }

    public function test_nothing_is_flagged_while_the_rule_is_off_and_the_alert_leaves_grants_out(): void
    {
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));

        $this->leave($nation);

        $this->assertSame(0, GrantRepayment::query()->count());
        $this->assertNull($this->departureAlert()->payload['debts']['grants']);
        $this->assertSame([], $this->departureAlert()->payload['debts']['loans']);
    }

    public function test_only_the_program_that_requires_repayment_is_flagged(): void
    {
        $this->requireRepayment(30, GrantRepaymentProgram::Grant);
        $nation = $this->formerMember();
        $this->grant($nation, now()->addDays(20));
        $this->cityGrant($nation, now()->addDays(20));

        $this->leave($nation);

        $this->assertSame(['Warchest'], GrantRepayment::query()->pluck('label')->all());
    }

    public function test_a_stored_member_is_never_flagged(): void
    {
        $this->requireRepayment();
        $nation = $this->member();
        $this->cityGrant($nation, now()->addDays(20));

        $flags = app(GrantRepaymentRecorder::class)->flagDeparture($nation, DepartureDetection::AllianceChange);

        $this->assertCount(0, $flags);
        $this->assertSame(0, GrantRepayment::query()->count());
    }

    public function test_flagging_twice_keeps_one_live_flag_per_grant(): void
    {
        $this->requireRepayment();
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));
        $recorder = app(GrantRepaymentRecorder::class);

        $this->assertCount(1, $recorder->flagDeparture($nation, DepartureDetection::AllianceChange));
        $this->assertCount(0, $recorder->flagDeparture($nation, DepartureDetection::ScheduledCheck));

        $flag = GrantRepayment::query()->sole();
        $this->assertSame(GrantRepaymentStatus::Outstanding, $flag->status);

        $this->expectException(UniqueConstraintViolationException::class);
        $flag->replicate()->save();
    }

    private function leave(Nation $nation): void
    {
        event(new NationAllianceChanged($nation, self::ALLIANCE_ID, 'MEMBER', null, 'NOALLIANCE'));
    }

    private function departureAlert(): DiscordQueue
    {
        return DiscordQueue::query()->where('action', 'ALLIANCE_DEPARTURE')->sole();
    }
}
