<?php

namespace App\Http\Controllers\API\V1\Staff\Oversight;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\RegenerateMemberBuildRecommendationRequest;
use App\Http\Requests\API\V1\Staff\Oversight\ListCityBuildAuditsRequest;
use App\Http\Resources\API\V1\Staff\Oversight\CityBuildAuditResource;
use App\Models\Nation;
use App\Services\CityBuildAuditAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class CityBuildAuditController extends ApiController
{
    public function __construct(private readonly CityBuildAuditAdminService $cityBuildAudits) {}

    /**
     * Eligible members with each nation's city build audit. The summary covers the returned page.
     */
    public function index(ListCityBuildAuditsRequest $request): AnonymousResourceCollection
    {
        $members = $this->cityBuildAudits->paginateMembers($request->search(), $this->perPage($request));
        $audits = $this->cityBuildAudits->auditsFor($members->getCollection());

        return CityBuildAuditResource::collection($members->through(fn (Nation $nation): array => [
            'nation' => $nation,
            'audit' => $audits->get($nation->id),
        ]))->additional(['meta' => ['summary' => $this->cityBuildAudits->summarize($audits)]]);
    }

    /**
     * Queue a new build recommendation for one member nation.
     */
    public function regenerate(RegenerateMemberBuildRecommendationRequest $request, Nation $nation): JsonResponse
    {
        abort_unless($this->cityBuildAudits->isEligibleNation($nation), Response::HTTP_NOT_FOUND);

        if (! $this->cityBuildAudits->queueForNation($nation, $this->apiUser($request))) {
            return $this->fail(
                CityBuildAuditAdminService::NATION_INPUTS_UNAVAILABLE,
                'build_inputs_unavailable',
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        return $this->ok([
            'queued' => true,
            'nation_id' => (int) $nation->id,
            'message' => "Build recommendation queued for {$nation->nation_name}.",
        ], status: Response::HTTP_ACCEPTED);
    }

    /**
     * Queue new build recommendations for every eligible member.
     */
    public function regenerateAll(RegenerateMemberBuildRecommendationRequest $request): JsonResponse
    {
        $queued = $this->cityBuildAudits->queueForAll($this->apiUser($request));

        if ($queued === null) {
            return $this->fail(
                CityBuildAuditAdminService::ALLIANCE_INPUTS_UNAVAILABLE,
                'build_inputs_unavailable',
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        return $this->ok([
            'queued' => true,
            'members' => $queued,
            'message' => 'Queued build recommendations for '.$queued.' members.',
        ], status: Response::HTTP_ACCEPTED);
    }
}
