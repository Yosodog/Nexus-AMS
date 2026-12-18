<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\API\V1\Staff\Programs\LotteryDrawingResource;
use App\Services\LotteryAdminService;
use Illuminate\Http\JsonResponse;

/**
 * Read-only view of the lottery, built from the same overview as the admin lottery page.
 * Changing the lottery configuration stays on the website.
 */
class LotteryController extends ApiController
{
    public function show(LotteryAdminService $lotteryAdmin): JsonResponse
    {
        $overview = $lotteryAdmin->overview();
        $currentDrawing = $overview['currentDrawing'];

        return $this->ok([
            'current_drawing' => $currentDrawing === null ? null : (new LotteryDrawingResource($currentDrawing))->resolve(),
            'next_drawing' => [
                'sales_enabled' => (bool) $overview['settings']['sales_enabled'],
                'ticket_price' => (float) $overview['nextTicketPrice'],
                'jackpot_percentage' => (float) $overview['nextJackpotPercentage'],
                'jackpot_contribution_per_ticket' => (float) $overview['nextJackpotContribution'],
                'max_tickets_per_purchase' => (int) $overview['settings']['max_tickets_per_purchase'],
                'max_tickets_per_nation' => (int) $overview['settings']['max_tickets_per_nation'],
                'max_spend_per_nation' => (float) $overview['nextNationSpendLimit'],
            ],
        ]);
    }
}
