<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\Rebuilding\StoreRebuildingRequest;
use App\Http\Resources\API\V1\Defense\RebuildingRequestResource;
use App\Models\RebuildingRequest;
use App\Services\RebuildingService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RebuildingController extends DefenseController
{
    /**
     * The caller's rebuilding requests, with the current cycle and their payout estimate.
     */
    public function index(Request $request, RebuildingService $rebuildingService): AnonymousResourceCollection
    {
        $nation = $this->nation($request);
        $cycleId = $rebuildingService->getCurrentCycleId();
        $estimate = $rebuildingService->buildNationEstimate($nation, $cycleId);
        $tier = $estimate['tier'];

        $requests = RebuildingRequest::query()
            ->where('nation_id', $nation->id)
            ->latest()
            ->paginate($this->perPage($request));

        return RebuildingRequestResource::collection($requests)->additional([
            'meta' => [
                'enabled' => SettingService::isRebuildingEnabled(),
                'cycle_id' => $cycleId,
                'estimate' => [
                    'eligible' => (bool) $estimate['eligible'],
                    'reason' => $estimate['reason'],
                    'city_count' => (int) $estimate['city_count'],
                    'amount' => (float) $estimate['amount'],
                    'tier' => $tier === null ? null : [
                        'id' => (int) $tier->id,
                        'name' => $tier->name,
                        'target_infrastructure' => (float) $tier->target_infrastructure,
                    ],
                ],
            ],
        ]);
    }

    /**
     * Ask for the rebuilding payout for the current cycle.
     */
    public function store(StoreRebuildingRequest $request, RebuildingService $rebuildingService): JsonResponse
    {
        $rebuildingRequest = $rebuildingService->submitRequest($this->nation($request), $request->validated());

        return (new RebuildingRequestResource($rebuildingRequest->refresh()))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
