<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\SpyCampaignAlliance;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An alliance taking part in a spy campaign, on our side or as a target.
 *
 * @mixin SpyCampaignAlliance
 */
class SpyCampaignAllianceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'alliance_id' => (int) $this->alliance_id,
            'alliance_name' => $this->alliance?->name,
            'role' => $this->role instanceof BackedEnum ? $this->role->value : $this->role,
        ];
    }
}
