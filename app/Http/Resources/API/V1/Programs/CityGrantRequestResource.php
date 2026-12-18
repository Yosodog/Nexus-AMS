<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\CityGrantRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's city grant requests.
 *
 * @mixin CityGrantRequest
 */
class CityGrantRequestResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'city_number' => (int) $this->city_number,
            'grant_amount' => (float) $this->grant_amount,
            'status' => $this->status,
            'account_id' => (int) $this->account_id,
            'requested_at' => $this->isoDate($this->created_at),
            'approved_at' => $this->isoDate($this->approved_at),
            'denied_at' => $this->isoDate($this->denied_at),
        ];
    }
}
