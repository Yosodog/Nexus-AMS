<?php

namespace Tests\Feature\War;

use App\Models\Account;
use App\Models\Alliance;
use App\Models\Nation;
use App\Models\War;
use App\Models\WarCounter;
use App\Models\WarCounterReimbursement;
use App\Services\War\CounterReimbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CounterReimbursementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_costing_snapshot_subtracts_earlier_reimbursements_from_member_losses(): void
    {
        $friendlyAlliance = Alliance::factory()->create();
        $enemyAlliance = Alliance::factory()->create();
        $member = Nation::factory()->create(['alliance_id' => $friendlyAlliance->id, 'alliance_position' => 'MEMBER']);
        $aggressor = Nation::factory()->create(['alliance_id' => $enemyAlliance->id, 'alliance_position' => 'MEMBER']);
        $account = new Account;
        $account->nation_id = $member->id;
        $account->name = 'Counter Reimbursement';
        $account->save();
        $counter = WarCounter::query()->create([
            'aggressor_nation_id' => $aggressor->id,
            'status' => 'active',
            'team_size' => 1,
            'war_declaration_type' => 'ordinary',
        ]);
        War::query()->create([
            'date' => now(),
            'reason' => 'Counter test',
            'war_type' => 'ORDINARY',
            'turns_left' => 10,
            'att_id' => $aggressor->id,
            'att_alliance_id' => $enemyAlliance->id,
            'att_alliance_position' => 'MEMBER',
            'def_id' => $member->id,
            'def_alliance_id' => $friendlyAlliance->id,
            'def_alliance_position' => 'MEMBER',
            'def_soldiers_lost' => 10,
            'att_infra_destroyed_value' => 1000,
        ]);
        WarCounterReimbursement::query()->create([
            'war_counter_id' => $counter->id,
            'nation_id' => $member->id,
            'account_id' => $account->id,
            'unit_loss_cost' => 20,
            'infra_loss_cost' => 400,
            'total_cost' => 420,
        ]);

        $snapshot = app(CounterReimbursementService::class)
            ->buildCostingSnapshot($counter, collect([$friendlyAlliance->id]));
        $participant = $snapshot['participants_by_nation']->get($member->id);

        $this->assertSame(50.0, $participant['unit_loss_cost']);
        $this->assertSame(1000.0, $participant['infra_loss_cost']);
        $this->assertSame(30.0, $participant['outstanding_unit_loss_cost']);
        $this->assertSame(600.0, $participant['outstanding_infra_loss_cost']);
        $this->assertSame(420.0, $snapshot['summary']['total_reimbursed']);
        $this->assertSame(1, $snapshot['summary']['active_war_count']);
    }
}
