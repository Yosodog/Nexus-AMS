<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Models\DirectDepositTaxBracket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DirectDepositTaxBracket
 */
class DirectDepositBracketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'city_number' => (int) $this->city_number,
            'is_fallback' => (int) $this->city_number === 0,
            'rates' => collect(DirectDepositTaxBracket::rateFields())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
        ];
    }
}
