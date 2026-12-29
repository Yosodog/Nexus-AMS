<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\BlockadeReliefRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A request for another member to break a naval blockade.
 *
 * @mixin BlockadeReliefRequest
 */
class BlockadeReliefRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'war_id' => (int) $this->war_id,
            'status' => $this->status->value,
            'is_active' => $this->isActive(),
            'note' => $this->note,
            'deadline_at' => $this->deadline_at?->toIso8601String(),
            'requester' => NationSummary::from($this->requester),
            'blockading_nation_id' => (int) $this->blockading_nation_id,
            'blockading_nation' => NationSummary::from($this->blockadingNation),
            'claimed_by' => NationSummary::from($this->claimer),
            'claimed_at' => $this->claimed_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'resolution_reason' => $this->resolution_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
