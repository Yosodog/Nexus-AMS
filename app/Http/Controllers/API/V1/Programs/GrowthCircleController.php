<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\EnrollGrowthCirclesRequest;
use App\Http\Resources\API\V1\Programs\GrowthCircleResource;
use App\Models\Account;
use App\Services\GrowthCircleService;
use App\Services\MemberProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GrowthCircleController extends ProgramApiController
{
    public function __construct(
        private readonly GrowthCircleService $growthCircles,
        private readonly MemberProgramService $memberPrograms,
    ) {}

    /**
     * Whether the caller's nation is enrolled in Growth Circles, whether it is eligible, and its recent distributions.
     */
    public function show(Request $request): GrowthCircleResource
    {
        return new GrowthCircleResource($this->memberPrograms->growthCircleStatus($this->nation($request)));
    }

    /**
     * Enroll in Growth Circles, or change the account distributions go to.
     */
    public function store(EnrollGrowthCirclesRequest $request): JsonResponse
    {
        $nation = $this->nation($request);
        $account = Account::findOrFail($request->validated()['account_id']);

        $this->growthCircles->enroll($nation, $account);

        return (new GrowthCircleResource($this->memberPrograms->growthCircleStatus($nation)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
