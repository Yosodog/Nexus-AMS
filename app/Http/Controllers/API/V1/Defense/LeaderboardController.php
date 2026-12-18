<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\RaidingLeaderboardRequest;
use App\Http\Resources\API\V1\Defense\LeaderboardResource;
use App\Services\AllianceMemberEligibilityService;
use App\Services\LeaderboardDirectoryService;

class LeaderboardController extends DefenseController
{
    /**
     * The leaderboard directory, or one board's rankings.
     */
    public function show(
        AllianceMemberEligibilityService $memberEligibilityService,
        LeaderboardDirectoryService $leaderboardDirectoryService,
        RaidingLeaderboardRequest $request,
        ?string $board = null,
    ): LeaderboardResource {
        $viewerNation = $memberEligibilityService->nationFor($this->apiUser($request));
        $from = $request->string('from')->toString() ?: null;
        $to = $request->string('to')->toString() ?: null;

        return new LeaderboardResource([
            ...$leaderboardDirectoryService->getPageData($board, $from, $to, $viewerNation->id),
            'raidWindow' => $leaderboardDirectoryService->raidWindow($from, $to),
        ]);
    }

    /**
     * The raid performance board. Same data as `GET /leaderboards/raid-performance`.
     */
    public function raidPerformance(
        AllianceMemberEligibilityService $memberEligibilityService,
        LeaderboardDirectoryService $leaderboardDirectoryService,
        RaidingLeaderboardRequest $request,
    ): LeaderboardResource {
        return $this->show($memberEligibilityService, $leaderboardDirectoryService, $request, 'raid-performance');
    }
}
