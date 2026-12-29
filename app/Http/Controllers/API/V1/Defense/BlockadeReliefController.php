<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\StoreBlockadeReliefRequest;
use App\Http\Resources\API\V1\Defense\BlockadeReliefRequestResource;
use App\Http\Resources\API\V1\Defense\WarResource;
use App\Models\BlockadeReliefRequest;
use App\Services\BlockadeRelief\BlockadeReliefService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockadeReliefController extends DefenseController
{
    /**
     * The caller's blockaded wars, their own relief requests, and the open requests they could take.
     */
    public function index(Request $request, BlockadeReliefService $service): JsonResponse
    {
        $user = $this->apiUser($request);

        return $this->ok([
            'blockaded_wars' => WarResource::collection($service->blockadedWarsFor($user))->resolve($request),
            'requests' => BlockadeReliefRequestResource::collection($service->requestsFor($user))->resolve($request),
            'available_requests' => BlockadeReliefRequestResource::collection($service->availableFor($user))->resolve($request),
        ]);
    }

    /**
     * Open a relief request for a war in which the caller is blockaded.
     */
    public function store(StoreBlockadeReliefRequest $request, BlockadeReliefService $service): JsonResponse
    {
        $data = $request->validated();

        $reliefRequest = $service->create(
            $this->apiUser($request),
            (int) $data['war_id'],
            $data['note'] ?? null,
            (int) ($data['deadline_hours'] ?? 6),
        );

        return (new BlockadeReliefRequestResource($reliefRequest))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Tell the alliance the caller will break the blockade.
     */
    public function claim(
        Request $request,
        BlockadeReliefRequest $blockadeReliefRequest,
        BlockadeReliefService $service,
    ): BlockadeReliefRequestResource {
        return new BlockadeReliefRequestResource($service->claim($blockadeReliefRequest, $this->apiUser($request)));
    }

    /**
     * Cancel one of the caller's own active relief requests.
     */
    public function cancel(
        Request $request,
        BlockadeReliefRequest $blockadeReliefRequest,
        BlockadeReliefService $service,
    ): BlockadeReliefRequestResource {
        $user = $this->apiUser($request);

        abort_unless(
            $user->nation_id !== null && (int) $blockadeReliefRequest->requester_nation_id === (int) $user->nation_id,
            Response::HTTP_NOT_FOUND,
        );

        return new BlockadeReliefRequestResource($service->cancel($blockadeReliefRequest, $user));
    }
}
