<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\Nation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A synced game nation, limited to facts anyone can see on its Politics & War page.
 * Military counts, espionage state, Discord handles and anything from this site's
 * accounts or intel never appear here.
 *
 * @mixin Nation
 */
class DirectoryNationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $alliance = $this->alliance;

        return [
            'id' => (int) $this->id,
            'nation_name' => $this->nation_name,
            'leader_name' => $this->leader_name,
            'alliance' => $alliance === null ? null : [
                'id' => (int) $alliance->id,
                'name' => $alliance->name,
                'acronym' => $alliance->acronym,
            ],
            'alliance_position' => $this->alliance_position,
            'continent' => $this->continent,
            'color' => $this->color,
            'num_cities' => (int) $this->num_cities,
            'score' => (float) $this->score,
            'vacation_mode_turns' => (int) $this->vacation_mode_turns,
            'beige_turns' => (int) $this->beige_turns,
            'flag' => $this->flag,
            'game_url' => 'https://politicsandwar.com/nation/id='.(int) $this->id,
            'synced_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
