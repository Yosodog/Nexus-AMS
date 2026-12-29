<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\Rebuilding\ApproveRebuildingRequest;
use App\Http\Requests\Admin\Rebuilding\DenyRebuildingRequest;
use App\Http\Requests\Admin\Rebuilding\MarkRebuildingIneligibleRequest;
use App\Http\Requests\Admin\Rebuilding\StoreRebuildingTierRequest;
use App\Http\Requests\Admin\Rebuilding\UpdateRebuildingTierRequest;
use App\Http\Requests\API\V1\Staff\Military\ListRebuildingRequestsRequest;
use App\Http\Requests\API\V1\Staff\Military\RefreshRebuildingEstimatesRequest;
use App\Http\Resources\API\V1\Staff\Military\RebuildingIneligibilityResource;
use App\Http\Resources\API\V1\Staff\Military\RebuildingRequestResource;
use App\Http\Resources\API\V1\Staff\Military\RebuildingTierResource;
use App\Models\RebuildingIneligibility;
use App\Models\RebuildingRequest;
use App\Models\RebuildingTier;
use App\Services\RebuildingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RebuildingController extends ApiController
{
    public function __construct(private readonly RebuildingService $rebuilding) {}

    /**
     * The current rebuilding cycle as the staff rebuilding page shows it.
     */
    public function index(Request $request): JsonResponse
    {
        $overview = $this->rebuilding->staffCycleOverview();

        return $this->ok([
            'cycle' => [
                'id' => (int) $overview['cycleId'],
                'enabled' => (bool) $overview['enabled'],
                'estimates_refreshed_at' => $overview['lastEstimateRefreshAt']?->toIso8601String(),
            ],
            'stats' => [
                'estimated_total' => (float) $overview['estimateTotal'],
                'estimated_nations' => (int) $overview['estimateCount'],
                'sent_total' => (float) $overview['totalSentThisCycle'],
                'estimated_but_unsent' => (float) $overview['estimatedButUnsent'],
                'pending_requests' => (int) $overview['pendingCount'],
                'approved_requests' => (int) $overview['approvedCount'],
                'denied_requests' => (int) $overview['deniedCount'],
                'approval_rate_percent' => round((float) $overview['approvalRate'], 2),
                'average_approved_payout' => round((float) $overview['averageApprovedPayout'], 2),
                'applicant_nations' => (int) $overview['applicantCount'],
                'vacation_mode_nations' => (int) $overview['vacationCount'],
                'ineligible_nations' => (int) $overview['ineligibleCount'],
            ],
            'tiers' => RebuildingTierResource::collection($overview['tiers'])->resolve($request),
            'pending_requests' => RebuildingRequestResource::collection($overview['pending'])->resolve($request),
            'ineligible' => RebuildingIneligibilityResource::collection($overview['ineligible'])->resolve($request),
            'nations' => $overview['nationRows']
                ->map(fn (array $row): array => [
                    'nation_id' => (int) $row['nation_id'],
                    'leader_name' => $row['leader_name'],
                    'city_count' => (int) $row['city_count'],
                    'estimated_amount' => (float) $row['estimated_amount'],
                    'status' => (string) $row['status'],
                    'is_applicant' => (bool) $row['is_applicant'],
                    'is_vacation_mode' => (bool) $row['is_vacation_mode'],
                    'is_ineligible' => (bool) $row['is_ineligible'],
                ])
                ->values(),
        ]);
    }

    /**
     * Rebuilding requests of the current cycle, newest first.
     */
    public function requests(ListRebuildingRequestsRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');
        $cycleId = $this->rebuilding->getCurrentCycleId();

        $requests = RebuildingRequest::query()
            ->where('cycle_id', $cycleId)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with(['nation', 'account', 'tier'])
            ->latest()
            ->latest('id')
            ->paginate($this->perPage($request));

        return RebuildingRequestResource::collection($requests)->additional([
            'meta' => ['cycle_id' => $cycleId],
        ]);
    }

    /**
     * Approve a pending request and credit the approved amount to the member's account.
     */
    public function approve(ApproveRebuildingRequest $request, RebuildingRequest $rebuildingRequest): RebuildingRequestResource
    {
        $this->rebuilding->approveRequest(
            $rebuildingRequest,
            $request->validated('approved_amount'),
            $request->validated('review_note'),
        );

        return new RebuildingRequestResource($rebuildingRequest->fresh(['nation', 'account', 'tier']));
    }

    public function deny(DenyRebuildingRequest $request, RebuildingRequest $rebuildingRequest): RebuildingRequestResource
    {
        $this->rebuilding->denyRequest(
            $rebuildingRequest,
            $request->validated('review_note'),
        );

        return new RebuildingRequestResource($rebuildingRequest->fresh(['nation', 'account', 'tier']));
    }

    public function storeTier(StoreRebuildingTierRequest $request): JsonResponse
    {
        $tier = RebuildingTier::query()->create($request->tierAttributes());

        return $this->created(new RebuildingTierResource($tier));
    }

    public function updateTier(UpdateRebuildingTierRequest $request, RebuildingTier $tier): RebuildingTierResource
    {
        $tier->update($request->tierAttributes());

        return new RebuildingTierResource($tier);
    }

    public function destroyTier(RebuildingTier $tier): JsonResponse
    {
        $id = (int) $tier->id;

        $tier->delete();

        return $this->ok(['id' => $id, 'deleted' => true]);
    }

    public function markIneligible(MarkRebuildingIneligibleRequest $request): JsonResponse
    {
        $record = $this->rebuilding->markIneligible(
            (int) $request->validated('nation_id'),
            $request->validated('reason'),
        );

        return $this->ok(
            new RebuildingIneligibilityResource($record->load('nation')),
            status: $record->wasRecentlyCreated ? JsonResponse::HTTP_CREATED : JsonResponse::HTTP_OK,
        );
    }

    public function clearIneligible(RebuildingIneligibility $ineligibility): JsonResponse
    {
        $id = (int) $ineligibility->id;

        $this->rebuilding->clearIneligible($id);

        return $this->ok(['id' => $id, 'deleted' => true]);
    }

    /**
     * Recalculate the estimated rebuilding cost of every eligible member nation.
     */
    public function refreshEstimates(RefreshRebuildingEstimatesRequest $request): JsonResponse
    {
        $cycleId = $request->validated('cycle_id');
        $cycleId = $cycleId === null ? null : (int) $cycleId;
        $count = $this->rebuilding->refreshCycleEstimates($cycleId);

        return $this->ok([
            'cycle_id' => $cycleId ?? $this->rebuilding->getCurrentCycleId(),
            'estimates' => $count,
        ]);
    }
}
