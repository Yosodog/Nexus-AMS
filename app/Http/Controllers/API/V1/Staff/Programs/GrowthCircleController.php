<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Programs\GrowthCircleHistoryRequest;
use App\Http\Resources\API\V1\Staff\Programs\GrowthCircleDistributionResource;
use App\Http\Resources\API\V1\Staff\Programs\GrowthCircleEnrollmentResource;
use App\Models\Nation;
use App\Services\GrowthCircleAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Growth Circles oversight. Reads and actions go through GrowthCircleAdminService,
 * the same code the admin pages use.
 */
class GrowthCircleController extends ApiController
{
    public function __construct(private readonly GrowthCircleAdminService $growthCircleAdmin) {}

    public function index(): JsonResponse
    {
        return $this->ok([
            'enrollments' => GrowthCircleEnrollmentResource::collection($this->growthCircleAdmin->enrollmentRows())->resolve(),
        ]);
    }

    public function history(GrowthCircleHistoryRequest $request): AnonymousResourceCollection
    {
        $distributions = $this->growthCircleAdmin
            ->historyQuery($request->filters())
            ->paginate($this->perPage($request))
            ->withQueryString();

        return GrowthCircleDistributionResource::collection($distributions);
    }

    public function disenroll(Nation $nation): JsonResponse
    {
        $this->growthCircleAdmin->forceDisenroll($nation);

        return $this->ok([
            'nation_id' => (int) $nation->id,
            'enrolled' => false,
        ]);
    }

    public function reapplyBracket(Nation $nation): JsonResponse
    {
        if (! $this->growthCircleAdmin->reapplyBracket($nation)) {
            return $this->fail('Growth Circles tax bracket is not configured.', 'tax_bracket_not_configured');
        }

        return $this->ok([
            'nation_id' => (int) $nation->id,
            'queued' => true,
        ]);
    }
}
