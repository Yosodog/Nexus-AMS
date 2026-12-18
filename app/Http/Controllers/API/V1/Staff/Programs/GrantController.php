<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Programs\StoreGrantRequest;
use App\Http\Requests\API\V1\Staff\Programs\UpdateGrantRequest;
use App\Http\Resources\API\V1\Staff\Programs\GrantResource;
use App\Models\Grants;
use App\Services\GrantProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Grant programs. Every write goes through GrantProgramService, the same code the admin page uses.
 */
class GrantController extends ApiController
{
    public function __construct(private readonly GrantProgramService $grantPrograms) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $grants = Grants::query()
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $grants->getCollection()->each(fn (Grants $grant): Grants => $this->grantPrograms->inspectForStaff($grant));

        return GrantResource::collection($grants);
    }

    public function show(Grants $grant): GrantResource
    {
        return new GrantResource($this->grantPrograms->inspectForStaff($grant));
    }

    public function store(StoreGrantRequest $request): JsonResponse
    {
        $grant = $this->grantPrograms->create($request->validated());

        return (new GrantResource($this->grantPrograms->inspectForStaff($grant->refresh())))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(UpdateGrantRequest $request, Grants $grant): GrantResource
    {
        $grant = $this->grantPrograms->update($grant, $request->validated());

        return new GrantResource($this->grantPrograms->inspectForStaff($grant->refresh()));
    }

    public function toggle(Grants $grant): GrantResource
    {
        $grant = $this->grantPrograms->toggle($grant);

        return new GrantResource($this->grantPrograms->inspectForStaff($grant->refresh()));
    }
}
