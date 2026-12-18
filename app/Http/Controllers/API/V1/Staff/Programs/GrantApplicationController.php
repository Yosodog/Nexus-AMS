<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\ApproveGrantApplicationRequest;
use App\Http\Requests\Admin\DenyGrantApplicationRequest;
use App\Http\Requests\API\V1\Staff\Programs\ListGrantApplicationsRequest;
use App\Http\Resources\API\V1\Staff\Programs\GrantApplicationResource;
use App\Models\GrantApplication;
use App\Services\GrantProgramService;
use App\Services\GrantService;
use App\Services\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * The grant review queue and history. Decisions run through GrantService, exactly like the admin page:
 * the approvals switch, the self-approval rule, eligibility re-checks, the payout and the audit log.
 */
class GrantApplicationController extends ApiController
{
    public function __construct(private readonly GrantProgramService $grantPrograms) {}

    public function index(ListGrantApplicationsRequest $request): AnonymousResourceCollection
    {
        $applications = $this->staffQuery()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->validated('status')))
            ->when($request->filled('grant_id'), fn ($query) => $query->where('grant_id', $request->integer('grant_id')))
            ->when($request->filled('nation_id'), fn ($query) => $query->where('nation_id', $request->integer('nation_id')))
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request), $this->columns($request))
            ->withQueryString();

        return GrantApplicationResource::collection($applications)->additional([
            'meta' => [
                'approvals_enabled' => SettingService::isGrantApprovalsEnabled(),
                'pending_count' => GrantService::countPending(),
            ],
        ]);
    }

    public function approve(ApproveGrantApplicationRequest $request, GrantApplication $application): JsonResponse|GrantApplicationResource
    {
        if ($application->status !== 'pending') {
            return $this->fail('Grant application is not pending.', 'not_pending');
        }

        GrantService::approveGrant($application, $request->decision());

        $application = $this->reload($request, $application);

        if ($application->status !== 'approved') {
            return $this->fail(
                "The grant application was not approved. Its status is now {$application->status}.",
                'not_approved',
                Response::HTTP_CONFLICT,
                ['status' => $application->status],
            );
        }

        return new GrantApplicationResource($application);
    }

    public function deny(DenyGrantApplicationRequest $request, GrantApplication $application): JsonResponse|GrantApplicationResource
    {
        if ($application->status !== 'pending') {
            return $this->fail('Grant application is not pending.', 'not_pending');
        }

        GrantService::denyGrant($application, $request->decision());

        return new GrantApplicationResource($this->reload($request, $application));
    }

    private function reload(Request $request, GrantApplication $application): GrantApplication
    {
        return $this->staffQuery()->findOrFail($application->id, $this->columns($request));
    }

    /**
     * @return Builder<GrantApplication>
     */
    private function staffQuery(): Builder
    {
        return GrantApplication::query()->with([
            'grant',
            'nation:id,leader_name,nation_name',
            'account:id,name',
            'reviewer:id,name',
        ]);
    }

    /**
     * The internal note is only selected for staff who manage grants, like the admin history table.
     *
     * @return list<string>
     */
    private function columns(Request $request): array
    {
        return $this->grantPrograms->staffApplicationColumns(
            $this->apiUser($request)->can('manage-grants')
        );
    }
}
