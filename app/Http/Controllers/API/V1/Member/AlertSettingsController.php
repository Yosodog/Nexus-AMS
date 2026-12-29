<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Alerts\UpdateAlertUserSettingsRequest;
use App\Http\Resources\API\V1\Member\AlertSettingsResource;
use App\Services\Alerts\AlertSubscriptionService;
use App\Services\Alerts\AlertUserSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertSettingsController extends ApiController
{
    public function __construct(
        private readonly AlertSubscriptionService $alerts,
        private readonly AlertUserSettingsService $settings,
    ) {}

    /**
     * The caller's alert delivery preferences.
     */
    public function show(Request $request): AlertSettingsResource
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        return new AlertSettingsResource($this->settings->current($user));
    }

    public function update(UpdateAlertUserSettingsRequest $request): JsonResponse
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        return $this->ok(
            (new AlertSettingsResource($this->settings->update($user, $request->validated())))->resolve($request),
        );
    }
}
