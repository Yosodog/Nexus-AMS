<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\CityGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A city grant as staff see it. Expects CityGrantProgramService::inspectForStaff() to have run;
 * `estimated_amount` is set by the controller from the current city cost.
 *
 * @mixin CityGrant
 */
class CityGrantResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $estimatedAmount = $this->getAttribute('estimated_amount');

        return [
            'id' => $this->id,
            'city_number' => (int) $this->city_number,
            'grant_percent' => (int) $this->grant_amount,
            'estimated_amount' => $estimatedAmount === null ? null : (float) round($estimatedAmount),
            'enabled' => (bool) $this->enabled,
            'description' => (string) $this->description,
            'requirements' => $this->requirements,
            'requirement_summary' => array_values((array) $this->getAttribute('requirement_summary')),
            'pending_requests' => (int) ($this->getAttribute('pending_requests') ?? 0),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
