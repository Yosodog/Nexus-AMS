<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\SpyCampaign;
use App\Services\Spy\SpyCampaignService;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A spy campaign. Campaigns loaded for the staff list also carry their counts and latest-round figures.
 *
 * @mixin SpyCampaign
 */
class SpyCampaignResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => (int) $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status instanceof BackedEnum ? $this->status->value : $this->status,
            'min_success_chance' => NationReference::number(data_get($this->settings, 'min_success_chance')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($this->resource->getAttribute('assignments_count') === null) {
            return $data;
        }

        $stats = app(SpyCampaignService::class)->listStats($this->resource);

        return [
            ...$data,
            'alliance_count' => (int) $this->alliances_count,
            'round_count' => (int) $this->rounds_count,
            'assignment_count' => (int) $this->assignments_count,
            'latest_round_average_odds' => (float) $stats['avg_odds'],
            'high_impact_percent' => (float) $stats['high_impact_ratio'],
        ];
    }
}
