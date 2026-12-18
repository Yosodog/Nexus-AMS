<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Programs\ListCityGrantRequestsRequest;
use App\Http\Resources\API\V1\Staff\Programs\CityGrantRequestResource;
use App\Models\CityGrantRequest;
use App\Services\CityGrantService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * The city grant review queue and history. Decisions run through CityGrantService, exactly like the
 * admin page: the approvals switch, the self-approval rule, eligibility re-checks, the payout and the audit log.
 */
class CityGrantRequestController extends ApiController
{
    public function index(ListCityGrantRequestsRequest $request): AnonymousResourceCollection
    {
        $requests = CityGrantRequest::query()
            ->with('nation:id,leader_name,nation_name')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->validated('status')))
            ->when($request->filled('city_number'), fn ($query) => $query->where('city_number', $request->integer('city_number')))
            ->when($request->filled('nation_id'), fn ($query) => $query->where('nation_id', $request->integer('nation_id')))
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return CityGrantRequestResource::collection($requests)->additional([
            'meta' => [
                'approvals_enabled' => SettingService::isGrantApprovalsEnabled(),
                'pending_count' => CityGrantService::countPending(),
            ],
        ]);
    }

    public function approve(CityGrantRequest $grantRequest): JsonResponse|CityGrantRequestResource
    {
        if ($grantRequest->status != 'pending') {
            return $this->fail('Grant is not pending.', 'not_pending');
        }

        CityGrantService::approveGrant($grantRequest);

        $grantRequest = $this->reload($grantRequest);

        if ($grantRequest->status !== 'approved') {
            return $this->fail(
                "The city grant request was not approved. Its status is now {$grantRequest->status}.",
                'not_approved',
                Response::HTTP_CONFLICT,
                ['status' => $grantRequest->status],
            );
        }

        return new CityGrantRequestResource($grantRequest);
    }

    public function deny(CityGrantRequest $grantRequest): JsonResponse|CityGrantRequestResource
    {
        if ($grantRequest->status !== 'pending') {
            return $this->fail('Grant is not pending.', 'not_pending');
        }

        CityGrantService::denyGrant($grantRequest);

        return new CityGrantRequestResource($this->reload($grantRequest));
    }

    private function reload(CityGrantRequest $grantRequest): CityGrantRequest
    {
        return CityGrantRequest::query()
            ->with('nation:id,leader_name,nation_name')
            ->findOrFail($grantRequest->id);
    }
}
