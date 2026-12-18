<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\MemberTimelineRequest;
use App\Http\Requests\API\V1\Staff\People\ListMembersRequest;
use App\Http\Resources\API\V1\Staff\People\MemberDetailResource;
use App\Http\Resources\API\V1\Staff\People\MemberRosterResource;
use App\Models\Nation;
use App\Services\Admin\MemberTimeline\MemberTimelineService;
use App\Services\MemberInactivityExceptionService;
use App\Services\MemberStatsService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class MemberController extends ApiController
{
    /**
     * The member roster the admin members page shows, built by the same service with the same
     * permission flags, then filtered and paginated.
     */
    public function index(ListMembersRequest $request, MemberStatsService $statsService): AnonymousResourceCollection
    {
        $overview = $statsService->getOverviewData($this->apiUser($request));
        $can = [
            'accounts' => (bool) $overview['canViewAccounts'],
            'financial_reports' => (bool) $overview['canViewFinancialReports'],
            'military' => (bool) $overview['canViewMilitary'],
        ];
        $search = $request->searchTerm();
        $inactive = $request->inactiveFilter();

        $rows = collect($overview['members'])
            ->when($search !== '', fn ($members) => $members->filter(
                fn (array $row): bool => str_contains(mb_strtolower((string) $row['leader_name']), $search),
            ))
            ->when($inactive !== null, fn ($members) => $members->filter(
                fn (array $row): bool => (bool) $row['is_inactive'] === $inactive,
            ))
            ->sortBy('id')
            ->values();

        $perPage = $this->perPage($request);
        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->map(fn (array $row): array => ['row' => $row, 'can' => $can])->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return MemberRosterResource::collection($paginator)->additional([
            'meta' => [
                'summary' => [
                    'total_members' => (int) $overview['totalMembers'],
                    'total_cities' => (int) $overview['totalCities'],
                    'average_score' => (float) $overview['avgScore'],
                    'inactive_members' => collect($overview['members'])->where('is_inactive', true)->count(),
                ],
            ],
        ]);
    }

    /**
     * One nation's member page: stats, history and the sections the caller's permissions allow.
     */
    public function show(
        MemberTimelineRequest $request,
        Nation $nation,
        MemberStatsService $statsService,
        MemberTimelineService $timelineService,
        MemberInactivityExceptionService $exceptionService,
    ): MemberDetailResource {
        $viewer = $this->apiUser($request);
        $data = $statsService->getNationStats($nation, $viewer);
        $canManageMemberExceptions = $viewer->can('manage-member-exceptions');

        $data['canManageMemberExceptions'] = $canManageMemberExceptions;
        $data['memberInactivityExceptions'] = $canManageMemberExceptions
            ? $exceptionService->historyFor($nation)
            : collect();
        $data['memberTimeline'] = $timelineService->forNation($nation, $viewer, $request->timelineCategories());

        return new MemberDetailResource($data);
    }
}
