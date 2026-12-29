<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\Nation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation on the counter finder roster, or the target it is matched against.
 *
 * @mixin Nation
 */
class CounterNationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $military = $this->military;
        $attributes = $this->resource->getAttributes();

        return [
            'id' => (int) $this->id,
            'leader_name' => $this->leader_name,
            'nation_name' => $this->nation_name,
            'alliance_id' => $this->alliance_id === null ? null : (int) $this->alliance_id,
            'score' => (float) $this->score,
            'num_cities' => (int) $this->num_cities,
            'color' => $this->color,
            'offensive_wars_count' => (int) $this->offensive_wars_count,
            'defensive_wars_count' => (int) $this->defensive_wars_count,
            'military' => [
                'soldiers' => (int) ($military->soldiers ?? 0),
                'tanks' => (int) ($military->tanks ?? 0),
                'aircraft' => (int) ($military->aircraft ?? 0),
                'ships' => (int) ($military->ships ?? 0),
            ],
            $this->mergeWhen(array_key_exists('in_range', $attributes), fn (): array => [
                'in_range' => (bool) $attributes['in_range'],
                'match_score' => $attributes['match_score'] === null ? null : (int) $attributes['match_score'],
            ]),
        ];
    }
}
