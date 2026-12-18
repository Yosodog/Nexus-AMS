<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Exceptions\ProfitabilityContextUnavailable;
use App\Exceptions\ProfitabilityPricingUnavailable;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\RegenerateNationBuildRecommendationRequest;
use App\Http\Resources\API\V1\Member\BuildRecommendationResource;
use App\Services\AllianceMemberEligibilityService;
use App\Services\Audit\MemberAuditCenterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BuildRecommendationController extends ApiController
{
    public function __construct(
        private readonly AllianceMemberEligibilityService $eligibility,
        private readonly MemberAuditCenterService $auditCenter,
    ) {}

    /**
     * The caller's current city build recommendation.
     */
    public function show(Request $request): JsonResponse
    {
        $nation = $this->eligibility->nationFor($this->apiUser($request));
        ['recommendation' => $recommendation, 'pending' => $pending] = $this->auditCenter->buildRecommendation($nation);

        return $this->ok([
            'state' => match (true) {
                $recommendation !== null => 'ready',
                $pending => 'recalculating',
                default => 'not_generated',
            },
            'recommendation' => $recommendation === null
                ? null
                : (new BuildRecommendationResource($recommendation))->resolve($request),
        ]);
    }

    /**
     * Queue a fresh build recommendation for the caller's nation.
     */
    public function regenerate(RegenerateNationBuildRecommendationRequest $request): JsonResponse
    {
        $nation = $this->eligibility->nationFor($this->apiUser($request));

        try {
            $this->auditCenter->queueBuildRecommendationRefresh($nation);
        } catch (ProfitabilityPricingUnavailable|ProfitabilityContextUnavailable) {
            return $this->fail(
                'Build calculation inputs are temporarily unavailable. The current recommendation remains active.',
                'build_inputs_unavailable',
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        return $this->ok(['queued' => true], status: Response::HTTP_ACCEPTED);
    }
}
