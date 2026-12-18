<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\GrantApplication;
use App\Models\Grants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A grant program as staff see it. Expects GrantProgramService::inspectForStaff() to have run.
 *
 * @mixin Grants
 */
class GrantResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_enabled' => (bool) $this->is_enabled,
            'is_one_time' => (bool) $this->is_one_time,
            'version' => max(1, (int) ($this->version ?? 1)),
            'payout' => collect(GrantApplication::PAYOUT_COLUMNS)
                ->mapWithKeys(fn (string $resource): array => [$resource => (int) ($this->{$resource} ?? 0)])
                ->all(),
            'validation_rules' => $this->validation_rules,
            'requirement_summary' => array_values((array) $this->getAttribute('requirement_summary')),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
