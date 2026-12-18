<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\WarAidRequest;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's war aid request as the staff war aid page lists it.
 *
 * @mixin WarAidRequest
 */
class WarAidRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'status' => $this->status,
            'nation_id' => (int) $this->nation_id,
            'nation' => NationReference::from($this->nation),
            'account_id' => (int) $this->account_id,
            'account_name' => $this->account?->name,
            'note' => $this->note,
            'resources' => collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($this->{$resource} ?? 0)])
                ->all(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'denied_at' => $this->denied_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
