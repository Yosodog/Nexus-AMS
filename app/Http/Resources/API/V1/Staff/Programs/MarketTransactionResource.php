<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\MarketTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member sale to the alliance market, with the fields the admin market page lists.
 *
 * @mixin MarketTransaction
 */
class MarketTransactionResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seller = $this->user;
        $account = $this->account;

        return [
            'id' => $this->id,
            'resource' => $this->resource->getAttribute('resource'),
            'amount' => (float) $this->amount,
            'adjustment_percent' => (float) $this->adjustment_percent,
            'final_price' => (float) $this->final_price,
            'money_paid' => (float) $this->money_paid,
            'seller' => $seller === null ? null : [
                'id' => $seller->id,
                'name' => $seller->name,
            ],
            'nation_id' => $this->nation_id === null ? null : (int) $this->nation_id,
            'nation' => $this->nationSummary($this->nation),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
