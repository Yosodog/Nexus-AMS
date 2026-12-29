<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\RebuildingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's rebuilding requests.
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
            'account_id' => (int) $this->account_id,
            'city_count' => (int) $this->city_count_snapshot,
            'target_infrastructure' => (float) $this->target_infrastructure_snapshot,
            'estimated_amount' => (float) $this->estimated_amount,
            'approved_amount' => $this->approved_amount === null ? null : (float) $this->approved_amount,
            'note' => $this->note,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'denied_at' => $this->denied_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
