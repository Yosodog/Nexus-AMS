<?php

namespace App\Http\Resources\API\V1\Staff\People;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the staff member roster. Wraps the row the admin roster page builds together with
 * the permission flags that page computed, so military, bank and profitability figures are only
 * present for callers the page would show them to.
 *
 * @property-read array{row: array<string, mixed>, can: array{accounts: bool, financial_reports: bool, military: bool}} $resource
 */
class MemberRosterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = $this->resource['row'];
        $can = $this->resource['can'];
        $event = $row['current_inactivity_event'] ?? null;
        $profitability = $row['profitability'] ?? null;

        return [
            'nation_id' => (int) $row['id'],
            'leader_name' => $row['leader_name'],
            'nation_name' => $row['nation_name'],
            'score' => (float) $row['score'],
            'cities' => (int) $row['cities'],
            'timezone' => $row['timezone'] === null ? null : (float) $row['timezone'],
            'is_inactive' => (bool) $row['is_inactive'],
            'inactive_since_at' => self::iso($row['inactive_since_at'] ?? null),
            'last_active_at' => self::iso($row['last_pw_last_active_at'] ?? null),
            'inactivity' => $event === null ? null : [
                'episode_started_at' => self::iso($event['episode_started_at'] ?? null),
                'last_notified_at' => self::iso($event['last_notified_at'] ?? null),
                'direct_deposit_auto_enrolled_at' => self::iso($event['dd_autoenrolled_at'] ?? null),
                'direct_deposit_opted_out_at' => self::iso($event['dd_opted_out_at'] ?? null),
            ],
            'spies' => $this->when($can['military'], fn (): int => (int) $row['spies']),
            'military' => $this->when($can['military'], fn (): array => collect($row['military_current'])
                ->map(fn (mixed $units, string $type): array => [
                    'units' => (int) $units,
                    'percent_of_max' => (float) ($row['military_percent'][$type] ?? 0),
                ])
                ->all()),
            'resources' => $this->when($can['accounts'], fn (): array => collect($row['resources'])
                ->map(fn (array $amounts): array => [
                    'total' => (float) $amounts['total'],
                    'in_nation' => (float) $amounts['in_game'],
                ])
                ->all()),
            'profitability' => $this->when($can['financial_reports'], fn (): ?array => $profitability === null ? null : [
                'rank' => (int) $profitability['rank'],
                'net_per_day' => (float) $profitability['converted_profit_per_day'],
                'money_per_day' => (float) $profitability['money_profit_per_day'],
                'city_income_per_day' => (float) $profitability['city_income_per_day'],
                'power_cost_per_day' => (float) $profitability['power_cost_per_day'],
                'food_cost_per_day' => (float) $profitability['food_cost_per_day'],
                'military_upkeep_per_day' => (float) $profitability['military_upkeep_per_day'],
            ]),
        ];
    }

    private static function iso(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }
}
