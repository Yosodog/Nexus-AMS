<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\API\V1\Programs\PurchaseLotteryTicketsRequest;
use App\Http\Resources\API\V1\Programs\LotteryOverviewResource;
use App\Http\Resources\API\V1\Programs\LotteryTicketResource;
use App\Models\Account;
use App\Models\LotteryDrawing;
use App\Models\LotteryTicket;
use App\Services\AllianceMemberEligibilityService;
use App\Services\LotteryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LotteryController extends ProgramApiController
{
    public function __construct(
        private readonly LotteryService $lottery,
        private readonly AllianceMemberEligibilityService $eligibility,
    ) {}

    /**
     * The open drawing, the caller's remaining limits and recent results.
     */
    public function show(Request $request): LotteryOverviewResource
    {
        $user = $this->apiUser($request);

        $this->eligibility->nationFor($user);

        $drawing = $this->lottery->currentDrawing();

        return new LotteryOverviewResource([
            'drawing' => $drawing,
            'my_ticket_count' => $this->lottery->memberTicketsQuery($user, $drawing)->count(),
            'remaining_ticket_count' => $this->lottery->remainingTicketCount($drawing),
            'remaining_nation_ticket_count' => $this->lottery->remainingNationTicketCount($drawing, $user->nation_id),
            'recent_drawings' => $this->lottery->recentDrawnDrawings(),
        ]);
    }

    /**
     * The caller's tickets in the open drawing, newest first.
     */
    public function tickets(Request $request): AnonymousResourceCollection
    {
        $user = $this->apiUser($request);

        $this->eligibility->nationFor($user);

        $drawing = $this->lottery->currentDrawing();
        $tickets = $this->lottery->memberTicketsQuery($user, $drawing)
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return LotteryTicketResource::collection($tickets)->additional([
            'meta' => ['drawing_id' => $drawing->id],
        ]);
    }

    /**
     * Buy tickets in the open drawing with money from one of the caller's accounts.
     */
    public function purchase(PurchaseLotteryTicketsRequest $request): JsonResponse
    {
        $account = Account::query()->findOrFail($request->integer('account_id'));
        $drawing = LotteryDrawing::query()->findOrFail($request->integer('drawing_id'));

        $tickets = $this->lottery->purchaseTickets(
            $this->apiUser($request),
            $account,
            $drawing,
            $request->integer('quantity'),
            $request->string('idempotency_key')->toString(),
            $request->ip(),
        );

        $tickets->each(fn (LotteryTicket $ticket) => $ticket->setRelation('account', $account));

        return $this->created([
            'drawing_id' => $drawing->id,
            'quantity' => $tickets->count(),
            'total_cost' => round((float) $tickets->sum(fn (LotteryTicket $ticket): float => (float) $ticket->price_paid), 2),
            'tickets' => LotteryTicketResource::collection($tickets),
        ]);
    }
}
