<?php

namespace App\Http\Resources\API\V1\Defense;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * The leaderboard directory and the selected board's data.
 *
 * The resource is the page data built by LeaderboardDirectoryService::getPageData().
 */
class LeaderboardResource extends JsonResource
{
    private const BOARD_FIELDS = ['slug', 'status', 'name', 'title', 'description', 'summary'];

    private const PROFITABILITY_FIELDS = [
        'generated_at',
        'price_basis',
        'market_prices_calculated_at',
        'market_prices_stale',
        'model_version',
        'missing_current_version_count',
        'radiation_snapshot_at',
        'game_date',
    ];

    private const PROFITABILITY_ROW_FIELDS = [
        'rank',
        'nation_id',
        'nation_url',
        'leader_name',
        'nation_name',
        'cities',
        'converted_profit_per_day',
        'money_profit_per_day',
        'resource_profit_per_day',
    ];

    private const RAID_ROW_FIELDS = [
        'id',
        'leader_name',
        'nation_name',
        'attacks',
        'victories',
        'loot_value',
        'money_looted',
        'resources_looted',
        'infra_destroyed',
        'infra_destroyed_value',
        'soldiers_killed',
        'tanks_killed',
        'aircraft_killed',
        'ships_killed',
        'unit_score',
        'loot_per_attack',
        'loot_per_victory',
        'infra_per_attack',
        'kill_score_per_attack',
        'rank',
        'metric',
    ];

    private const RAID_TOTAL_FIELDS = [
        'loot_value',
        'loot_value_per_day',
        'infra_destroyed_value',
        'attacks',
        'victories',
        'avg_loot_per_attack',
        'avg_loot_per_victory',
        'avg_infra_per_attack',
        'kills_score',
        'money_looted',
        'resources_looted',
        'resource_values',
        'resources_value',
        'resource_share_pct',
        'money_share_pct',
        'best_loot_day',
        'best_attack_day',
    ];

    private const RAID_CHARTS = [
        'loot_timeline',
        'infra_timeline',
        'attack_timeline',
        'resource_mix',
        'top_loot',
        'top_infra',
        'top_efficiency',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $activeSlug = (string) ($this->resource['activeBoard']['slug'] ?? 'dashboard');
        $payload = $this->resource['activePayload'] ?? null;

        return [
            'board' => $activeSlug,
            'boards' => collect($this->resource['boards'] ?? [])
                ->map(fn (array $board): array => [
                    ...Arr::only($board, self::BOARD_FIELDS),
                    'kpis' => collect($board['kpis'] ?? [])->map(fn (array $kpi): array => [
                        'label' => (string) ($kpi['label'] ?? ''),
                        'value' => (string) ($kpi['value'] ?? ''),
                    ])->values()->all(),
                    'champion' => isset($board['champion']) ? Arr::only(
                        $board['champion'],
                        ['nation_name', 'leader_name', 'metric_label', 'metric_value', 'nation_url'],
                    ) : null,
                ])
                ->values()
                ->all(),
            'raid_window' => in_array($activeSlug, ['dashboard', 'raid-performance'], true)
                ? [
                    'from' => $this->resource['raidWindow']['from'] ?? null,
                    'to' => $this->resource['raidWindow']['to'] ?? null,
                ]
                : null,
            'payload' => match (true) {
                ! is_array($payload) => null,
                $activeSlug === 'profitability' => $this->profitability($payload),
                $activeSlug === 'raid-performance' => $this->raidPerformance($payload),
                default => null,
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function profitability(array $payload): array
    {
        return [
            ...Arr::only($payload, self::PROFITABILITY_FIELDS),
            'rows' => collect($payload['rows'] ?? [])
                ->map(fn (array $row): array => Arr::only($row, self::PROFITABILITY_ROW_FIELDS))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function raidPerformance(array $payload): array
    {
        $totals = (array) ($payload['totals'] ?? []);
        $self = $payload['self_stats'] ?? null;

        return [
            'leaderboards' => collect($payload['leaderboards'] ?? [])
                ->map(fn (array $rows): array => collect($rows)->map($this->raidRow(...))->values()->all())
                ->all(),
            'totals' => [
                ...Arr::only($totals, self::RAID_TOTAL_FIELDS),
                'top_looter' => $this->raidRow($totals['top_looter'] ?? null),
                'top_closer' => $this->raidRow($totals['top_closer'] ?? null),
            ],
            'charts' => collect(self::RAID_CHARTS)
                ->mapWithKeys(fn (string $chart): array => [$chart => [
                    'labels' => array_values((array) ($payload['charts'][$chart]['labels'] ?? [])),
                    'values' => array_values((array) ($payload['charts'][$chart]['values'] ?? [])),
                ]])
                ->all(),
            'self_stats' => is_array($self) ? [
                'stats' => $this->raidRow($self['stats'] ?? null),
                'ranks' => (object) ($self['ranks'] ?? []),
                'member_count' => (int) ($self['member_count'] ?? 0),
                'loot_share' => (float) ($self['loot_share'] ?? 0),
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function raidRow(mixed $row): ?array
    {
        return is_array($row) ? Arr::only($row, self::RAID_ROW_FIELDS) : null;
    }
}
