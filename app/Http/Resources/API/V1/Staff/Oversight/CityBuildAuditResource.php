<?php

namespace App\Http\Resources\API\V1\Staff\Oversight;

use App\Models\Nation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One member nation's city build audit: how its cities compare with its build recommendation.
 * The resource wraps `['nation' => Nation, 'audit' => array]` as produced by CityBuildAuditAdminService.
 */
class CityBuildAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Nation $nation */
        $nation = $this->resource['nation'];
        /** @var array<string, mixed> $audit */
        $audit = $this->resource['audit'];
        $recommendation = $nation->buildRecommendation;
        $isReady = $audit['recommendation_status'] === 'ready';
        $firstCity = $audit['first_city'];

        return [
            'nation' => [
                'id' => $nation->id,
                'nation_name' => $nation->nation_name,
                'leader_name' => $nation->leader_name,
                'num_cities' => $nation->num_cities,
            ],
            'status' => $audit['status'],
            'recommendation_status' => $audit['recommendation_status'],
            'city_count' => (int) $audit['city_count'],
            'matching_city_count' => (int) $audit['matching_city_count'],
            'cities_needing_changes' => (int) $audit['cities_needing_changes'],
            'total_changes' => (int) $audit['total_changes'],
            'has_different_city_builds' => (bool) $audit['has_different_city_builds'],
            'different_city_build_count' => (int) $audit['different_city_build_count'],
            'recommendation' => $recommendation === null ? null : [
                'calculated_at' => $recommendation->calculated_at?->toIso8601String(),
                'infra_needed' => $isReady ? (float) $recommendation->infra_needed : null,
                'land_used' => $isReady ? (float) $recommendation->land_used : null,
                'converted_profit_per_day' => $isReady ? (float) $recommendation->converted_profit_per_day : null,
                'build' => $isReady ? $recommendation->recommended_build_json : null,
            ],
            'expected_build' => $isReady ? $audit['expected_build'] : null,
            'first_city' => ! is_array($firstCity) ? null : [
                'id' => (int) $firstCity['id'],
                'name' => $firstCity['name'],
                'infrastructure' => (float) $firstCity['infrastructure'],
                'land' => (float) $firstCity['land'],
                'powered' => (bool) $firstCity['powered'],
                'matches' => (bool) $firstCity['matches'],
                'infrastructure_shortfall' => (float) $firstCity['infrastructure_shortfall'],
                'land_shortfall' => (float) $firstCity['land_shortfall'],
                'change_count' => (int) $firstCity['change_count'],
                'differences' => collect($firstCity['differences'])
                    ->map(fn (array $difference): array => [
                        'field' => $difference['field'],
                        'label' => $difference['label'],
                        'actual' => (int) $difference['actual'],
                        'recommended' => (int) $difference['recommended'],
                        'delta' => (int) $difference['delta'],
                    ])
                    ->values(),
            ],
        ];
    }
}
