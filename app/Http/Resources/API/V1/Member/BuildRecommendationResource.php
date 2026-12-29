<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\NationBuildRecommendation;
use App\Services\NationBuildRecommendationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A nation's recommended city build with the figures the audit page shows next to it.
 *
 * @mixin NationBuildRecommendation
 */
class BuildRecommendationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $build = $this->recommended_build_json ?? [];

        return [
            'build' => (object) $build,
            'improvements' => collect(app(NationBuildRecommendationService::class)->buildDisplayGroups($build))
                ->map(fn (array $items, string $group): array => [
                    'group' => $group,
                    'items' => $items,
                ])
                ->values()
                ->all(),
            'infra_needed' => (int) $this->infra_needed,
            'land_used' => (float) $this->land_used,
            'improvement_slots_used' => (int) $this->imp_total,
            'improvement_slots_available' => (int) $this->available_slots,
            'cities_below_target' => (int) $this->cities_below_target,
            'infrastructure_shortfall' => (float) $this->infrastructure_shortfall,
            'converted_profit_per_day' => (float) $this->converted_profit_per_day,
            'money_profit_per_day' => (float) $this->money_profit_per_day,
            'disease' => (float) $this->disease,
            'pollution' => (int) $this->pollution,
            'crime' => (float) $this->crime,
            'commerce' => (int) $this->commerce,
            'population' => (int) $this->population,
            'price_basis' => $this->price_basis,
            'market' => [
                'stale' => (bool) data_get($this->calculation_context, 'market.stale', false),
                'fallback_resources' => array_values((array) data_get($this->calculation_context, 'market.fallback_resources', [])),
                'calculated_at' => $this->marketCalculatedAt(),
            ],
            'calculated_at' => $this->calculated_at?->toIso8601String(),
        ];
    }

    private function marketCalculatedAt(): ?string
    {
        $value = data_get($this->calculation_context, 'market.calculated_at');

        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}
