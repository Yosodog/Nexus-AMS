<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\IntelReport;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A spy report shared with the alliance.
 *
 * @mixin IntelReport
 */
class IntelReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nation_id' => $this->nation_id === null ? null : (int) $this->nation_id,
            'nation_name' => $this->nation_name,
            'resources' => collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($this->{$resource} ?? 0)])
                ->all(),
            'operation_cost' => (float) $this->operation_cost,
            'spies_captured' => (int) $this->spies_captured,
            'was_detected' => (bool) $this->was_detected,
            'source' => $this->source,
            'submitted_by' => $this->user?->name,
            'raw_text' => $this->raw_text,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
