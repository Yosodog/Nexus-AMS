<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RegenerateMemberBuildRecommendationRequest;
use App\Models\Nation;
use App\Services\CityBuildAuditAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CityBuildAuditController extends Controller
{
    private const MEMBERS_PER_PAGE = 25;

    public function __construct(private readonly CityBuildAuditAdminService $cityBuildAudits) {}

    public function index(Request $request): View
    {
        $this->authorize('view-audits');

        $search = trim((string) $request->query('search'));
        $members = $this->cityBuildAudits->paginateMembers($search, self::MEMBERS_PER_PAGE)->withQueryString();
        $audits = $this->cityBuildAudits->auditsFor($members->getCollection());

        return view('admin.audits.city-builds.index', [
            'members' => $members,
            'audits' => $audits,
            'search' => $search,
            'summary' => $this->cityBuildAudits->summarize($audits),
        ]);
    }

    public function regenerate(
        RegenerateMemberBuildRecommendationRequest $request,
        Nation $nation,
    ): RedirectResponse {
        abort_unless($this->cityBuildAudits->isEligibleNation($nation), 404);

        if (! $this->cityBuildAudits->queueForNation($nation, $request->user())) {
            return back()->with([
                'alert-message' => CityBuildAuditAdminService::NATION_INPUTS_UNAVAILABLE,
                'alert-type' => 'error',
            ]);
        }

        return back()->with([
            'alert-message' => "Build recommendation queued for {$nation->nation_name}.",
            'alert-type' => 'success',
        ]);
    }

    public function regenerateAll(RegenerateMemberBuildRecommendationRequest $request): RedirectResponse
    {
        $queued = $this->cityBuildAudits->queueForAll($request->user());

        if ($queued === null) {
            return back()->with([
                'alert-message' => CityBuildAuditAdminService::ALLIANCE_INPUTS_UNAVAILABLE,
                'alert-type' => 'error',
            ]);
        }

        return back()->with([
            'alert-message' => 'Queued build recommendations for '.$queued.' members.',
            'alert-type' => 'success',
        ]);
    }
}
