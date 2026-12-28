<?php

namespace App\Http\Controllers\API\Discord;

use App\DataTransferObjects\Raids\RaidFinderFilters;
use App\Enums\SpyAssignmentStatus;
use App\Enums\SpyCampaignStatus;
use App\Enums\SpyRoundStatus;
use App\Http\Controllers\API\Discord\Concerns\DiscordApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\DiscordQueue;
use App\Models\SpyAssignment;
use App\Models\User;
use App\Models\War;
use App\Services\Discord\ApplicationDiscordStatusProjection;
use App\Services\Discord\DiscordWarCounterService;
use App\Services\RaidFinderService;
use App\Services\WarSimulator\WarSimulatorDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperationsController extends Controller
{
    use DiscordApiResponses;

    public function raids(Request $request, RaidFinderService $raidFinder): JsonResponse
    {
        $data = $request->validate([
            'nation_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', Rule::in(['value', 'cities', 'activity'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $actor = $this->actor($request);
        $nationId = (int) ($data['nation_id'] ?? $actor->nation_id);

        if ($nationId !== (int) $actor->nation_id && ! $actor->hasPermission('view-raids')) {
            return $this->discordError('nation_not_owned', 'Raid searches are limited to the actor nation.', 403);
        }

        $rows = collect($raidFinder->find($nationId, new RaidFinderFilters(limit: (int) ($data['limit'] ?? 20)))->rows);
        $rows = match ($data['sort'] ?? 'value') {
            'cities' => $rows->sortByDesc(fn (array $row): int => (int) $row['nation']['num_cities']),
            'activity' => $rows->sortByDesc(fn (array $row): string => (string) ($row['nation']['last_active'] ?? '')),
            default => $rows,
        };

        return $this->discordData($rows->map(function (array $row): array {
            $nation = $row['nation'];
            $allianceId = $nation['alliance']['id'] ?? null;

            return [
                'nation_id' => (int) $nation['id'],
                'nation_name' => (string) $nation['nation_name'],
                'leader_name' => (string) $nation['leader_name'],
                'alliance_id' => $allianceId,
                'alliance_name' => $nation['alliance']['name'] ?? null,
                'cities' => (int) $nation['num_cities'],
                'score' => (float) $nation['score'],
                'last_active' => $nation['last_active'],
                'estimated_value' => (int) $row['valuation']['expected_net'],
                'expected_range' => [(int) $row['valuation']['expected_net_low'], (int) $row['valuation']['expected_net_high']],
                'confidence' => $row['valuation']['confidence'],
                'defensive_wars' => (int) $nation['defensive_wars'],
                'military' => [
                    'soldiers' => (int) $nation['soldiers'],
                    'tanks' => (int) $nation['tanks'],
                    'aircraft' => (int) $nation['aircraft'],
                    'ships' => (int) $nation['ships'],
                ],
                'nation_url' => 'https://politicsandwar.com/nation/id='.$nation['id'],
                'alliance_url' => $allianceId ? 'https://politicsandwar.com/alliance/id='.$allianceId : null,
            ];
        })->values()->all());
    }

    public function wars(Request $request): JsonResponse
    {
        $nationId = $this->actor($request)->nation_id;
        $wars = War::query()
            ->active()
            ->where(fn ($query) => $query->where('att_id', $nationId)->orWhere('def_id', $nationId))
            ->with(['attacker:id,nation_name,leader_name,alliance_id', 'defender:id,nation_name,leader_name,alliance_id'])
            ->orderByDesc('date')
            ->get();

        return $this->discordData($wars->map(fn (War $war): array => [
            'id' => $war->id,
            'role' => (int) $war->att_id === (int) $nationId ? 'attacker' : 'defender',
            'turns_left' => (int) $war->turns_left,
            'war_type' => $war->war_type,
            'attacker' => $this->nationSummary($war->attacker),
            'defender' => $this->nationSummary($war->defender),
            'war_url' => 'https://politicsandwar.com/nation/war/timeline/war='.$war->id,
        ])->all());
    }

    public function warCounter(Request $request, DiscordWarCounterService $counters): JsonResponse
    {
        $data = $request->validate(['nation_id' => ['required', 'integer', 'min:1']]);
        $guidance = $counters->guidance($this->actor($request), (int) $data['nation_id']);

        if ($guidance === null) {
            return $this->discordError(
                'counter_not_found',
                'No accessible active counter was found for that nation.',
                404,
                ['user_action' => 'Check the nation ID, or run /war assignments to see your own targets. Counter suggestions need permission to view wars.'],
            );
        }

        return $this->discordData(['items' => [$guidance]]);
    }

    public function warSimulation(Request $request, War $war, WarSimulatorDataService $dataService): JsonResponse
    {
        $actor = $this->actor($request);
        $isParticipant = in_array((int) $actor->nation_id, [(int) $war->att_id, (int) $war->def_id], true);
        if (! $isParticipant && ! $actor->hasPermission('view-raids')) {
            return $this->discordError('forbidden', 'You do not have permission to inspect this war.', 403);
        }

        $payload = $dataService->buildWarPayload($war);
        $attacker = data_get($payload, 'attacker.nation_name', 'Attacker');
        $defender = data_get($payload, 'defender.nation_name', 'Defender');

        return $this->discordData([
            'war_id' => $war->id,
            'summary' => sprintf(
                '%s vs %s · %s war · air: %s · ground: %s · blockade: %s',
                $attacker,
                $defender,
                data_get($payload, 'context.war_type', 'ordinary'),
                data_get($payload, 'context.air_superiority_owner', 'none'),
                data_get($payload, 'context.ground_control_owner', 'none'),
                data_get($payload, 'context.blockade_owner', 'none'),
            ),
            'context' => $payload['context'],
            'deep_link_path' => route('defense.simulators', ['war' => $war->id], absolute: false),
        ]);
    }

    public function spyAssignments(Request $request): JsonResponse
    {
        $assignments = SpyAssignment::query()
            ->where('attacker_nation_id', $this->actor($request)->nation_id)
            ->where('status', SpyAssignmentStatus::SENT->value)
            ->whereHas('round', fn ($query) => $query
                ->where('status', SpyRoundStatus::ASSIGNED->value)
                ->whereHas('campaign', fn ($campaignQuery) => $campaignQuery
                    ->where('status', SpyCampaignStatus::ACTIVE->value)))
            ->with(['round.campaign:id,name,status', 'defender:id,nation_name,leader_name,alliance_id'])
            ->latest()
            ->limit(100)
            ->get();

        return $this->discordData($assignments->map(fn (SpyAssignment $assignment): array => [
            'id' => $assignment->id,
            'status' => $assignment->status->value,
            'operation' => $assignment->op_type->value,
            'safety_level' => (int) $assignment->safety_level,
            'calculated_odds' => $assignment->calculated_odds,
            'target' => $this->nationSummary($assignment->defender),
            'campaign' => [
                'id' => $assignment->round?->campaign?->id,
                'name' => $assignment->round?->campaign?->name,
                'round' => $assignment->round?->round_number,
            ],
            'espionage_url' => 'https://politicsandwar.com/nation/espionage/eid='.$assignment->defender_nation_id,
        ])->all());
    }

    public function applications(
        Request $request,
        ApplicationDiscordStatusProjection $statusProjection,
    ): JsonResponse {
        $actor = $this->actor($request);
        $discordId = $request->attributes->get('discord_account')?->discord_id;
        $applications = Application::query()
            ->where(function ($query) use ($actor, $discordId): void {
                $query->where('nation_id', $actor->nation_id);
                if (is_string($discordId) && $discordId !== '') {
                    $query->orWhere('discord_user_id', $discordId);
                }
            })
            ->latest()
            ->limit(25)
            ->get();

        $queueIds = $applications->pluck('discord_reconcile_queue_id')
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values();
        $queues = $queueIds->isEmpty()
            ? collect()
            : DiscordQueue::query()->whereKey($queueIds->all())->get()->keyBy(
                fn (DiscordQueue $queue): string => (string) $queue->getKey(),
            );

        return $this->discordData($applications->map(fn (Application $application): array => [
            'id' => $application->id,
            'status' => $application->status->value,
            'created_at' => $application->created_at->toIso8601String(),
            'updated_at' => $application->updated_at->toIso8601String(),
            'deep_link_path' => route('apply.show', ['application' => $application->id], absolute: false),
            ...$statusProjection->forMember(
                $application,
                $queues->get($application->discord_reconcile_queue_id),
            ),
        ])->all());
    }

    private function nationSummary(?object $nation): ?array
    {
        return $nation ? [
            'id' => $nation->id,
            'nation_name' => $nation->nation_name,
            'leader_name' => $nation->leader_name,
            'alliance_id' => $nation->alliance_id,
            'nation_url' => 'https://politicsandwar.com/nation/id='.$nation->id,
        ] : null;
    }

    private function actor(Request $request): User
    {
        $actor = $request->attributes->get('discord_actor');
        abort_unless($actor instanceof User && $actor->nation !== null, 401, 'Discord actor context is missing.');

        return $actor;
    }
}
