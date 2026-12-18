<?php

namespace App\Services\Spy;

use App\Enums\SpyCampaignAllianceRole;
use App\Jobs\GenerateSpyAssignmentsJob;
use App\Models\Alliance;
use App\Models\SpyAssignment;
use App\Models\SpyCampaign;
use App\Models\SpyCampaignAlliance;
use App\Models\SpyRound;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages spy campaign lifecycle and related records.
 */
class SpyCampaignService
{
    /**
     * The query behind the staff campaign list: counts plus the rounds and assignments the list figures need.
     *
     * @return Builder<SpyCampaign>
     */
    public function listQuery(): Builder
    {
        return SpyCampaign::query()
            ->withCount(['rounds', 'assignments', 'alliances'])
            ->with(['rounds.assignments'])
            ->latest();
    }

    /**
     * The per-campaign figures shown on the staff campaign list. Expects a campaign loaded by listQuery().
     *
     * @return array{id: int, avg_odds: float, total_assignments: int, high_impact_ratio: float|int}
     */
    public function listStats(SpyCampaign $campaign): array
    {
        $latestRound = $campaign->rounds->sortByDesc('round_number')->first();
        $avgOdds = $latestRound?->assignments->avg('calculated_odds') ?? 0;
        $highImpactRatio = $latestRound?->assignments
            ->where('expected_impact', '>', 100)
            ->count() ?? 0;

        return [
            'id' => $campaign->id,
            'avg_odds' => round($avgOdds, 2),
            'total_assignments' => $campaign->assignments_count,
            'high_impact_ratio' => $campaign->assignments_count > 0
                ? round(($highImpactRatio / $campaign->assignments_count) * 100, 1)
                : 0,
        ];
    }

    /**
     * Loads a campaign the way the staff campaign page shows it and derives the latest-round figures.
     *
     * @return array{
     *     latestRound: SpyRound|null,
     *     oddsDistribution: Collection<int, mixed>,
     *     impactSeries: Collection<int, mixed>,
     *     slotUsage: array{attackers: mixed, defenders: mixed},
     *     topTargets: Collection<int, array{defender: string|null, impact: float|null, odds: float|null}>
     * }
     */
    public function campaignOverview(SpyCampaign $campaign): array
    {
        $campaign->load([
            'alliances.alliance',
            'rounds.assignments.attacker',
            'rounds.assignments.defender',
        ]);

        $latestRound = $campaign->rounds->sortByDesc('round_number')->first();

        $oddsDistribution = $latestRound?->assignments->pluck('calculated_odds')->values() ?? collect();
        $impactSeries = $latestRound?->assignments->pluck('expected_impact')->values() ?? collect();
        $slotUsage = $this->buildSlotUsage($latestRound?->assignments);
        $topTargets = $latestRound?->assignments
            ->sortByDesc('expected_impact')
            ->take(10)
            ->map(fn ($assignment) => [
                'defender' => $assignment->defender?->leader_name,
                'impact' => $assignment->expected_impact,
                'odds' => $assignment->calculated_odds,
            ]) ?? collect();

        return [
            'latestRound' => $latestRound,
            'oddsDistribution' => $oddsDistribution,
            'impactSeries' => $impactSeries,
            'slotUsage' => $slotUsage,
            'topTargets' => $topTargets,
        ];
    }

    /**
     * Loads a round the way the staff round page shows it and derives its odds figures.
     *
     * @return array{avgOdds: float|int, highOdds: int, lowOdds: int}
     */
    public function roundOverview(SpyRound $round): array
    {
        $round->load([
            'campaign',
            'assignments.attacker',
            'assignments.attacker.military',
            'assignments.defender',
            'assignments.defender.military',
        ]);

        return [
            'avgOdds' => $round->assignments->avg('calculated_odds') ?? 0,
            'highOdds' => $round->assignments->where('calculated_odds', '>=', 80)->count(),
            'lowOdds' => $round->assignments->where('low_odds_flag', true)->count(),
        ];
    }

    /**
     * Queue assignment generation for a round.
     */
    public function queueAssignmentGeneration(SpyRound $round): void
    {
        GenerateSpyAssignmentsJob::dispatch($round->id);
    }

    public function create(array $payload): SpyCampaign
    {
        return DB::transaction(function () use ($payload): SpyCampaign {
            $campaign = SpyCampaign::query()->create(Arr::only($payload, ['name', 'description', 'status', 'settings']));

            foreach ($payload['alliances'] ?? [] as $role => $ids) {
                $this->syncAlliances($campaign, (array) $ids, $role);
            }

            foreach ($payload['rounds'] ?? [] as $round) {
                $campaign->rounds()->create($round);
            }

            return $campaign->load('alliances', 'rounds');
        });
    }

    public function update(SpyCampaign $campaign, array $payload): SpyCampaign
    {
        return DB::transaction(function () use ($campaign, $payload): SpyCampaign {
            $campaign->update(Arr::only($payload, ['name', 'description', 'status', 'settings']));

            if (array_key_exists('alliances', $payload)) {
                foreach ($payload['alliances'] as $role => $ids) {
                    $this->syncAlliances($campaign, (array) $ids, $role);
                }
            }

            return $campaign->fresh(['alliances', 'rounds']);
        });
    }

    public function addAlliance(SpyCampaign $campaign, int $allianceId, SpyCampaignAllianceRole $role): SpyCampaignAlliance
    {
        $existingAlliance = $campaign->alliances()
            ->where('alliance_id', $allianceId)
            ->first();

        if ($existingAlliance !== null) {
            $existingRole = $existingAlliance->role instanceof SpyCampaignAllianceRole
                ? $existingAlliance->role->value
                : (string) $existingAlliance->role;

            if ($existingRole === $role->value) {
                throw ValidationException::withMessages([
                    'alliance_id' => 'That alliance is already in this campaign as '.$this->roleLabel($role->value).'.',
                ]);
            }

            throw ValidationException::withMessages([
                'alliance_id' => 'That alliance is already in this campaign as '.$this->roleLabel($existingRole).'. Remove it first to switch sides.',
            ]);
        }

        try {
            return $campaign->alliances()->create([
                'alliance_id' => $allianceId,
                'role' => $role,
            ]);
        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? null;

            if ($sqlState === '23000') {
                throw ValidationException::withMessages([
                    'alliance_id' => 'That alliance is already in this campaign.',
                ]);
            }

            throw $exception;
        }
    }

    public function removeAlliance(SpyCampaignAlliance $alliance): void
    {
        $alliance->delete();
    }

    public function addRound(SpyCampaign $campaign, array $payload): SpyRound
    {
        $nextNumber = $campaign->rounds()->max('round_number') + 1;

        return $campaign->rounds()->create([
            'round_number' => $payload['round_number'] ?? $nextNumber,
            'op_type' => $payload['op_type'],
            'min_success_chance' => $payload['min_success_chance'] ?? null,
            'status' => $payload['status'] ?? 'draft',
            'notes' => $payload['notes'] ?? null,
        ]);
    }

    /**
     * @param  array<int>  $ids
     */
    protected function syncAlliances(SpyCampaign $campaign, array $ids, string $role): void
    {
        $validRole = SpyCampaignAllianceRole::tryFrom($role)?->value ?? SpyCampaignAllianceRole::ALLY->value;

        $campaign->alliances()->where('role', $validRole)->delete();

        $alliances = Alliance::query()->whereIn('id', $ids)->pluck('id');

        foreach ($alliances as $id) {
            $campaign->alliances()->create([
                'alliance_id' => $id,
                'role' => $validRole,
            ]);
        }
    }

    /**
     * @param  Collection<int, SpyAssignment>|null  $assignments
     * @return array{attackers: mixed, defenders: mixed}
     */
    protected function buildSlotUsage(?Collection $assignments): array
    {
        if (! $assignments) {
            return ['attackers' => [], 'defenders' => []];
        }

        $attackers = $assignments->groupBy('attacker_nation_id')->map->count();
        $defenders = $assignments->groupBy('defender_nation_id')->map->count();

        return [
            'attackers' => $attackers,
            'defenders' => $defenders,
        ];
    }

    protected function roleLabel(string $role): string
    {
        return match ($role) {
            SpyCampaignAllianceRole::ALLY->value => 'an ally',
            SpyCampaignAllianceRole::ENEMY->value => 'an enemy',
            default => $role,
        };
    }
}
