<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\RebuildingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's rebuilding request as the staff rebuilding page lists it.
 *
 * @mixin RebuildingRequest
 */
class RebuildingRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'cycle_id' => (int) $this->cycle_id,
            'status' => $this->status,
            'nation_id' => (int) $this->nation_id,
            'nation' => NationReference::from($this->nation),
            'account_id' => (int) $this->account_id,
            'account_name' => $this->account?->name,
            'tier_id' => $this->tier_id === null ? null : (int) $this->tier_id,
            'tier_name' => $this->tier?->name,
            'city_count' => (int) $this->city_count_snapshot,
            'target_infrastructure' => NationReference::number($this->target_infrastructure_snapshot),
            'estimated_amount' => NationReference::number($this->estimated_amount),
            'approved_amount' => NationReference::number($this->approved_amount),
            'note' => $this->note,
            'review_note' => $this->review_note,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'denied_at' => $this->denied_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
