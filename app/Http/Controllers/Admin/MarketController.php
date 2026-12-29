<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMarketResourceRequest;
use App\Models\MarketResource;
use App\Services\MarketResourceAdminService;
use App\Services\MarketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MarketController extends Controller
{
    public function index(MarketService $marketService, MarketResourceAdminService $marketAdmin): View
    {
        Gate::authorize('view-market');

        $resources = $marketService->getMarketResources();
        $marketResources = $marketService->getMarketResourcePricing($resources);
        $overview = $marketService->getAdminMarketOverview();

        return view('admin.market.index', [
            'marketResources' => $marketResources,
            'marketLimits' => [
                'min_adjustment_percent' => MarketResource::MIN_ADJUSTMENT_PERCENT,
                'max_adjustment_percent' => MarketResource::MAX_ADJUSTMENT_PERCENT,
                'max_buy_cap_remaining' => MarketResource::MAX_BUY_CAP_REMAINING,
            ],
            'overview' => $overview,
            'recentTransactions' => $marketAdmin->recentTransactions(),
        ]);
    }

    public function toggle(MarketResource $marketResource, MarketResourceAdminService $marketAdmin): RedirectResponse
    {
        Gate::authorize('manage-market');

        $marketAdmin->toggle($marketResource);

        return redirect()->to($this->backToResources())->with([
            'alert-message' => 'Market resource status updated.',
            'alert-type' => 'success',
        ]);
    }

    public function update(UpdateMarketResourceRequest $request, MarketResource $marketResource, MarketResourceAdminService $marketAdmin): RedirectResponse
    {
        Gate::authorize('manage-market');

        $marketAdmin->update($marketResource, $request->validated());

        return redirect()->to($this->backToResources())->with([
            'alert-message' => 'Market resource updated.',
            'alert-type' => 'success',
        ]);
    }

    private function backToResources(): string
    {
        return url()->previous().'#market-resources';
    }
}
