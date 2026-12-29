<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Enums\CityGrantFailureReason;
use App\Exceptions\CityGrantRequestException;
use App\Http\Requests\StoreCityGrantRequest;
use App\Http\Resources\API\V1\Programs\CityGrantOverviewResource;
use App\Http\Resources\API\V1\Programs\CityGrantRequestResource;
use App\Services\MemberCityGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CityGrantController extends ProgramApiController
{
    public function __construct(private readonly MemberCityGrantService $memberCityGrants) {}

    /**
     * The city grant tiers, the caller's next city and eligibility, and their past requests.
     */
    public function index(Request $request): CityGrantOverviewResource
    {
        return new CityGrantOverviewResource($this->memberCityGrants->overview($this->nation($request)));
    }

    /**
     * Request the grant for the caller's next city.
     */
    public function store(StoreCityGrantRequest $request): JsonResponse
    {
        try {
            $cityGrantRequest = $this->memberCityGrants->submitRequest(
                $this->nation($request),
                (int) $request->validated('account_id'),
            );
        } catch (CityGrantRequestException $exception) {
            return $this->fail(
                $this->memberCityGrants->failureMessage($exception->reason),
                'city_grant_'.$exception->reason->value,
                $exception->reason === CityGrantFailureReason::ExternalOutage
                    ? Response::HTTP_SERVICE_UNAVAILABLE
                    : Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return (new CityGrantRequestResource($cityGrantRequest->fresh()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
