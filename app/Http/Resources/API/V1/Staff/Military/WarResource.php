<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\Nation;
use App\Models\War;
use App\Services\AllianceMembershipService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * One active war as the staff wars page lists it.
 *
 * @mixin War
 */
class WarResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $membership = app(AllianceMembershipService::class);
        $attAllianceId = $this->att_alliance_id === null ? null : (int) $this->att_alliance_id;
        $defAllianceId = $this->def_alliance_id === null ? null : (int) $this->def_alliance_id;
        $ourSide = match (true) {
            $membership->contains($attAllianceId) => 'attacker',
            $membership->contains($defAllianceId) => 'defender',
            default => null,
        };

        return [
            'id' => (int) $this->id,
            'started_at' => $this->date === null ? null : Carbon::parse($this->date)->toIso8601String(),
            'war_type' => $this->war_type,
            'turns_left' => $this->turns_left === null ? null : (int) $this->turns_left,
            'our_side' => $ourSide,
            'attacker' => $this->side((int) $this->att_id, $this->attacker),
            'defender' => $this->side((int) $this->def_id, $this->defender),
            'attacker_points' => (int) $this->att_points,
            'defender_points' => (int) $this->def_points,
            'attacker_resistance' => (int) $this->att_resistance,
            'defender_resistance' => (int) $this->def_resistance,
        ];
    }

    /**
     * @return array{nation_id: int, leader_name: string|null, alliance: array{id: int, name: string|null}|null}
     */
    private function side(int $nationId, ?Nation $nation): array
    {
        $alliance = $nation?->alliance;

        return [
            'nation_id' => $nationId,
            'leader_name' => $nation?->leader_name,
            'alliance' => $alliance === null ? null : [
                'id' => (int) $alliance->id,
                'name' => $alliance->name,
            ],
        ];
    }
}
