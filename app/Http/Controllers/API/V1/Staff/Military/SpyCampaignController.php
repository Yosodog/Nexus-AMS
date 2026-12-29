<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Enums\SpyCampaignAllianceRole;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyCampaignAllianceRequest;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyCampaignRequest;
use App\Http\Requests\Admin\SpyCampaign\StoreSpyRoundRequest;
use App\Http\Requests\Admin\SpyCampaign\UpdateSpyCampaignRequest;
use App\Http\Resources\API\V1\Staff\Military\SpyAssignmentResource;
use App\Http\Resources\API\V1\Staff\Military\SpyCampaignAllianceResource;
use App\Http\Resources\API\V1\Staff\Military\SpyCampaignResource;
use App\Http\Resources\API\V1\Staff\Military\SpyRoundResource;
use App\Models\SpyCampaign;
use App\Models\SpyCampaignAlliance;
use App\Models\SpyRound;
use App\Services\Spy\SpyCampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class SpyCampaignController extends ApiController
{
    public function __construct(private readonly SpyCampaignService $campaigns) {}

    /**
     * Spy campaigns, newest first, with the counts and latest-round figures the staff list shows.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return SpyCampaignResource::collection(
            $this->campaigns->listQuery()->paginate($this->perPage($request))
        );
    }

    public function show(Request $request, SpyCampaign $spyCampaign): JsonResponse
    {
        return $this->ok($this->detail($request, $spyCampaign));
    }

    public function store(StoreSpyCampaignRequest $request): JsonResponse
    {
        $campaign = $this->campaigns->create($request->validated());

        return $this->created($this->detail($request, $campaign->refresh()));
    }

    public function update(UpdateSpyCampaignRequest $request, SpyCampaign $spyCampaign): JsonResponse
    {
        $campaign = $this->campaigns->update($spyCampaign, $request->validated());

        return $this->ok($this->detail($request, $campaign));
    }

    public function addAlliance(StoreSpyCampaignAllianceRequest $request, SpyCampaign $spyCampaign): JsonResponse
    {
        $data = $request->validated();

        $alliance = $this->campaigns->addAlliance(
            $spyCampaign,
            (int) $data['alliance_id'],
            SpyCampaignAllianceRole::from($data['role']),
        );

        return $this->created(new SpyCampaignAllianceResource($alliance->load('alliance')));
    }

    public function removeAlliance(SpyCampaign $spyCampaign, SpyCampaignAlliance $spyCampaignAlliance): JsonResponse
    {
        if ($spyCampaignAlliance->spy_campaign_id !== $spyCampaign->id) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $id = (int) $spyCampaignAlliance->id;

        $this->campaigns->removeAlliance($spyCampaignAlliance);

        return $this->ok(['id' => $id, 'deleted' => true]);
    }

    public function addRound(StoreSpyRoundRequest $request, SpyCampaign $spyCampaign): JsonResponse
    {
        $round = $this->campaigns->addRound($spyCampaign, $request->validated());

        return $this->created(new SpyRoundResource($round->refresh()->load('assignments')));
    }

    /**
     * One round with every assignment, as the staff round page shows it.
     */
    public function round(Request $request, SpyRound $spyRound): JsonResponse
    {
        $overview = $this->campaigns->roundOverview($spyRound);

        return $this->ok([
            ...(new SpyRoundResource($spyRound))->resolve($request),
            'campaign' => $spyRound->campaign === null ? null : [
                'id' => (int) $spyRound->campaign->id,
                'name' => $spyRound->campaign->name,
            ],
            'stats' => [
                'average_odds' => round((float) $overview['avgOdds'], 2),
                'high_odds_assignments' => (int) $overview['highOdds'],
                'low_odds_assignments' => (int) $overview['lowOdds'],
            ],
            'assignments' => SpyAssignmentResource::collection($spyRound->assignments)->resolve($request),
        ]);
    }

    /**
     * Queue assignment generation for a round.
     */
    public function generate(SpyRound $spyRound): JsonResponse
    {
        $this->campaigns->queueAssignmentGeneration($spyRound);

        return $this->ok(['spy_round_id' => (int) $spyRound->id, 'queued' => true], status: Response::HTTP_ACCEPTED);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Request $request, SpyCampaign $campaign): array
    {
        $overview = $this->campaigns->campaignOverview($campaign);
        $latestRound = $overview['latestRound'];

        return [
            ...(new SpyCampaignResource($campaign))->resolve($request),
            'alliances' => SpyCampaignAllianceResource::collection($campaign->alliances)->resolve($request),
            'rounds' => SpyRoundResource::collection($campaign->rounds->sortBy('round_number')->values())->resolve($request),
            'latest_round' => $latestRound === null ? null : [
                'id' => (int) $latestRound->id,
                'round_number' => (int) $latestRound->round_number,
                'odds' => $overview['oddsDistribution']->map(fn (mixed $odds): float => (float) $odds)->values(),
                'expected_impact' => $overview['impactSeries']->map(fn (mixed $impact): float => (float) $impact)->values(),
                'assignments_per_attacker' => $this->slotUsage($overview['slotUsage']['attackers']),
                'assignments_per_defender' => $this->slotUsage($overview['slotUsage']['defenders']),
                'top_targets' => $overview['topTargets']
                    ->map(fn (array $target): array => [
                        'defender_leader_name' => $target['defender'],
                        'expected_impact' => (float) $target['impact'],
                        'odds' => (float) $target['odds'],
                    ])
                    ->values(),
            ],
        ];
    }

    /**
     * @return array<int, array{nation_id: int, assignments: int}>
     */
    private function slotUsage(mixed $usage): array
    {
        return collect($usage)
            ->map(fn (mixed $count, int|string $nationId): array => ['nation_id' => (int) $nationId, 'assignments' => (int) $count])
            ->values()
            ->all();
    }
}
