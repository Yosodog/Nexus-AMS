<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\LotteryDrawing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The open lottery drawing with the figures the admin lottery page shows. The allocation seed
 * and anything else that could predict the winner are never included.
 *
 * @mixin LotteryDrawing
 */
class LotteryDrawingResource extends JsonResource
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
            'starts_at' => $this->iso($this->starts_at),
            'ends_at' => $this->iso($this->ends_at),
            'sales_enabled' => (bool) $this->sales_enabled,
            'ticket_price' => (float) $this->ticket_price,
            'ticket_count' => (int) $this->ticket_count,
            'jackpot_amount' => (float) $this->jackpot_amount,
            'rollover_amount' => (float) $this->rollover_amount,
            'jackpot_percentage' => $this->jackpot_basis_points / 100,
            'jackpot_contribution_per_ticket' => (float) $this->jackpot_contribution_per_ticket,
            'max_tickets_per_purchase' => (int) $this->max_tickets_per_purchase,
            'max_tickets_per_nation' => (int) $this->max_tickets_per_nation,
            'max_spend_per_nation' => (float) $this->ticket_price * (int) $this->max_tickets_per_nation,
        ];
    }
}
