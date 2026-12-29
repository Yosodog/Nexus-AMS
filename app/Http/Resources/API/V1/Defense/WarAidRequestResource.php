<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\WarAidRequest;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's war aid requests.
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
            'account_id' => (int) $this->account_id,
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
