<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\StoreBeigeAlertAllianceRequest;
use App\Http\Resources\API\V1\Staff\Military\BeigeAlertAllianceResource;
use App\Models\BeigeAlertAlliance;
use App\Models\Nation;
use App\Services\BeigeAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BeigeAlertController extends ApiController
{
    public function __construct(private readonly BeigeAlertService $beigeAlerts) {}

    /**
     * The tracked alliances and beige nations the staff beige alerts page shows.
     */
    public function index(Request $request): JsonResponse
    {
        $overview = $this->beigeAlerts->staffOverview();
        /** @var CarbonImmutable $nextTurnChangeAt */
        $nextTurnChangeAt = $overview['nextTurnChangeAt'];

        return $this->ok([
            'enabled' => (bool) $overview['enabled'],
            'discord_channel_id' => $overview['channelId'] === '' ? null : (string) $overview['channelId'],
            'server_time' => $overview['serverNow']->toIso8601String(),
            'next_turn_change_at' => $nextTurnChangeAt->toIso8601String(),
            'stats' => [
                'tracked_alliances' => $overview['trackedAlliances']->count(),
                'beige_nations' => (int) $overview['totalBeigeNations'],
                'leaving_next_turn' => (int) $overview['nextTurnLeavers'],
                'average_score' => (float) $overview['avgScore'],
            ],
            'beige_turns_breakdown' => $overview['beigeTurnsBreakdown']
                ->map(fn (mixed $count, int|string $turns): array => ['beige_turns' => (int) $turns, 'nations' => (int) $count])
                ->values(),
            'tracked_alliances' => $overview['trackedAlliances']
                ->map(fn (BeigeAlertAlliance $tracked): array => [
                    ...(new BeigeAlertAllianceResource($tracked))->resolve($request),
                    'beige_nations' => (int) ($overview['beigeCounts'][$tracked->alliance_id] ?? 0),
                    'leaving_next_turn' => (int) ($overview['nextTurnCounts'][$tracked->alliance_id] ?? 0),
                ])
                ->values(),
            'beige_nations' => $overview['beigeNations']
                ->map(fn (Nation $nation): array => $this->beigeNation($nation, $nextTurnChangeAt))
                ->values(),
        ]);
    }

    public function storeAlliance(StoreBeigeAlertAllianceRequest $request): JsonResponse
    {
        $tracked = $this->beigeAlerts->trackAlliance((int) $request->validated('alliance_id'));

        return $this->created(new BeigeAlertAllianceResource($tracked->load('alliance')));
    }

    public function destroyAlliance(BeigeAlertAlliance $beigeAlertAlliance): JsonResponse
    {
        $id = (int) $beigeAlertAlliance->id;

        $this->beigeAlerts->untrackAlliance($beigeAlertAlliance);

        return $this->ok(['id' => $id, 'deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function beigeNation(Nation $nation, CarbonImmutable $nextTurnChangeAt): array
    {
        $beigeTurns = (int) $nation->beige_turns;
        $military = $nation->military;

        return [
            'nation_id' => (int) $nation->id,
            'leader_name' => $nation->leader_name,
            'nation_name' => $nation->nation_name,
            'alliance_id' => $nation->alliance_id === null ? null : (int) $nation->alliance_id,
            'alliance_name' => $nation->alliance?->name,
            'num_cities' => (int) $nation->num_cities,
            'score' => (float) $nation->score,
            'beige_turns' => $beigeTurns,
            'estimated_exit_at' => $nextTurnChangeAt->addHours(max(0, ($beigeTurns - 1) * 2))->toIso8601String(),
            'military' => $military === null ? null : [
                'soldiers' => (int) $military->soldiers,
                'tanks' => (int) $military->tanks,
                'aircraft' => (int) $military->aircraft,
                'ships' => (int) $military->ships,
            ],
        ];
    }
}
