<?php

namespace App\Services\Milcom;

use App\Domain\Milcom\Enums\AssignmentStatus;
use App\Models\Account;
use App\Models\MilcomCounterReimbursement;
use App\Models\MilcomCounterReimbursementWar;
use App\Models\MilcomObjective;
use App\Models\MilcomOperation;
use App\Models\War;
use App\Services\AllianceMembershipService;
use App\Services\TradePriceService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Calculates what each member lost in a counter and how much of it is still unpaid.
 */
class CounterLossService
{
    /** @var list<string> */
    public const RESOURCES = ['gasoline', 'munitions', 'steel', 'aluminum'];

    private const SOLDIER_COST = 5.0;

    private const TANK_COST = 60.0;

    private const TANK_STEEL = 0.5;

    private const AIRCRAFT_COST = 4000.0;

    private const AIRCRAFT_ALUMINUM = 10.0;

    private const SHIP_COST = 50000.0;

    private const SHIP_STEEL = 30.0;

    public function __construct(
        private readonly AllianceMembershipService $membership,
        private readonly TradePriceService $tradePrices,
    ) {}

    /**
     * @return array{
     *     prices: array<string, float>,
     *     trade_price_as_of: string|null,
     *     wars: Collection<int, array<string, mixed>>,
     *     participants: Collection<int, array<string, mixed>>,
     *     summary: array<string, int|float>
     * }
     */
    public function forOperation(MilcomOperation $operation): array
    {
        $objectives = $operation->objectives()
            ->with('assignments.friendlyNation:id,nation_name,leader_name')
            ->get();
        ['prices' => $prices, 'as_of' => $priceDate] = $this->marketPrices();
        $payments = MilcomCounterReimbursement::query()
            ->where('operation_id', $operation->id)
            ->orderBy('id')
            ->get()
            ->groupBy('nation_id');
        $unitPrices = $payments->map(fn (Collection $rows): array => $this->unitPrices(
            $this->settledPrices($rows) ?? $prices
        ));

        $allWars = $objectives
            ->flatMap(fn (MilcomObjective $objective): Collection => $this->warsFor($objective, $operation))
            ->unique('id');
        $claimedElsewhere = MilcomCounterReimbursementWar::query()
            ->whereIn('war_id', $allWars->pluck('id'))
            ->where('operation_id', '!=', $operation->id)
            ->pluck('war_id');
        $targetIds = $objectives->pluck('target_nation_id')->map('intval')->all();
        $wars = $allWars
            ->whereNotIn('id', $claimedElsewhere)
            ->map(fn (War $war): ?array => $this->warRow(
                $war,
                in_array((int) $war->att_id, $targetIds, true),
                $prices,
                $unitPrices,
            ))
            ->filter()
            ->sortByDesc('date')
            ->values();

        $nations = $objectives
            ->flatMap->assignments
            ->whereIn('status', [
                AssignmentStatus::Approved,
                AssignmentStatus::Dispatched,
                AssignmentStatus::Engaged,
                AssignmentStatus::Completed,
            ])
            ->pluck('friendlyNation')
            ->filter()
            ->concat($wars->pluck('nation'))
            ->keyBy('id');
        $accounts = Account::query()
            ->whereIn('nation_id', $nations->keys())
            ->orderBy('name')
            ->get(['id', 'nation_id', 'name', 'frozen'])
            ->groupBy('nation_id');
        $warsByNation = $wars->groupBy('nation_id');
        $participants = $nations
            ->map(fn ($nation, int $nationId): array => [
                'nation_id' => $nationId,
                'nation' => $nation,
                ...$this->balance(
                    $warsByNation->get($nationId, collect()),
                    $payments->get($nationId, collect()),
                ),
                'unit_prices' => $unitPrices->get($nationId) ?? $this->unitPrices($prices),
                'accounts' => $accounts->get($nationId, collect()),
            ])
            ->sortByDesc('total_cost');

        return [
            'prices' => $prices,
            'trade_price_as_of' => $priceDate,
            'wars' => $wars,
            'participants' => $participants,
            'summary' => [
                'war_count' => $wars->count(),
                'active_war_count' => $wars->where('is_active', true)->count(),
                'claimed_elsewhere_count' => $claimedElsewhere->count(),
                'total_cost' => round((float) $participants->sum('total_cost'), 2),
                'reimbursed_total' => round((float) $payments->flatten(1)->sum('total_cost'), 2),
                'outstanding_total' => round((float) $participants->sum('outstanding_cost'), 2),
            ],
        ];
    }

    /**
     * Wars between the counter's target and our members, from the attack that opened
     * the counter until the counter closed. Later wars belong to the next counter.
     *
     * @return Collection<int, War>
     */
    private function warsFor(MilcomObjective $objective, MilcomOperation $operation): Collection
    {
        $allianceIds = $this->membership->getAllianceIds()
            ->map(fn (int|string $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        if ($allianceIds === []) {
            return collect();
        }

        $openedAt = $objective->created_at ?? $operation->created_at;
        $firstWarAt = War::query()
            ->whereIn('id', $objective->incidents()->select('war_id'))
            ->min('date');

        if ($firstWarAt !== null && Carbon::parse($firstWarAt)->lessThan($openedAt)) {
            $openedAt = Carbon::parse($firstWarAt);
        }

        $closedAt = $this->closedAt($objective, $operation);
        $targetId = (int) $objective->target_nation_id;

        return War::query()
            ->with(['attacker:id,nation_name,leader_name', 'defender:id,nation_name,leader_name'])
            ->where('date', '>=', $openedAt)
            ->when($closedAt !== null, fn (Builder $query) => $query->where('date', '<=', $closedAt))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $incoming) => $incoming
                    ->where('att_id', $targetId)
                    ->whereIn('def_alliance_id', $allianceIds)
                    ->where(fn (Builder $position) => $position
                        ->whereNull('def_alliance_position')
                        ->orWhere('def_alliance_position', '!=', 'APPLICANT')))
                ->orWhere(fn (Builder $outgoing) => $outgoing
                    ->where('def_id', $targetId)
                    ->whereIn('att_alliance_id', $allianceIds)
                    ->where(fn (Builder $position) => $position
                        ->whereNull('att_alliance_position')
                        ->orWhere('att_alliance_position', '!=', 'APPLICANT'))))
            ->get();
    }

    private function closedAt(MilcomObjective $objective, MilcomOperation $operation): ?CarbonInterface
    {
        if (! $objective->status->isOpen()) {
            return $objective->completed_at
                ?? $objective->cancelled_at
                ?? $objective->expired_at
                ?? $operation->completed_at;
        }

        return $operation->status->isTerminal()
            ? ($operation->completed_at ?? $operation->archived_at)
            : null;
    }

    /**
     * @param  array<string, float>  $prices
     * @param  Collection<int, array<string, float>>  $unitPrices
     * @return array<string, mixed>|null
     */
    private function warRow(War $war, bool $targetAttacked, array $prices, Collection $unitPrices): ?array
    {
        $side = $targetAttacked ? 'def' : 'att';
        $enemySide = $targetAttacked ? 'att' : 'def';
        $nation = $targetAttacked ? $war->defender : $war->attacker;

        if ($nation === null) {
            return null;
        }

        $resources = [
            'gasoline' => (float) $war->{"{$side}_gas_used"},
            'munitions' => (float) $war->{"{$side}_mun_used"},
            'steel' => (float) $war->{"{$side}_steel_used"},
            'aluminum' => (float) $war->{"{$side}_alum_used"},
        ];
        $units = [
            'soldiers' => (int) $war->{"{$side}_soldiers_lost"},
            'tanks' => (int) $war->{"{$side}_tanks_lost"},
            'aircraft' => (int) $war->{"{$side}_aircraft_lost"},
            'ships' => (int) $war->{"{$side}_ships_lost"},
        ];

        return [
            'war_id' => (int) $war->id,
            'date' => $war->date !== null ? Carbon::parse($war->date) : null,
            'is_active' => $war->end_date === null && (int) $war->turns_left > 0,
            'nation_id' => (int) $nation->id,
            'nation' => $nation,
            'role' => $targetAttacked ? 'defender' : 'attacker',
            'resources' => $resources,
            'resources_cost' => $this->valueOf($resources, $prices),
            'units' => $units,
            'unit_loss_cost' => $this->valueOf(
                $units,
                $unitPrices->get((int) $nation->id) ?? $this->unitPrices($prices),
            ),
            'infra_loss_cost' => round((float) $war->{"{$enemySide}_infra_destroyed_value"}, 2),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $wars
     * @param  Collection<int, MilcomCounterReimbursement>  $payments
     * @return array<string, mixed>
     */
    private function balance(Collection $wars, Collection $payments): array
    {
        $resources = $paidResources = $unpaidResources = [];

        foreach (self::RESOURCES as $resource) {
            $resources[$resource] = round((float) $wars->sum("resources.{$resource}"), 2);
            $paidResources[$resource] = round((float) $payments->sum($resource), 2);
            $unpaidResources[$resource] = $this->unpaid($resources[$resource], $paidResources[$resource]);
        }

        $unitLossCost = round((float) $wars->sum('unit_loss_cost'), 2);
        $infraLossCost = round((float) $wars->sum('infra_loss_cost'), 2);
        $unpaidUnitCost = $this->unpaid($unitLossCost, (float) $payments->sum('unit_loss_cost'));
        $unpaidInfraCost = $this->unpaid($infraLossCost, (float) $payments->sum('infra_loss_cost'));

        return [
            'war_ids' => $wars->pluck('war_id')->all(),
            'war_count' => $wars->count(),
            'active_war_count' => $wars->where('is_active', true)->count(),
            'resources' => $resources,
            'resources_cost' => round((float) $wars->sum('resources_cost'), 2),
            'unit_loss_cost' => $unitLossCost,
            'infra_loss_cost' => $infraLossCost,
            'total_cost' => round($unitLossCost + $infraLossCost, 2),
            'reimbursed_resources' => $paidResources,
            'reimbursed_total' => round((float) $payments->sum('total_cost'), 2),
            'reimbursement_count' => $payments->count(),
            'last_payment_number' => (int) $payments->max('payment_number'),
            'outstanding_resources' => $unpaidResources,
            'outstanding_unit_loss_cost' => $unpaidUnitCost,
            'outstanding_infra_loss_cost' => $unpaidInfraCost,
            'outstanding_cost' => round($unpaidUnitCost + $unpaidInfraCost, 2),
        ];
    }

    private function unpaid(float $lost, float $paid): float
    {
        return round(max(0.0, $lost - $paid), 2);
    }

    /**
     * Prices from the member's first unit-loss payment. Reusing them stops later market
     * moves from making losses that were already paid look unpaid again.
     *
     * @param  Collection<int, MilcomCounterReimbursement>  $payments
     * @return array{steel: float, aluminum: float}|null
     */
    private function settledPrices(Collection $payments): ?array
    {
        $payment = $payments->first(fn (MilcomCounterReimbursement $row): bool => $row->unit_loss_cost > 0
            && $row->steel_price > 0
            && $row->aluminum_price > 0);

        return $payment !== null
            ? ['steel' => $payment->steel_price, 'aluminum' => $payment->aluminum_price]
            : null;
    }

    /**
     * @param  array<string, float>  $prices
     * @return array{soldiers: float, tanks: float, aircraft: float, ships: float, steel: float, aluminum: float}
     */
    private function unitPrices(array $prices): array
    {
        return [
            'soldiers' => self::SOLDIER_COST,
            'tanks' => self::TANK_COST + (self::TANK_STEEL * $prices['steel']),
            'aircraft' => self::AIRCRAFT_COST + (self::AIRCRAFT_ALUMINUM * $prices['aluminum']),
            'ships' => self::SHIP_COST + (self::SHIP_STEEL * $prices['steel']),
            'steel' => $prices['steel'],
            'aluminum' => $prices['aluminum'],
        ];
    }

    /**
     * @param  array<string, int|float>  $amounts
     * @param  array<string, float>  $prices
     */
    public function valueOf(array $amounts, array $prices): float
    {
        return round((float) collect($amounts)
            ->map(fn (int|float $amount, string $key): float => $amount * $prices[$key])
            ->sum(), 2);
    }

    /**
     * @return array{prices: array<string, float>, as_of: string|null}
     */
    private function marketPrices(): array
    {
        try {
            $latest = $this->tradePrices->getLatest();
            $average = $this->tradePrices->get24hAverage();

            return [
                'prices' => collect(self::RESOURCES)
                    ->mapWithKeys(fn (string $resource): array => [$resource => (float) $average->{$resource}])
                    ->all(),
                'as_of' => Carbon::parse($latest->date ?? $latest->created_at)->toDateString(),
            ];
        } catch (Throwable $exception) {
            Log::warning('Trade prices were unavailable for a counter reimbursement.', [
                'error' => $exception->getMessage(),
            ]);

            return ['prices' => array_fill_keys(self::RESOURCES, 0.0), 'as_of' => null];
        }
    }
}
