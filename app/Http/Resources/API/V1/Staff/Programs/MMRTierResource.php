<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Models\MMRTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MMRTier
 */
class MMRTierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'city_count' => (int) $this->city_count,
            'is_fallback' => (int) $this->city_count === 0,
            ...collect(UpdateAllMMRTiersRequest::FIELDS)
                ->mapWithKeys(fn (string $field): array => [$field => (int) $this->{$field}])
                ->all(),
        ];
    }
}
