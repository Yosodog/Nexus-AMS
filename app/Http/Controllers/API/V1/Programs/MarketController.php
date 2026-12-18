<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\SellMarketRequest;
use App\Http\Resources\API\V1\Programs\MarketOverviewResource;
use App\Http\Resources\API\V1\Programs\MarketSaleResource;
use App\Models\Account;
use App\Services\MarketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MarketController extends ProgramApiController
{
    public function __construct(private readonly MarketService $market) {}

    /**
     * What the alliance market buys right now and the caller's recent sales.
     */
    public function show(Request $request): MarketOverviewResource|JsonResponse
    {
        $user = $this->apiUser($request);

        if (! $this->market->userCanViewMarket($user)) {
            return $this->fail(
                'The alliance market is available only to nations in the alliance.',
                'forbidden',
                Response::HTTP_FORBIDDEN,
            );
        }

        return new MarketOverviewResource([
            'resources' => $this->market->getEnabledMarketResourcesForUser(),
            'recent_sales' => $this->market->recentTransactionsFor($user),
        ]);
    }

    /**
     * Sell a resource from one of the caller's accounts to the alliance market.
     */
    public function sell(SellMarketRequest $request): JsonResponse
    {
        $account = Account::query()->findOrFail($request->integer('account_id'));

        $sale = $this->market->sell(
            $this->apiUser($request),
            $account,
            $request->string('resource')->toString(),
            (float) $request->input('amount'),
        );

        return (new MarketSaleResource($sale))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
