<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\NoRaidList;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One alliance on the no-raid list.
 *
 * @mixin NoRaidList
 */
class NoRaidEntryResource extends JsonResource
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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
