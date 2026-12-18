<?php

namespace App\Services;

use App\Models\LotteryDrawing;
use Illuminate\Database\Eloquent\Builder;

/**
 * What staff see about the lottery, shared by the admin page and the public API.
 */
class LotteryAdminService
{
    /**
     * The drawing that is open for ticket sales right now.
     *
     * @return Builder<LotteryDrawing>
     */
    public function currentDrawingQuery(): Builder
    {
        $now = now()->utc();

        return LotteryDrawing::query()
            ->where('status', LotteryDrawing::STATUS_OPEN)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->latest('starts_at');
    }

    /**
     * The open drawing and the configuration the next drawing will start with.
     *
     * @return array{
     *     currentDrawing: LotteryDrawing|null,
     *     settings: array{sales_enabled: bool, ticket_price_cents: int, jackpot_basis_points: int, max_tickets_per_purchase: int, max_tickets_per_nation: int},
     *     nextTicketPrice: int|float,
     *     nextJackpotPercentage: int|float,
     *     nextJackpotContribution: int|float,
     *     nextNationSpendLimit: int|float
     * }
     */
    public function overview(): array
    {
        $settings = SettingService::getLotterySettings();
        $nextContributionCents = LotteryService::jackpotContributionCents(
            $settings['ticket_price_cents'],
            $settings['jackpot_basis_points'],
        );

        return [
            'currentDrawing' => $this->currentDrawingQuery()->first(),
            'settings' => $settings,
            'nextTicketPrice' => $settings['ticket_price_cents'] / 100,
            'nextJackpotPercentage' => $settings['jackpot_basis_points'] / 100,
            'nextJackpotContribution' => $nextContributionCents / 100,
            'nextNationSpendLimit' => ($settings['ticket_price_cents'] * $settings['max_tickets_per_nation']) / 100,
        ];
    }
}
