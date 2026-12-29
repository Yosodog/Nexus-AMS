<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\LotteryTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's lottery tickets.
 *
 * @mixin LotteryTicket
 */
class LotteryTicketResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'drawing_id' => (int) $this->lottery_drawing_id,
            'code' => $this->code,
            'price_paid' => (float) $this->price_paid,
            'jackpot_contribution' => (float) $this->jackpot_contribution,
            'account_id' => (int) $this->account_id,
            'account' => $this->accountSummary($this->relationLoaded('account') ? $this->account : null),
            'purchased_at' => $this->isoDate($this->created_at),
        ];
    }
}
