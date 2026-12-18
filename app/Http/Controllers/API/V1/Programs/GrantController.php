<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\ApplyGrantRequest;
use App\Http\Resources\API\V1\Programs\GrantApplicationResource;
use App\Http\Resources\API\V1\Programs\GrantDetailResource;
use App\Http\Resources\API\V1\Programs\GrantResource;
use App\Models\Grants;
use App\Services\MemberGrantService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class GrantController extends ProgramApiController
{
    public function __construct(private readonly MemberGrantService $memberGrants) {}

    /**
     * The grants the member navigation lists for the caller.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $grants = $this->memberGrants
            ->availableGrantsQuery($this->nation($request))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return GrantResource::collection($grants);
    }

    /**
     * One enabled grant with its requirements and how the caller's nation measures up.
     */
    public function show(Request $request, Grants $grant): GrantDetailResource
    {
        if (! $grant->is_enabled) {
            throw (new ModelNotFoundException)->setModel(Grants::class, [$grant->slug]);
        }

        $nation = $this->nation($request);

        return new GrantDetailResource(
            $grant,
            $this->memberGrants->eligibilityReport($grant, $nation),
            $this->memberGrants->hasApprovedApplication($grant, $nation),
            $this->memberGrants->applicationBlockers($grant, $nation),
        );
    }

    /**
     * The caller's grant applications, newest first.
     */
    public function applications(Request $request): AnonymousResourceCollection
    {
        $applications = $this->memberGrants
            ->historyQuery($this->nation($request))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return GrantApplicationResource::collection($applications);
    }

    /**
     * Apply for a grant, through the same checks as the grant page.
     */
    public function apply(ApplyGrantRequest $request, Grants $grant): JsonResponse
    {
        $application = $this->memberGrants->apply(
            $grant,
            $this->nation($request),
            (int) $request->validated('account_id'),
        );

        return (new GrantApplicationResource($application->fresh(['account'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
