<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\API\V1\Defense\WarStatsRequest;
use App\Http\Resources\API\V1\Defense\WarStatsResource;
use App\Models\Nation;
use App\Services\AllianceMemberEligibilityService;
use App\Services\War\NationWarStatsService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class WarStatsController extends DefenseController
{
    /**
     * War statistics for the caller's nation, or for any nation a current member looks up.
     */
    public function show(
        WarStatsRequest $request,
        AllianceMemberEligibilityService $memberEligibilityService,
        NationWarStatsService $warStats,
    ): WarStatsResource|JsonResponse {
        $currentUserNation = $memberEligibilityService->nationFor($this->apiUser($request));
        $targetNationId = $request->integer('nation_id') ?: $currentUserNation->id;

        $targetNation = Nation::query()->find($targetNationId);

        if ($targetNation === null) {
            return $this->fail('Nation not found. Please check the ID and try again.', 'nation_not_found', Response::HTTP_NOT_FOUND);
        }

        [$from, $to] = $warStats->resolveWindow($request->date('from'), $request->date('to'));

        return new WarStatsResource([
            'nation' => $targetNation,
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'nation_id' => $targetNation->id,
                'is_self' => (int) $targetNationId === (int) $currentUserNation->id,
            ],
            'stats' => $warStats->build($targetNation, $from, $to),
        ]);
    }
}
