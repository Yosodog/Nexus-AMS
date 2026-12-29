<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\RaidPrediction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a raid the caller declared was expected to return, and what it delivered.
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
            'target_nation_id' => (int) $this->target_nation_id,
            'target' => NationSummary::from($this->target),
            'declared_at' => WarResource::isoDate($this->declared_at),
            'expected_net' => self::number($this->expected_net),
            'expected_net_low' => self::number($this->expected_net_low),
            'expected_net_high' => self::number($this->expected_net_high),
            'actual_net' => self::number($this->actual_net),
            'outcome_status' => $this->outcome_status,
            'capture_status' => $this->capture_status,
            'confidence' => $this->confidence,
            'finder_rank' => $this->finder_rank === null ? null : (int) $this->finder_rank,
            'model_version' => $this->model_version,
        ];
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
