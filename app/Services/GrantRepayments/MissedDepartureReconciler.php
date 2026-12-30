<?php

namespace App\Services\GrantRepayments;

use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentProgram;
use App\Exceptions\PWEntityDoesNotExist;
use App\GraphQL\Models\Nation as GraphQlNation;
use App\Models\Nation;
use App\Services\AllianceDepartureService;
use App\Services\AllianceMembershipService;
use App\Services\NationQueryService;
use App\Services\RuntimeCapabilities;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Safety net for departures the live alliance-change event never reported.
 *
 * That event only fires from the nation subscription. When a bulk sync or another refresh stores
 * the alliance change first, or the nation is deleted in game, nobody is told. This looks for paid
 * awards that are still inside their window but belong to someone who is no longer a member.
 */
class MissedDepartureReconciler
{
    public function __construct(
        private readonly GrantStayPolicy $stayPolicy,
        private readonly AllianceMembershipService $membershipService,
        private readonly AllianceDepartureService $departureService,
        private readonly RuntimeCapabilities $runtimeCapabilities,
    ) {}

    /**
     * @return array{processed: int, still_members: int, failed: int}
     */
    public function run(): array
    {
        $result = ['processed' => 0, 'still_members' => 0, 'failed' => 0];
        $ownAllianceIds = $this->membershipService->getAllianceIdsWithDisabledOffshores();

        if ($ownAllianceIds->isEmpty()) {
            Log::warning('Missed departure check skipped: no alliance is configured.');

            return $result;
        }

        foreach ($this->candidateNationIds($ownAllianceIds) as $nationId) {
            try {
                $nation = $this->confirmDeparted($nationId, $ownAllianceIds);

                if ($nation === null) {
                    $result['still_members']++;

                    continue;
                }

                $this->departureService->process($nation, null, DepartureDetection::ScheduledCheck);
                $result['processed']++;
            } catch (Throwable $exception) {
                $result['failed']++;

                Log::error('Missed departure check failed for a nation; it is retried on the next run.', [
                    'nation_id' => $nationId,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  Collection<int, int>  $ownAllianceIds
     * @return Collection<int, int>
     */
    private function candidateNationIds(Collection $ownAllianceIds): Collection
    {
        return collect($this->stayPolicy->requiredPrograms())
            ->flatMap(fn (GrantRepaymentProgram $program) => $this->stayPolicy->unflaggedAwards($program)
                ->whereNotIn('nation_id', Nation::query()->whereIn('alliance_id', $ownAllianceIds)->select('id'))
                ->distinct()
                ->pluck('nation_id'))
            ->map(fn ($nationId): int => (int) $nationId)
            ->unique()
            ->values();
    }

    /**
     * Ask the game before closing anyone's access, because the stored nation may be out of date.
     *
     * @param  Collection<int, int>  $ownAllianceIds
     */
    private function confirmDeparted(int $nationId, Collection $ownAllianceIds): ?Nation
    {
        try {
            $liveNation = $this->fetchNation($nationId);
        } catch (PWEntityDoesNotExist) {
            return Nation::withTrashed()->findOrFail($nationId);
        }

        $nation = $this->runtimeCapabilities->writesPublicWorld()
            ? Nation::updateFromAPI($liveNation)
            : Nation::withTrashed()->findOrFail($nationId);

        return $ownAllianceIds->contains((int) $liveNation->alliance_id) ? null : $nation;
    }

    protected function fetchNation(int $nationId): GraphQlNation
    {
        return NationQueryService::getNationById($nationId);
    }
}
