<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\Nation;
use App\Models\SpyAssignment;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One attacker-to-target spy order in a round, with the figures the staff round page shows.
 *
 * @mixin SpyAssignment
 */
class SpyAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'attacker' => $this->nation((int) $this->attacker_nation_id, $this->attacker),
            'defender' => $this->nation((int) $this->defender_nation_id, $this->defender),
            'op_type' => $this->op_type instanceof BackedEnum ? $this->op_type->value : $this->op_type,
            'safety_level' => (int) $this->safety_level,
            'calculated_odds' => (float) $this->calculated_odds,
            'low_odds' => (bool) $this->low_odds_flag,
            'expected_impact' => (float) $this->expected_impact,
            'policy_synergy' => (float) $this->policy_synergy,
        ];
    }

    /**
     * @return array{
     *     nation_id: int,
     *     leader_name: string|null,
     *     nation_name: string|null,
     *     score: float|null,
     *     num_cities: int|null,
     *     spies: int|null,
     *     war_policy: string|null
     * }
     */
    private function nation(int $nationId, ?Nation $nation): array
    {
        $military = $nation?->relationLoaded('military') ? $nation->military : null;

        return [
            'nation_id' => $nationId,
            'leader_name' => $nation?->leader_name,
            'nation_name' => $nation?->nation_name,
            'score' => NationReference::number($nation?->score),
            'num_cities' => $nation?->num_cities === null ? null : (int) $nation->num_cities,
            'spies' => $military?->spies === null ? null : (int) $military->spies,
            'war_policy' => $nation?->war_policy,
        ];
    }
}
