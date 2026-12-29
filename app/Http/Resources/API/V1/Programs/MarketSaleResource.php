<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\MarketTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One sale of a resource to the alliance market.
 *
 * @mixin MarketTransaction
 */
class MarketSaleResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'resource' => $this->resource->getAttribute('resource'),
            'amount' => (float) $this->amount,
            'unit_price' => (float) $this->final_price,
            'adjustment_percent' => (float) $this->adjustment_percent,
            'money_paid' => (float) $this->money_paid,
            'account_id' => (int) $this->account_id,
            'sold_at' => $this->isoDate($this->created_at),
        ];
    }
}
