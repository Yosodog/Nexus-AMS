<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\WarAid\ApproveWarAidRequest;
use App\Http\Requests\API\V1\Staff\Military\ListWarAidRequestsRequest;
use App\Http\Resources\API\V1\Staff\Military\WarAidRequestResource;
use App\Models\WarAidRequest;
use App\Services\SettingService;
use App\Services\WarAidService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarAidController extends ApiController
{
    public function __construct(private readonly WarAidService $warAid) {}

    /**
     * War aid requests, newest first.
     */
    public function index(ListWarAidRequestsRequest $request): AnonymousResourceCollection
    {
        $status = $request->validated('status');

        $requests = WarAidRequest::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with(['nation', 'account'])
            ->latest()
            ->latest('id')
            ->paginate($this->perPage($request));

        return WarAidRequestResource::collection($requests)->additional([
            'meta' => [
                'enabled' => SettingService::isWarAidEnabled(),
                'pending_count' => $this->warAid->countPending(),
            ],
        ]);
    }

    /**
     * Approve a pending request and credit the approved amounts to the member's account.
     */
    public function approve(ApproveWarAidRequest $request, WarAidRequest $warAidRequest): WarAidRequestResource
    {
        $this->warAid->approveAidRequest($warAidRequest, $request->amountsFor($warAidRequest));

        return new WarAidRequestResource($warAidRequest->fresh(['nation', 'account']));
    }

    public function deny(WarAidRequest $warAidRequest): WarAidRequestResource
    {
        $this->warAid->denyAidRequest($warAidRequest);

        return new WarAidRequestResource($warAidRequest->fresh(['nation', 'account']));
    }
}
