<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\RaidPrediction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a member's raid was expected to return and what it delivered, as the staff raid assessment lists it.
 *
 * @mixin RaidPrediction
 */
class RaidPredictionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'war_id' => (int) $this->war_id,
            'attacker_nation_id' => (int) $this->attacker_nation_id,
            'attacker' => NationReference::from($this->attacker),
            'target_nation_id' => (int) $this->target_nation_id,
            'target' => NationReference::from($this->target),
            'declared_at' => $this->declared_at?->toIso8601String(),
            'expected_net' => NationReference::number($this->expected_net),
            'expected_net_low' => NationReference::number($this->expected_net_low),
            'expected_net_high' => NationReference::number($this->expected_net_high),
            'actual_net' => NationReference::number($this->actual_net),
            'outcome_status' => $this->outcome_status,
            'capture_status' => $this->capture_status,
            'confidence' => $this->confidence,
            'finder_rank' => $this->finder_rank === null ? null : (int) $this->finder_rank,
            'model_version' => $this->model_version,
        ];
    }
}
