<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\RevokeMemberInactivityExceptionRequest;
use App\Http\Requests\Admin\StoreMemberInactivityExceptionRequest;
use App\Http\Requests\Admin\UpdateMemberInactivityExceptionRequest;
use App\Http\Resources\API\V1\Staff\People\MemberInactivityExceptionResource;
use App\Models\MemberInactivityException;
use App\Models\Nation;
use App\Services\MemberInactivityExceptionService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leave and inactivity exceptions. Uses the admin form requests (which run the exception policy:
 * `view-members` and `manage-member-exceptions` together) and the same service as the admin page.
 */
class MemberInactivityExceptionController extends ApiController
{
    public function store(
        StoreMemberInactivityExceptionRequest $request,
        Nation $nation,
        MemberInactivityExceptionService $service,
    ): JsonResponse {
        $exception = $service->create($nation, $this->apiUser($request), $request->validated());

        return $this->respond($exception, Response::HTTP_CREATED);
    }

    public function update(
        UpdateMemberInactivityExceptionRequest $request,
        Nation $nation,
        MemberInactivityException $memberInactivityException,
        MemberInactivityExceptionService $service,
    ): JsonResponse {
        $exception = $service->update($nation, $memberInactivityException, $this->apiUser($request), $request->validated());

        return $this->respond($exception);
    }

    public function destroy(
        RevokeMemberInactivityExceptionRequest $request,
        Nation $nation,
        MemberInactivityException $memberInactivityException,
        MemberInactivityExceptionService $service,
    ): JsonResponse {
        $exception = $service->revoke(
            $nation,
            $memberInactivityException,
            $this->apiUser($request),
            (string) $request->validated('revocation_reason'),
        );

        return $this->respond($exception);
    }

    private function respond(MemberInactivityException $exception, int $status = Response::HTTP_OK): JsonResponse
    {
        $exception->load(['approver:id,name', 'lastReviewer:id,name', 'revokedBy:id,name']);

        return (new MemberInactivityExceptionResource($exception))->response()->setStatusCode($status);
    }
}
