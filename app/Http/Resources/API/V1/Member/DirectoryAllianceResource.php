<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\Alliance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A synced game alliance, limited to facts anyone can see on its Politics & War page.
 *
 * @mixin Alliance
 */
class DirectoryAllianceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'acronym' => $this->acronym,
            'rank' => $this->rank === null ? null : (int) $this->rank,
            'score' => (float) $this->score,
            'average_score' => (float) $this->average_score,
            'color' => $this->color,
            'accepting_members' => (bool) $this->accept_members,
            'synced_nation_count' => (int) $this->nations_count,
            'flag' => $this->flag,
            'game_url' => 'https://politicsandwar.com/alliance/id='.(int) $this->id,
            'synced_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
