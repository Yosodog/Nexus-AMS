<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Enums\ApplicationStatus;
use App\Exceptions\ApplicationException;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\People\ListApplicationsRequest;
use App\Http\Resources\API\V1\Staff\People\ApplicationResource;
use App\Models\Application;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ApplicationController extends ApiController
{
    /**
     * Applications, newest first. With `status=pending` the list is the review queue, oldest first,
     * in the order the admin page shows it.
     */
    public function index(ListApplicationsRequest $request): AnonymousResourceCollection
    {
        $status = $request->status();

        $applications = Application::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status->value))
            ->when($request->filled('nation_id'), fn ($query) => $query->where('nation_id', $request->integer('nation_id')))
            ->when(
                $status === ApplicationStatus::Pending,
                fn ($query) => $query->orderBy('created_at')->orderBy('id'),
                fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
            )
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ApplicationResource::collection($applications);
    }

    public function show(Application $application): ApplicationResource
    {
        $application->load([
            'messages' => fn ($query) => $query->orderBy('sent_at'),
        ]);

        return new ApplicationResource($application);
    }

    /**
     * Cancel a pending application through the same service call as the admin page, which
     * re-checks `manage-applications`, writes the audit log and syncs Discord.
     */
    public function cancel(Request $request, Application $application, ApplicationService $applicationService): JsonResponse|ApplicationResource
    {
        try {
            $application = $applicationService->cancel($application, $this->apiUser($request));
        } catch (ApplicationException $exception) {
            return $this->fail($exception->getMessage(), $exception->error, $exception->status);
        }

        return new ApplicationResource($application);
    }
}
