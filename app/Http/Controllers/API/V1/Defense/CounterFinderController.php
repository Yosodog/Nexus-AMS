<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Resources\API\V1\Defense\CounterNationResource;
use App\Services\AllianceMemberEligibilityService;
use App\Services\CounterFinderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CounterFinderController extends DefenseController
{
    /**
     * The member roster, optionally scored against a target nation.
     */
    public function index(
        Request $request,
        CounterFinderService $counterFinder,
        AllianceMemberEligibilityService $memberEligibilityService,
        ?int $nation = null,
    ): JsonResponse {
        $this->authorize('view-wars');
        $memberEligibilityService->nationFor($this->apiUser($request));

        if ($nation === null) {
            return $this->ok([
                'target' => null,
                'nations' => CounterNationResource::collection($counterFinder->roster())->resolve($request),
            ]);
        }

        $targetNation = $counterFinder->findTarget($nation);

        if ($targetNation === null) {
            return $this->fail('Target nation not found.', 'nation_not_found', Response::HTTP_NOT_FOUND);
        }

        return $this->ok([
            'target' => (new CounterNationResource($targetNation))->resolve($request),
            'nations' => CounterNationResource::collection($counterFinder->rosterAgainst($targetNation))->resolve($request),
        ]);
    }
}
