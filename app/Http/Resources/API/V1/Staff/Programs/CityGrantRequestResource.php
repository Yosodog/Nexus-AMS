<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\CityGrantRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
            'status' => $this->status,
            'city_number' => (int) $this->city_number,
            'grant_amount' => (float) $this->grant_amount,
            'nation_id' => (int) $this->nation_id,
            'nation' => $this->nationSummary($this->nation),
            'account_id' => (int) $this->account_id,
            'approved_at' => $this->iso($this->approved_at),
            'denied_at' => $this->iso($this->denied_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
