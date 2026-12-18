<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\LotteryDrawing;
use App\Services\LotteryRandomizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The weekly lottery page as data: the open drawing, the caller's limits and recent results.
 */
class LotteryOverviewResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LotteryDrawing $drawing */
        $drawing = $this->resource['drawing'];

        return [
            'drawing' => [
                'id' => $drawing->id,
                'status' => $drawing->status,
                'starts_at' => $this->isoDate($drawing->starts_at),
                'ends_at' => $this->isoDate($drawing->ends_at),
                'sales_enabled' => (bool) $drawing->sales_enabled,
                'ticket_price' => (float) $drawing->ticket_price,
                'jackpot_amount' => (float) $drawing->jackpot_amount,
                'rollover_amount' => (float) $drawing->rollover_amount,
                'jackpot_percent' => round($drawing->jackpot_basis_points / 100, 2),
                'jackpot_contribution_per_ticket' => (float) $drawing->jackpot_contribution_per_ticket,
                'tickets_sold' => (int) $drawing->ticket_count,
                'tickets_remaining' => (int) $this->resource['remaining_ticket_count'],
                'total_codes' => LotteryRandomizer::CODE_SPACE_SIZE,
                'max_tickets_per_purchase' => (int) $drawing->max_tickets_per_purchase,
                'max_tickets_per_nation' => (int) $drawing->max_tickets_per_nation,
            ],
            'my_ticket_count' => (int) $this->resource['my_ticket_count'],
            'nation_tickets_remaining' => (int) $this->resource['remaining_nation_ticket_count'],
            'recent_drawings' => $this->resource['recent_drawings']
                ->map(fn (LotteryDrawing $pastDrawing): array => [
                    'id' => $pastDrawing->id,
                    'ends_at' => $this->isoDate($pastDrawing->ends_at),
                    'drawn_at' => $this->isoDate($pastDrawing->drawn_at),
                    'winning_code' => $pastDrawing->winning_code,
                    'winner' => $pastDrawing->winningTicket === null
                        ? null
                        : ($pastDrawing->winningTicket->user?->nation?->leader_name
                            ?? $pastDrawing->winningTicket->user?->name
                            ?? 'Unknown member'),
                    'tickets_sold' => (int) $pastDrawing->ticket_count,
                    'jackpot_amount' => (float) $pastDrawing->jackpot_amount,
                ])
                ->values(),
        ];
    }
}
