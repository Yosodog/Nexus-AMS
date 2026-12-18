<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\RebuildingIneligibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation staff excluded from the current rebuilding cycle.
 *
 * @mixin RebuildingIneligibility
 */
class RebuildingIneligibilityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'cycle_id' => (int) $this->cycle_id,
            'nation_id' => (int) $this->nation_id,
            'nation' => NationReference::from($this->nation),
            'reason' => $this->reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
