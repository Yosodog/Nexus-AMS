<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\UpdateMarketResourceRequest;
use App\Http\Resources\API\V1\Staff\Programs\MarketTransactionResource;
use App\Models\MarketResource;
use App\Services\MarketResourceAdminService;
use App\Services\MarketService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Alliance market administration. Writes go through MarketResourceAdminService,
 * the same code the admin page uses.
 */
class MarketController extends ApiController
{
    public function __construct(
        private readonly MarketService $marketService,
        private readonly MarketResourceAdminService $marketAdmin,
    ) {}

    public function index(): JsonResponse
    {
        $overview = $this->marketService->getAdminMarketOverview();

        return $this->ok([
            'resources' => $this->marketService->getMarketResourcePricing($this->marketService->getMarketResources()),
            'limits' => [
                'min_adjustment_percent' => MarketResource::MIN_ADJUSTMENT_PERCENT,
                'max_adjustment_percent' => MarketResource::MAX_ADJUSTMENT_PERCENT,
                'max_buy_cap_remaining' => MarketResource::MAX_BUY_CAP_REMAINING,
            ],
            'stats_30_days' => [
                'volume' => (float) $overview['stats']['volume'],
                'total_paid' => (float) $overview['stats']['total_paid'],
                'top_resource' => $overview['stats']['top_resource'],
                'top_resource_paid' => (float) $overview['stats']['top_resource_paid'],
                'total_remaining_cap' => (float) $overview['stats']['total_remaining_cap'],
            ],
            'recent_transactions' => MarketTransactionResource::collection($this->marketAdmin->recentTransactions())->resolve(),
        ]);
    }

    public function toggle(MarketResource $marketResource): JsonResponse
    {
        return $this->ok($this->describe($this->marketAdmin->toggle($marketResource)));
    }

    public function update(UpdateMarketResourceRequest $request, MarketResource $marketResource): JsonResponse
    {
        return $this->ok($this->describe($this->marketAdmin->update($marketResource, $request->validated())));
    }

    /**
     * One resource with its current price, in the same shape as the list.
     *
     * @return array<string, mixed>
     */
    private function describe(MarketResource $marketResource): array
    {
        return $this->marketService->getMarketResourcePricing(new Collection([$marketResource->refresh()]))[0];
    }
}
