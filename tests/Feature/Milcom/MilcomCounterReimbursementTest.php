<?php

namespace Tests\Feature\Milcom;

use App\Domain\Milcom\Enums\AssignmentStatus;
use App\Domain\Milcom\Enums\OperationStatus;
use App\Domain\Milcom\Enums\OperationType;
use App\Events\AllianceExpenseOccurred;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\MilcomCounterReimbursement;
use App\Models\MilcomEvent;
use App\Models\MilcomIncident;
use App\Models\MilcomOperation;
use App\Models\Nation;
use App\Models\TradePrice;
use App\Models\User;
use App\Models\War;
use App\Services\Milcom\CounterLossService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Milcom\Concerns\BuildsCounterReimbursementFixtures;
use Tests\TestCase;

class MilcomCounterReimbursementTest extends TestCase
{
    use BuildsCounterReimbursementFixtures;
    use RefreshDatabase;

    private User $paymaster;

    private Nation $aggressor;

    private Nation $member;

    private Account $account;

    private MilcomOperation $counter;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('milcom.v2_enabled', true);
        Cache::flush();
        Cache::forever('alliances:membership:ids', [777]);
        Event::fake([AllianceExpenseOccurred::class]);
        Http::preventStrayRequests();

        $this->paymaster = $this->createPaymaster();
        $this->aggressor = $this->createAggressor();
        $this->member = $this->createMember();
        $this->account = $this->createBankAccount($this->member);
        $this->counter = $this->createCounter($this->aggressor);
        $this->createIncomingWar(1001, $this->aggressor, $this->member);
    }

    public function test_losses_are_calculated_for_both_sides_of_the_war(): void
    {
        $this->createTradePrice(steel: 2000, aluminum: 1000);
        $attacker = $this->createMember();
        $this->createWar(1002, $attacker, $this->aggressor, [
            'att_soldiers_lost' => 10,
            'att_tanks_lost' => 2,
            'att_aircraft_lost' => 3,
            'att_ships_lost' => 1,
            'att_gas_used' => 5,
            'att_mun_used' => 6,
            'att_steel_used' => 7,
            'att_alum_used' => 8,
            'def_infra_destroyed_value' => 2500,
            'att_infra_destroyed_value' => 9999,
            'def_soldiers_lost' => 9999,
        ]);

        $participants = $this->losses()['participants'];

        $this->assertSame(50.0, $participants[$this->member->id]['outstanding_unit_loss_cost']);
        $this->assertSame(1000.0, $participants[$this->member->id]['outstanding_infra_loss_cost']);
        $this->assertSame(20.0, $participants[$this->member->id]['outstanding_resources']['gasoline']);

        $expectedUnits = (10 * 5) + (2 * (60 + 0.5 * 2000)) + (3 * (4000 + 10 * 1000)) + (50000 + 30 * 2000);
        $this->assertSame((float) $expectedUnits, $participants[$attacker->id]['unit_loss_cost']);
        $this->assertSame(2500.0, $participants[$attacker->id]['infra_loss_cost']);
        $this->assertSame(
            ['gasoline' => 5.0, 'munitions' => 6.0, 'steel' => 7.0, 'aluminum' => 8.0],
            $participants[$attacker->id]['outstanding_resources'],
        );
    }

    public function test_only_member_wars_inside_the_counter_window_count(): void
    {
        $incident = $this->createIncomingWar(1003, $this->aggressor, $this->createMember(), ['date' => now()->subHour()]);
        MilcomIncident::query()->create([
            'war_id' => $incident->id,
            'attacked_nation_id' => $incident->def_id,
            'aggressor_nation_id' => $this->aggressor->id,
            'status' => 'countering',
            'detected_at' => now(),
            'objective_id' => $this->counter->objectives()->value('id'),
        ]);
        $this->createIncomingWar(1004, $this->aggressor, $this->createMember(), ['date' => now()->subDay()]);
        $this->createIncomingWar(1005, $this->aggressor, $this->createMember(), ['def_alliance_position' => 'APPLICANT']);
        $this->createIncomingWar(1006, $this->aggressor, $this->createAggressor());
        $this->createIncomingWar(1007, $this->createAggressor(), $this->createMember());

        $this->closeCounter($this->counter);
        $this->createIncomingWar(1008, $this->aggressor, $this->createMember(), ['date' => now()->addHour()]);

        $this->assertEqualsCanonicalizing([1001, 1003], $this->losses()['wars']->pluck('war_id')->all());
    }

    public function test_assigned_members_without_a_war_are_listed_with_no_losses(): void
    {
        $assigned = $this->createMember();
        $released = $this->createMember();
        $this->assignMember($this->counter, $assigned, AssignmentStatus::Dispatched);
        $this->assignMember($this->counter, $released, AssignmentStatus::Released);

        $participants = $this->losses()['participants'];

        $this->assertSame(0.0, $participants[$assigned->id]['total_cost']);
        $this->assertFalse($participants->has($released->id));
    }

    public function test_a_payment_credits_the_account_and_leaves_a_full_record(): void
    {
        $this->pay(['gasoline' => 20, 'unit_loss_cost' => 50, 'infra_loss_cost' => 1000, 'note' => 'Good fight'])
            ->assertRedirect(route('admin.milcom.counters.reimbursements.show', $this->counter))
            ->assertSessionHas('alert-type', 'success');

        $this->account->refresh();
        $this->assertSame(1050.0, (float) $this->account->money);
        $this->assertSame(20.0, (float) $this->account->gasoline);

        $payment = MilcomCounterReimbursement::query()->with(['wars', 'manualTransaction'])->sole();
        $this->assertSame($this->paymaster->id, (int) $payment->reimbursed_by);
        $this->assertSame([1001], $payment->wars->pluck('war_id')->all());
        $this->assertSame(1050.0, (float) $payment->manualTransaction->money);
        $this->assertSame($payment->id, $payment->manualTransaction->meta['milcom_counter_reimbursement_id']);
        $this->assertSame(1, MilcomEvent::query()->where('event_type', 'counter.reimbursement_paid')->count());
        $this->assertSame(
            ['counter_reimbursement_paid', 'counter_reimbursement_recorded'],
            AuditLog::query()->where('action', 'like', 'counter_reimbursement%')->orderBy('action')->pluck('action')->all(),
        );
        Event::assertDispatchedTimes(AllianceExpenseOccurred::class, 1);
        Event::assertDispatched(AllianceExpenseOccurred::class, fn (AllianceExpenseOccurred $event): bool => $event->payload['category'] === 'counter_reimbursement'
            && $event->payload['money'] === 1050.0
            && $event->payload['gasoline'] === 20.0
            && $event->payload['source_id'] === $payment->id);
    }

    public function test_partial_payments_add_up_and_cannot_pass_the_remaining_amount(): void
    {
        $this->pay(['infra_loss_cost' => 600, 'gasoline' => 15])->assertSessionHas('alert-type', 'success');
        $this->pay(['infra_loss_cost' => 400.01, 'gasoline' => 5.01])
            ->assertSessionHasErrors(['infra_loss_cost', 'gasoline']);
        $this->assertSame(600.0, (float) $this->account->fresh()->money);

        $this->pay(['infra_loss_cost' => 400, 'gasoline' => 5])->assertSessionHas('alert-type', 'success');

        $this->assertSame(1000.0, (float) $this->account->fresh()->money);
        $this->assertSame([1, 2], MilcomCounterReimbursement::query()->orderBy('id')->pluck('payment_number')->all());
        $member = $this->losses()['participants'][$this->member->id];
        $this->assertSame(0.0, $member['outstanding_infra_loss_cost']);
        $this->assertSame(0.0, $member['outstanding_resources']['gasoline']);
        $this->assertSame(50.0, $member['outstanding_cost']);
    }

    public function test_losses_that_grow_after_a_payment_can_be_topped_up(): void
    {
        $this->pay(['infra_loss_cost' => 1000])->assertSessionHas('alert-type', 'success');
        $this->pay(['infra_loss_cost' => 1])->assertSessionHasErrors('infra_loss_cost');

        War::query()->whereKey(1001)->update(['att_infra_destroyed_value' => 1500]);

        $this->pay(['infra_loss_cost' => 500])->assertSessionHas('alert-type', 'success');
        $this->assertSame(1500.0, (float) $this->account->fresh()->money);
    }

    public function test_resubmitting_the_same_payment_pays_once(): void
    {
        $payload = $this->paymentPayload($this->member, $this->account, ['infra_loss_cost' => 1000]);

        $this->submit($payload)->assertSessionHas('alert-type', 'success');
        $this->submit($payload)->assertSessionHas('alert-type', 'info')->assertSessionHasNoErrors();

        $this->assertDatabaseCount('milcom_counter_reimbursements', 1);
        $this->assertSame(1000.0, (float) $this->account->fresh()->money);
        Event::assertDispatchedTimes(AllianceExpenseOccurred::class, 1);
    }

    public function test_a_market_price_rise_does_not_reopen_paid_unit_losses(): void
    {
        $this->createTradePrice(steel: 2000, aluminum: 1000);
        War::query()->whereKey(1001)->update(['def_soldiers_lost' => 0, 'def_tanks_lost' => 10]);
        $this->pay(['unit_loss_cost' => 10600])->assertSessionHas('alert-type', 'success');

        TradePrice::query()->update(['steel' => 6000]);

        $this->assertSame(0.0, $this->losses()['participants'][$this->member->id]['outstanding_unit_loss_cost']);
        $this->pay(['unit_loss_cost' => 1])->assertSessionHasErrors('unit_loss_cost');

        War::query()->whereKey(1001)->update(['def_tanks_lost' => 11]);
        $this->assertSame(1060.0, $this->losses()['participants'][$this->member->id]['outstanding_unit_loss_cost']);
    }

    #[DataProvider('endedStatuses')]
    public function test_ended_counters_can_still_be_paid(OperationStatus $status): void
    {
        $this->closeCounter($this->counter, $status);

        $this->actingAs($this->paymaster)
            ->get(route('admin.milcom.archive.show', $this->counter))
            ->assertOk()
            ->assertSee(route('admin.milcom.counters.reimbursements.show', $this->counter));
        $this->get(route('admin.milcom.counters.reimbursements.show', $this->counter))
            ->assertOk()
            ->assertSee('Pay reimbursement');
        $this->pay(['infra_loss_cost' => 1000])->assertSessionHas('alert-type', 'success');

        $this->assertSame(1000.0, (float) $this->account->fresh()->money);
    }

    /** @return array<string, array{OperationStatus}> */
    public static function endedStatuses(): array
    {
        return [
            'completed' => [OperationStatus::Completed],
            'archived' => [OperationStatus::Archived],
        ];
    }

    public function test_a_war_paid_under_one_counter_cannot_be_paid_under_another(): void
    {
        $other = $this->createCounter($this->aggressor);
        $this->assertSame(1, $this->losses($other)['summary']['war_count']);

        $this->pay(['infra_loss_cost' => 100])->assertSessionHas('alert-type', 'success');

        $losses = $this->losses($other);
        $this->assertSame(0, $losses['summary']['war_count']);
        $this->assertSame(1, $losses['summary']['claimed_elsewhere_count']);
        $this->submit($this->paymentPayload($this->member, $this->account, ['infra_loss_cost' => 100]), $other)
            ->assertSessionHasErrors('nation_id');

        $this->expectException(UniqueConstraintViolationException::class);
        MilcomCounterReimbursement::query()->sole()->wars()->create(['operation_id' => $other->id, 'war_id' => 1001]);
    }

    public function test_paying_requires_both_permissions(): void
    {
        foreach ([['manage-war-room'], ['manage-accounts']] as $permissions) {
            $this->paymaster = $this->grantPermissions(
                $this->createVerifiedAdmin(),
                $permissions,
            );
            $this->attachDiscordAccount($this->paymaster);
            $this->pay(['infra_loss_cost' => 100])->assertForbidden();
        }

        $this->assertDatabaseCount('milcom_counter_reimbursements', 0);
        $this->actingAs($this->paymaster)
            ->get(route('admin.milcom.counters.reimbursements.show', $this->counter))
            ->assertForbidden();
    }

    public function test_staff_without_account_access_can_view_but_not_submit(): void
    {
        $this->actingAs($this->createPaymaster(['manage-war-room']))
            ->get(route('admin.milcom.counters.reimbursements.show', $this->counter))
            ->assertOk()
            ->assertSee($this->member->nation_name)
            ->assertSee('Paying members also needs the manage-accounts permission');
    }

    public function test_staff_cannot_pay_their_own_nation(): void
    {
        $this->paymaster->forceFill(['nation_id' => $this->member->id])->save();
        $this->paymaster->refresh();

        $this->pay(['infra_loss_cost' => 100])->assertForbidden();

        $this->assertDatabaseCount('milcom_counter_reimbursements', 0);
        $this->assertSame(0.0, (float) $this->account->fresh()->money);
    }

    public function test_invalid_payments_are_rejected_without_moving_money(): void
    {
        $outsider = $this->createMember();
        $outsiderAccount = $this->createBankAccount($outsider);

        $this->pay([])->assertSessionHasErrors('unit_loss_cost');
        $this->pay(['infra_loss_cost' => -5])->assertSessionHasErrors('infra_loss_cost');
        $this->pay(['infra_loss_cost' => 5, 'idempotency_key' => 'nope'])->assertSessionHasErrors('idempotency_key');
        $this->pay(['infra_loss_cost' => 5, 'account_id' => $outsiderAccount->id])->assertSessionHasErrors('account_id');
        $this->submit($this->paymentPayload($outsider, $outsiderAccount, ['infra_loss_cost' => 5]))
            ->assertSessionHasErrors('nation_id');

        $this->assertDatabaseCount('milcom_counter_reimbursements', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_counters_that_were_never_approved_cannot_be_paid(): void
    {
        $this->counter->update(['approved_at' => null, 'status' => OperationStatus::Review]);

        $this->pay(['infra_loss_cost' => 100])->assertSessionHasErrors('operation');
        $this->get(route('admin.milcom.counters.reimbursements.show', $this->counter))
            ->assertOk()
            ->assertSee('Payments open once');
    }

    public function test_counters_held_by_federation_cannot_be_paid(): void
    {
        $this->counter->update(['federation_action_required' => true]);

        $this->pay(['infra_loss_cost' => 100])->assertSessionHasErrors('operation');
        $this->assertDatabaseCount('milcom_counter_reimbursements', 0);
    }

    public function test_plans_have_no_reimbursements(): void
    {
        $plan = $this->createMilcomOperation(['type' => OperationType::Plan, 'approved_at' => now()]);

        $this->actingAs($this->paymaster)
            ->get(route('admin.milcom.counters.reimbursements.show', $plan))
            ->assertNotFound();
        $this->submit($this->paymentPayload($this->member, $this->account, ['infra_loss_cost' => 1]), $plan)
            ->assertNotFound();
    }

    public function test_the_counter_queue_links_to_reimbursements(): void
    {
        MilcomIncident::query()->create([
            'war_id' => 1001,
            'attacked_nation_id' => $this->member->id,
            'aggressor_nation_id' => $this->aggressor->id,
            'status' => 'countering',
            'detected_at' => now(),
            'objective_id' => $this->counter->objectives()->value('id'),
        ]);

        $this->actingAs($this->paymaster)
            ->get(route('admin.milcom.counters'))
            ->assertOk()
            ->assertSee(route('admin.milcom.counters.reimbursements.show', $this->counter));
    }

    private function pay(array $overrides): TestResponse
    {
        return $this->submit($this->paymentPayload($this->member, $this->account, $overrides));
    }

    private function submit(array $payload, ?MilcomOperation $counter = null): TestResponse
    {
        return $this->actingAs($this->paymaster)
            ->post(route('admin.milcom.counters.reimbursements.store', $counter ?? $this->counter), $payload);
    }

    /** @return array<string, mixed> */
    private function losses(?MilcomOperation $counter = null): array
    {
        return app(CounterLossService::class)->forOperation(($counter ?? $this->counter)->fresh());
    }
}
