<?php

namespace Tests\Feature\GrantRepayments;

use App\Enums\DepartureDetection;
use App\Exceptions\PWEntityDoesNotExist;
use App\GraphQL\Models\Nation as GraphQlNation;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\DiscordQueue;
use App\Models\GrantRepayment;
use App\Models\Offshore;
use App\Services\AllianceDepartureService;
use App\Services\AllianceMembershipService;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\GrantRepayments\MissedDepartureReconciler;
use App\Services\RuntimeCapabilities;
use App\Services\SettingService;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\ConfiguresDiscordQueueV2;

class ReconcileMissedDeparturesTest extends GrantRepaymentTestCase
{
    use ConfiguresDiscordQueueV2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureDiscordQueueV2();
        SettingService::setDiscordAllianceDepartureEnabled(true);
        SettingService::setDiscordAllianceDepartureChannelId('123456789012345678');
        $this->requireRepayment();
    }

    public function test_a_missed_departure_gets_the_full_departure_treatment_once(): void
    {
        $nation = $this->formerMember();
        $user = $this->createVerifiedAdmin(['nation_id' => $nation->id]);
        $this->cityGrant($nation, now()->addDays(20));
        $this->gameReports($nation->id, null);

        $this->artisan('members:reconcile-departures')->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('members:reconcile-departures')->assertSuccessful();

        $this->assertSame(DepartureDetection::ScheduledCheck, GrantRepayment::query()->sole()->detected_by);
        $this->assertTrue((bool) Account::query()->where('nation_id', $nation->id)->sole()->frozen);
        $this->assertTrue((bool) $user->fresh()->disabled);

        $alert = DiscordQueue::query()->where('action', 'ALLIANCE_DEPARTURE')->sole();
        $this->assertSame('scheduled_check', $alert->payload['detected_by']);
        $this->assertNull($alert->payload['previous_alliance']);
        $this->assertCount(1, $alert->payload['debts']['grants']);
    }

    public function test_a_nation_the_game_still_shows_as_a_member_is_left_alone(): void
    {
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));
        $this->gameReports($nation->id, self::ALLIANCE_ID);

        $this->artisan('members:reconcile-departures')->assertSuccessful();

        $this->assertSame(0, GrantRepayment::query()->count());
        $this->assertFalse((bool) Account::query()->where('nation_id', $nation->id)->sole()->frozen);
        $this->assertSame(self::ALLIANCE_ID, $nation->fresh()->alliance_id);
    }

    public function test_a_deleted_nation_is_flagged(): void
    {
        $nation = $this->member();
        $this->cityGrant($nation, now()->addDays(20));
        $nation->delete();
        $this->gameThrows(new PWEntityDoesNotExist);

        $this->artisan('members:reconcile-departures')->assertSuccessful();

        $this->assertSame($nation->id, GrantRepayment::query()->sole()->nation_id);
    }

    public function test_an_api_failure_changes_nothing_and_is_retried(): void
    {
        $nation = $this->formerMember();
        $this->cityGrant($nation, now()->addDays(20));
        $this->gameThrows(new RuntimeException('Timed out'));

        $this->artisan('members:reconcile-departures')->assertFailed();

        $this->assertSame(0, GrantRepayment::query()->count());
        $this->assertFalse((bool) Account::query()->where('nation_id', $nation->id)->sole()->frozen);

        $this->gameReports($nation->id, null);
        $this->artisan('members:reconcile-departures')->assertSuccessful();

        $this->assertSame(1, GrantRepayment::query()->count());
    }

    #[DataProvider('ignoredNations')]
    public function test_nations_without_a_missed_departure_are_never_looked_up(string $case): void
    {
        match ($case) {
            'member' => $this->cityGrant($this->member(), now()->addDays(20)),
            'window passed' => $this->cityGrant($this->formerMember(), now()->subMinute()),
            'no date' => $this->cityGrant($this->formerMember(), null),
            'disabled offshore' => $this->grantInDisabledOffshore(),
        };
        $this->gameThrows(new RuntimeException('The game must not be asked about this nation.'));

        $this->artisan('members:reconcile-departures')->assertSuccessful();

        $this->assertSame(0, GrantRepayment::query()->count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ignoredNations(): array
    {
        return [
            'member' => ['member'],
            'window passed' => ['window passed'],
            'no date' => ['no date'],
            'disabled offshore' => ['disabled offshore'],
        ];
    }

    private function grantInDisabledOffshore(): void
    {
        Alliance::factory()->create(['id' => 888]);
        Offshore::query()->create(['name' => 'Vault', 'alliance_id' => 888, 'enabled' => false, 'priority' => 1]);
        $this->cityGrant($this->member(['alliance_id' => 888]), now()->addDays(20));
    }

    private function gameReports(int $nationId, ?int $allianceId): void
    {
        $nation = new GraphQlNation;
        $nation->buildWithJSON((object) ['id' => $nationId, 'alliance_id' => $allianceId]);

        $this->fakeReconciler(fn (): GraphQlNation => $nation);
    }

    private function gameThrows(\Throwable $exception): void
    {
        $this->fakeReconciler(fn () => throw $exception);
    }

    private function fakeReconciler(\Closure $fetch): void
    {
        $this->app->instance(MissedDepartureReconciler::class, new class(app(GrantStayPolicy::class), app(AllianceMembershipService::class), app(AllianceDepartureService::class), app(RuntimeCapabilities::class), $fetch) extends MissedDepartureReconciler
        {
            public function __construct(
                GrantStayPolicy $stayPolicy,
                AllianceMembershipService $membershipService,
                AllianceDepartureService $departureService,
                RuntimeCapabilities $runtimeCapabilities,
                private readonly \Closure $fetch,
            ) {
                parent::__construct($stayPolicy, $membershipService, $departureService, $runtimeCapabilities);
            }

            protected function fetchNation(int $nationId): GraphQlNation
            {
                return ($this->fetch)($nationId);
            }
        });
    }
}
