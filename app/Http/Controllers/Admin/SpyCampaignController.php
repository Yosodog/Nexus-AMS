<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SpyCampaignAllianceRole;
use App\Enums\SpyOperationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyCampaignAllianceRequest;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyCampaignRequest;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyRoundRequest;
use App\Http\Requests\Admin\SpyCampaign\UpdateSpyCampaignRequest;
use App\Jobs\SendSpyAssignmentsNotificationJob;
use App\Models\SpyCampaign;
use App\Models\SpyCampaignAlliance;
use App\Models\SpyRound;
use App\Services\Spy\SpyCampaignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class SpyCampaignController extends Controller
{
    public function index(SpyCampaignService $service): View
    {
        $this->authorize('view-spies');

        $campaigns = $service->listQuery()->get();

        $stats = $campaigns->map(fn (SpyCampaign $campaign): array => $service->listStats($campaign));

        return view('admin.spy-campaigns.index', [
            'campaigns' => $campaigns,
            'stats' => $stats,
            'opTypes' => SpyOperationType::cases(),
        ]);
    }

    public function show(SpyCampaign $spyCampaign, SpyCampaignService $service): View
    {
        $this->authorize('view-spies');

        return view('admin.spy-campaigns.show', [
            'campaign' => $spyCampaign,
            ...$service->campaignOverview($spyCampaign),
            'opTypes' => SpyOperationType::cases(),
        ]);
    }

    public function store(StoreSpyCampaignRequest $request, SpyCampaignService $service): RedirectResponse
    {
        $this->authorize('manage-spies');

        $campaign = $service->create($request->validated());

        return Redirect::route('admin.spy-campaigns.show', $campaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Spy campaign created.');
    }

    public function update(
        UpdateSpyCampaignRequest $request,
        SpyCampaign $spyCampaign,
        SpyCampaignService $service
    ): RedirectResponse {
        $this->authorize('manage-spies');

        $service->update($spyCampaign, $request->validated());

        return $this->redirectToCampaignWithTab($request, $spyCampaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Campaign updated.');
    }

    public function addAlliance(StoreSpyCampaignAllianceRequest $request, SpyCampaign $spyCampaign, SpyCampaignService $service): RedirectResponse
    {
        $this->authorize('manage-spies');

        $data = $request->validated();

        $service->addAlliance($spyCampaign, (int) $data['alliance_id'], SpyCampaignAllianceRole::from($data['role']));

        return $this->redirectToCampaignWithTab($request, $spyCampaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Alliance added.');
    }

    public function removeAlliance(
        Request $request,
        SpyCampaign $spyCampaign,
        SpyCampaignAlliance $spyCampaignAlliance,
        SpyCampaignService $service
    ): RedirectResponse {
        $this->authorize('manage-spies');

        if ($spyCampaignAlliance->spy_campaign_id !== $spyCampaign->id) {
            abort(404);
        }

        $service->removeAlliance($spyCampaignAlliance);

        return $this->redirectToCampaignWithTab($request, $spyCampaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Alliance removed.');
    }

    public function addRound(StoreSpyRoundRequest $request, SpyCampaign $spyCampaign, SpyCampaignService $service): RedirectResponse
    {
        $this->authorize('manage-spies');

        $service->addRound($spyCampaign, $request->validated());

        return $this->redirectToCampaignWithTab($request, $spyCampaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Round added.');
    }

    public function generate(Request $request, SpyRound $spyRound, SpyCampaignService $service): RedirectResponse
    {
        $this->authorize('manage-spies');

        $service->queueAssignmentGeneration($spyRound);
        $campaign = $spyRound->campaign()->firstOrFail();

        return $this->redirectToCampaignWithTab($request, $campaign)
            ->with('alert-type', 'info')
            ->with('alert-message', 'Assignment generation queued.');
    }

    public function sendMessages(Request $request, SpyRound $spyRound): RedirectResponse
    {
        $this->authorize('manage-spies');

        $data = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        SendSpyAssignmentsNotificationJob::dispatch($spyRound->id, $data['message']);
        $campaign = $spyRound->campaign()->firstOrFail();

        return $this->redirectToCampaignWithTab($request, $campaign)
            ->with('alert-type', 'success')
            ->with('alert-message', 'Notifications queued.');
    }

    public function round(SpyRound $spyRound, SpyCampaignService $service): View
    {
        $this->authorize('view-spies');

        $overview = $service->roundOverview($spyRound);

        return view('admin.spy-campaigns.round', [
            'round' => $spyRound,
            'campaign' => $spyRound->campaign,
            'assignments' => $spyRound->assignments,
            ...$overview,
        ]);
    }

    protected function redirectToCampaignWithTab(Request $request, SpyCampaign $spyCampaign): RedirectResponse
    {
        $parameters = ['spyCampaign' => $spyCampaign];
        $activeTab = $this->resolveActiveTab($request);

        if ($activeTab !== null) {
            $parameters['tab'] = $activeTab;
        }

        return Redirect::route('admin.spy-campaigns.show', $parameters);
    }

    protected function resolveActiveTab(Request $request): ?string
    {
        $activeTab = $request->string('active_tab')->toString();

        if ($activeTab === '') {
            return null;
        }

        return in_array($activeTab, ['overview', 'rounds', 'alliances', 'settings'], true)
            ? $activeTab
            : null;
    }
}
