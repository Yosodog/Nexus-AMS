<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\RebuildingTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A rebuilding tier: the infrastructure level nations in a city range are rebuilt to.
 *
 * @mixin RebuildingTier
 */
class RebuildingTierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'min_city_count' => (int) $this->min_city_count,
            'max_city_count' => $this->max_city_count === null ? null : (int) $this->max_city_count,
            'target_infrastructure' => (float) $this->target_infrastructure,
            'is_active' => (bool) $this->is_active,
            'requirements' => array_values((array) ($this->requirements ?? [])),
        ];
    }
}
