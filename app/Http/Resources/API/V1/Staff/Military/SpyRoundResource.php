<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\SpyRound;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One round of a spy campaign with its assignment totals.
 *
 * @mixin SpyRound
 */
class SpyRoundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $assignments = $this->relationLoaded('assignments') ? $this->assignments : null;

        return [
            'id' => (int) $this->id,
            'spy_campaign_id' => (int) $this->spy_campaign_id,
            'round_number' => (int) $this->round_number,
            'op_type' => $this->op_type instanceof BackedEnum ? $this->op_type->value : $this->op_type,
            'status' => $this->status instanceof BackedEnum ? $this->status->value : ($this->status ?? 'draft'),
            'min_success_chance' => NationReference::number($this->min_success_chance),
            'assignment_count' => $assignments?->count() ?? 0,
            'average_odds' => round((float) ($assignments?->avg('calculated_odds') ?? 0), 1),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
