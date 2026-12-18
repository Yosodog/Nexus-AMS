<?php

namespace App\Services;

use App\Exceptions\ProfitabilityContextUnavailable;
use App\Exceptions\ProfitabilityPricingUnavailable;
use App\Jobs\RefreshBuildRecommendationBatchJob;
use App\Jobs\RefreshNationBuildRecommendationJob;
use App\Models\Nation;
use App\Models\User;
use App\Services\Economy\EconomyRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Staff tools for the member city build audit: the member list with each nation's audit and
 * the actions that queue new build recommendations. Shared by the admin page and the public API.
 */
class CityBuildAuditAdminService
{
    public const NATION_INPUTS_UNAVAILABLE = 'Build calculation inputs are temporarily unavailable. The current recommendation remains active.';

    public const ALLIANCE_INPUTS_UNAVAILABLE = 'Build calculation inputs are temporarily unavailable. Existing recommendations remain active.';

    public function __construct(
        private readonly CityBuildAuditService $cityBuildAuditService,
        private readonly NationBuildRecommendationService $recommendationService,
    ) {}

    /**
     * Eligible member nations with their cities and build recommendation, by nation name.
     *
     * @return LengthAwarePaginator<int, Nation>
     */
    public function paginateMembers(string $search, int $perPage): LengthAwarePaginator
    {
        return $this->memberQuery()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('nation_name', 'like', "%{$search}%")
                        ->orWhere('leader_name', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $query->orWhereKey((int) $search);
                    }
                });
            })
            ->orderBy('nation_name')
            ->paginate($perPage);
    }

    /**
     * The build audit of each nation, keyed by nation ID.
     *
     * @param  Collection<int, Nation>  $members
     * @return Collection<int, array<string, mixed>>
     */
    public function auditsFor(Collection $members): Collection
    {
        return $members->mapWithKeys(fn (Nation $nation): array => [
            $nation->id => $this->cityBuildAuditService->auditNation($nation),
        ]);
    }

    /**
     * Totals across a set of audits.
     *
     * @param  Collection<int, array<string, mixed>>  $audits
     * @return array{
     *     members: int,
     *     cities: int,
     *     matching_cities: int,
     *     cities_needing_changes: int,
     *     members_with_mixed_builds: int,
     *     missing_recommendations: int
     * }
     */
    public function summarize(Collection $audits): array
    {
        return [
            'members' => $audits->count(),
            'cities' => $audits->sum('city_count'),
            'matching_cities' => $audits->sum('matching_city_count'),
            'cities_needing_changes' => $audits->sum('cities_needing_changes'),
            'members_with_mixed_builds' => $audits->where('has_different_city_builds', true)->count(),
            'missing_recommendations' => $audits->whereIn('recommendation_status', ['missing', 'outdated'])->count(),
        ];
    }

    public function isEligibleNation(Nation $nation): bool
    {
        return $this->recommendationService->isEligibleNation($nation);
    }

    /**
     * Queue a new build recommendation for one nation.
     *
     * @return bool false when the calculation inputs are unavailable and nothing was queued
     */
    public function queueForNation(Nation $nation, ?User $actor): bool
    {
        try {
            [$marketPriceSnapshotId, $radiationSnapshotId] = $this->calculationInputs($nation);
            RefreshNationBuildRecommendationJob::dispatch(
                (int) $nation->id,
                $marketPriceSnapshotId,
                $radiationSnapshotId,
            );
        } catch (Throwable $exception) {
            Log::warning('Admin member build recommendation could not be queued', [
                'nation_id' => $nation->id,
                'actor_id' => $actor?->id,
                'exception' => $exception,
            ]);

            return false;
        }

        return true;
    }

    /**
     * Queue new build recommendations for every eligible member.
     *
     * @return int|null the number of members queued, or null when the calculation inputs are unavailable
     */
    public function queueForAll(?User $actor): ?int
    {
        try {
            $prices = $this->recommendationService->getPriceSetForBatch();

            if ($prices->snapshotId === null) {
                throw new ProfitabilityPricingUnavailable;
            }

            $radiationSnapshot = $this->recommendationService->getRadiationSnapshotForBatch();
            $nationIds = $this->recommendationService->eligibleNationIds();
            $this->recommendationService->assertBatchCalculationContextAvailable($nationIds, $radiationSnapshot);
            $this->recommendationService->pruneIneligibleRecommendations($nationIds);

            RefreshBuildRecommendationBatchJob::start(
                $nationIds,
                $prices->snapshotId,
                (int) $radiationSnapshot->id,
            );
        } catch (Throwable $exception) {
            Log::warning('Admin alliance build recommendations could not be queued', [
                'actor_id' => $actor?->id,
                'exception' => $exception,
            ]);

            return null;
        }

        return count($nationIds);
    }

    /** @return array{int, int} */
    private function calculationInputs(Nation $nation): array
    {
        $prices = $this->recommendationService->getPriceSetForBatch();

        if ($prices->snapshotId === null) {
            throw new ProfitabilityPricingUnavailable;
        }

        $radiationSnapshot = $this->recommendationService->getRadiationSnapshotForBatch();
        $this->recommendationService->assertCalculationContextAvailable($nation, $radiationSnapshot);

        if ($radiationSnapshot->id === null) {
            throw new ProfitabilityContextUnavailable('A persisted radiation snapshot is required.');
        }

        return [$prices->snapshotId, (int) $radiationSnapshot->id];
    }

    /** @return Builder<Nation> */
    private function memberQuery(): Builder
    {
        $query = Nation::query()
            ->select([
                'id',
                'alliance_id',
                'alliance_position',
                'vacation_mode_turns',
                'nation_name',
                'leader_name',
                'num_cities',
                'score',
                'treasure_income_modifier',
                'color_turn_bonus',
                'economy_context_synced_at',
                'updated_at',
            ])
            ->with([
                'cities' => fn ($query) => $query->select([
                    'id',
                    'nation_id',
                    'name',
                    'infrastructure',
                    'land',
                    'powered',
                    ...EconomyRules::BUILD_FIELDS,
                ])->orderBy('id'),
                'buildRecommendation',
            ]);

        return $this->recommendationService->applyEligibilityToQuery($query);
    }
}
