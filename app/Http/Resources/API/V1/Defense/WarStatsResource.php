<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\Nation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * War statistics for one nation over a date window.
 *
 * The resource is `['nation' => Nation, 'filters' => array, 'stats' => array]`, where
 * `stats` is the payload built by NationWarStatsService.
 */
class WarStatsResource extends JsonResource
{
    private const WAR_FIELDS = [
        'id',
        'att_id',
        'def_id',
        'winner_id',
        'war_type',
        'reason',
        'turns_left',
        'att_points',
        'def_points',
        'att_resistance',
        'def_resistance',
        'att_money_looted',
        'def_money_looted',
        'att_infra_destroyed',
        'def_infra_destroyed',
        'att_infra_destroyed_value',
        'def_infra_destroyed_value',
        'att_aircraft_lost',
        'def_aircraft_lost',
        'att_soldiers_lost',
        'def_soldiers_lost',
        'att_missiles_used',
        'def_missiles_used',
        'att_nukes_used',
        'def_nukes_used',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Nation $nation */
        $nation = $this->resource['nation'];
        /** @var array<string, mixed> $stats */
        $stats = $this->resource['stats'];
        /** @var array{from: string, to: string, nation_id: int, is_self: bool} $filters */
        $filters = $this->resource['filters'];

        return [
            'nation' => NationSummary::from($nation),
            'filters' => [
                'from' => $filters['from'],
                'to' => $filters['to'],
                'nation_id' => (int) $filters['nation_id'],
                'is_self' => (bool) $filters['is_self'],
            ],
            'summary' => [
                'offensive_wars' => (int) ($stats['offensiveCount'] ?? 0),
                'defensive_wars' => (int) ($stats['defensiveCount'] ?? 0),
                'wins' => (int) ($stats['wins'] ?? 0),
                'losses' => (int) ($stats['losses'] ?? 0),
                'draws' => (int) ($stats['draws'] ?? 0),
                'loot_total' => (float) ($stats['lootTotal'] ?? 0),
                'avg_duration_hours' => round((float) ($stats['avgDurationHours'] ?? 0), 2),
                'missiles_used' => (int) ($stats['missilesUsed'] ?? 0),
                'nukes_used' => (int) ($stats['nukesUsed'] ?? 0),
                'war_types' => (object) ($stats['warTypeBreakdown'] ?? []),
            ],
            'unit_exchange' => [
                'inflicted' => $this->units($stats['unitExchange']['inflicted'] ?? []),
                'lost' => $this->units($stats['unitExchange']['lost'] ?? []),
            ],
            'unit_score_exchange' => [
                'inflicted' => $this->units($stats['unitScoreExchange']['inflicted'] ?? [], asFloat: true),
                'lost' => $this->units($stats['unitScoreExchange']['lost'] ?? [], asFloat: true),
            ],
            'resource_usage' => collect(['gasoline', 'munitions', 'steel', 'aluminum'])
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($stats['resourceUsage'][$resource] ?? 0)])
                ->all(),
            'infra_exchange' => [
                'value' => [
                    'inflicted' => (float) ($stats['infraExchange']['value']['inflicted'] ?? 0),
                    'taken' => (float) ($stats['infraExchange']['value']['taken'] ?? 0),
                ],
                'raw' => [
                    'inflicted' => (float) ($stats['infraExchange']['raw']['inflicted'] ?? 0),
                    'taken' => (float) ($stats['infraExchange']['raw']['taken'] ?? 0),
                ],
            ],
            'timeline' => [
                'labels' => array_values((array) ($stats['timeline']['labels'] ?? [])),
                'inflicted' => array_map(floatval(...), array_values((array) ($stats['timeline']['inflicted'] ?? []))),
                'taken' => array_map(floatval(...), array_values((array) ($stats['timeline']['taken'] ?? []))),
            ],
            'opponents' => collect($stats['opponents'] ?? [])->map(fn (array $opponent): array => [
                'name' => $opponent['name'] ?? null,
                'wars' => (int) ($opponent['count'] ?? 0),
                'roles' => (object) ($opponent['roles'] ?? []),
                'results' => (object) ($opponent['results'] ?? []),
            ])->values()->all(),
            'active_wars' => $this->wars($stats['activeWars'] ?? []),
            'past_wars' => $this->wars($stats['pastWars'] ?? []),
            'recent_wars' => $this->wars($stats['recentWars'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $units
     * @return array<string, int|float>
     */
    private function units(array $units, bool $asFloat = false): array
    {
        return collect(['soldiers', 'tanks', 'aircraft', 'ships'])
            ->mapWithKeys(fn (string $unit): array => [
                $unit => $asFloat ? (float) ($units[$unit] ?? 0) : (int) ($units[$unit] ?? 0),
            ])
            ->all();
    }

    /**
     * @param  iterable<int, mixed>  $wars
     * @return list<array<string, mixed>>
     */
    private function wars(iterable $wars): array
    {
        return collect($wars)
            ->map(function (mixed $war): array {
                $war = (array) $war;

                return [
                    ...Arr::only($war, self::WAR_FIELDS),
                    'date' => WarResource::isoDate($war['date'] ?? null),
                    'end_date' => WarResource::isoDate($war['end_date'] ?? null),
                    'attacker' => $this->participant($war['attacker'] ?? null),
                    'defender' => $this->participant($war['defender'] ?? null),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, leader_name: string}|null
     */
    private function participant(mixed $nation): ?array
    {
        if (! is_array($nation)) {
            return null;
        }

        return [
            'id' => (int) ($nation['id'] ?? 0),
            'leader_name' => (string) ($nation['leader_name'] ?? ''),
        ];
    }
}
