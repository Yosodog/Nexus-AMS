<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Programs\StoreCityGrantRequest;
use App\Http\Requests\API\V1\Staff\Programs\UpdateCityGrantRequest;
use App\Http\Resources\API\V1\Staff\Programs\CityGrantResource;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Services\CityCostService;
use App\Services\CityGrantProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;

/**
 * City grant tiers. Writes go through CityGrantProgramService, the same code the admin page uses.
 */
class CityGrantController extends ApiController
{
    public function __construct(
        private readonly CityGrantProgramService $cityGrantPrograms,
        private readonly CityCostService $cityCostService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $grants = CityGrant::query()
            ->orderBy('city_number')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $pendingCountsByCity = CityGrantRequest::query()
            ->where('status', 'pending')
            ->whereIn('city_number', $grants->getCollection()->pluck('city_number')->filter()->all())
            ->get(['city_number'])
            ->countBy('city_number');

        $grants->getCollection()->each(fn (CityGrant $grant): CityGrant => $this->present($grant, $pendingCountsByCity));

        return CityGrantResource::collection($grants);
    }

    public function store(StoreCityGrantRequest $request): JsonResponse
    {
        $cityGrant = $this->cityGrantPrograms->create($request->validated());

        return (new CityGrantResource($this->present($cityGrant->refresh())))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(UpdateCityGrantRequest $request, CityGrant $city_grant): CityGrantResource
    {
        $cityGrant = $this->cityGrantPrograms->update($city_grant, $request->validated());

        return new CityGrantResource($this->present($cityGrant->refresh()));
    }

    /**
     * @param  Collection<int|string, int>|null  $pendingCountsByCity
     */
    private function present(CityGrant $grant, ?Collection $pendingCountsByCity = null): CityGrant
    {
        $pendingCount = $pendingCountsByCity === null
            ? CityGrantRequest::query()->where('status', 'pending')->where('city_number', $grant->city_number)->count()
            : (int) $pendingCountsByCity->get($grant->city_number, 0);

        $this->cityGrantPrograms->inspectForStaff($grant);
        $grant->setAttribute('estimated_amount', $this->cityCostService->calculateGrantAmount($grant));
        $grant->setAttribute('pending_requests', $pendingCount);

        return $grant;
    }
}
