<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\StoreWarAidRequest;
use App\Http\Resources\API\V1\Defense\WarAidRequestResource;
use App\Http\Resources\API\V1\Defense\WarResource;
use App\Models\War;
use App\Models\WarAidRequest;
use App\Services\SettingService;
use App\Services\WarAidService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WarAidController extends DefenseController
{
    /**
     * The caller's war aid requests, with their active wars and whether war aid is open.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $nation = $this->nation($request);

        $wars = War::query()
            ->where(function ($query) use ($nation): void {
                $query->where('att_id', $nation->id)
                    ->orWhere('def_id', $nation->id);
            })
            ->active()
            ->with(['attacker', 'defender'])
            ->get();

        $requests = WarAidRequest::query()
            ->where('nation_id', $nation->id)
            ->latest()
            ->paginate($this->perPage($request));

        return WarAidRequestResource::collection($requests)->additional([
            'meta' => [
                'enabled' => SettingService::isWarAidEnabled(),
                'has_pending_request' => WarAidRequest::query()
                    ->where('nation_id', $nation->id)
                    ->where('status', 'pending')
                    ->exists(),
                'active_wars' => WarResource::collection($wars)->resolve($request),
            ],
        ]);
    }

    /**
     * Ask for war aid into one of the caller's accounts.
     */
    public function store(Request $request, WarAidService $warAidService): JsonResponse
    {
        $nation = $this->nation($request);

        if (! SettingService::isWarAidEnabled()) {
            return $this->fail('War aid is currently disabled.', 'war_aid_disabled');
        }

        $data = app(StoreWarAidRequest::class)->validated();

        $warAidRequest = $warAidService->submitAidRequest($nation, $data);

        return (new WarAidRequestResource($warAidRequest->refresh()))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
