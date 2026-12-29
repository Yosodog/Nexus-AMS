<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\Raids\StoreNoRaidAllianceRequest;
use App\Http\Requests\Admin\Raids\UpdateRaidTopCapRequest;
use App\Http\Resources\API\V1\Staff\Military\NoRaidEntryResource;
use App\Http\Resources\API\V1\Staff\Military\RaidPredictionResource;
use App\Models\NoRaidList;
use App\Services\RaidAssessmentService;
use App\Services\RaidPolicyService;
use App\Services\Raids\RaidResultsReader;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RaidController extends ApiController
{
    public function __construct(private readonly RaidPolicyService $raidPolicy) {}

    /**
     * The raid rules the staff raids page shows: the top alliance cap and the no-raid list.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->policy($request));
    }

    public function storeNoRaid(StoreNoRaidAllianceRequest $request): JsonResponse
    {
        $entry = $this->raidPolicy->addNoRaidAlliance((int) $request->validated('alliance_id'));

        return $this->created(new NoRaidEntryResource($entry->load('alliance')));
    }

    public function destroyNoRaid(NoRaidList $noRaidEntry): JsonResponse
    {
        $this->raidPolicy->removeNoRaidEntry((int) $noRaidEntry->id);

        return $this->ok(['id' => (int) $noRaidEntry->id, 'deleted' => true]);
    }

    public function updateTopCap(UpdateRaidTopCapRequest $request): JsonResponse
    {
        $this->raidPolicy->updateTopCap((int) $request->validated('top_cap'));

        return $this->ok($this->policy($request));
    }

    /**
     * Raid prediction accuracy over the last 30 days plus the predictions themselves, newest first.
     */
    public function assessment(
        Request $request,
        RaidAssessmentService $assessment,
        RaidResultsReader $results,
    ): AnonymousResourceCollection {
        return RaidPredictionResource::collection($results->predictions()->paginate($this->perPage($request)))
            ->additional(['meta' => ['assessment' => $assessment->assess()]]);
    }

    /**
     * @return array{top_alliance_cap: int, no_raid_list: array<int, mixed>}
     */
    private function policy(Request $request): array
    {
        return [
            'top_alliance_cap' => SettingService::getTopRaidable(),
            'no_raid_list' => NoRaidEntryResource::collection(
                NoRaidList::orderBy('alliance_id')->with('alliance')->get()
            )->resolve($request),
        ];
    }
}
