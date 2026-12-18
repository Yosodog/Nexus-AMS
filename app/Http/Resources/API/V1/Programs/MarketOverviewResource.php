<?php

namespace App\Http\Resources\API\V1\Programs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The alliance market page as data: what the alliance buys, at what price, and the caller's recent sales.
 */
class MarketOverviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'resources' => collect($this->resource['resources'])
                ->map(fn (array $resource): array => [
                    'resource' => (string) $resource['resource'],
                    'unit_price' => (float) $resource['final_price'],
                    'base_price' => (float) $resource['base_price'],
                    'adjustment_percent' => (float) $resource['adjustment_percent'],
                    'buy_cap_remaining' => (float) $resource['buy_cap_remaining'],
                    'sold_out' => (float) $resource['buy_cap_remaining'] <= 0,
                ])
                ->values(),
            'recent_sales' => MarketSaleResource::collection($this->resource['recent_sales']),
        ];
    }
}
