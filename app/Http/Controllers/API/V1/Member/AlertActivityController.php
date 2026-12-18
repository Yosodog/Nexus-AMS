<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Alerts\IndexAlertActivityRequest;
use App\Http\Requests\Alerts\UpdateAlertActivityReadRequest;
use App\Http\Resources\API\V1\Member\AlertActivityResource;
use App\Models\AlertDelivery;
use App\Services\Alerts\AlertActivityService;
use App\Services\Alerts\AlertSubscriptionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class AlertActivityController extends ApiController
{
    public function __construct(
        private readonly AlertSubscriptionService $alerts,
        private readonly AlertActivityService $activity,
    ) {}

    /**
     * The caller's alert inbox, newest first, with the delivery receipts of each alert.
     */
    public function index(IndexAlertActivityRequest $request): JsonResponse
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        $page = $this->activity->forUser(
            $user,
            $request->integer('before_delivery_id') ?: null,
            $request->integer('limit', 30),
        );

        return $this->ok(
            AlertActivityResource::collection($page['items'])->resolve($request),
            ['next_cursor' => $page['next_cursor']],
        );
    }

    public function markRead(UpdateAlertActivityReadRequest $request, AlertDelivery $alertDelivery): JsonResponse
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        try {
            $delivery = $this->activity->markRead($user, $alertDelivery, $request->boolean('read'));
        } catch (AuthorizationException) {
            abort(Response::HTTP_NOT_FOUND, 'Alert activity not found.');
        }

        return $this->ok([
            'activity_id' => $delivery->id,
            'read_at' => $delivery->read_at?->toIso8601String(),
        ]);
    }
}
