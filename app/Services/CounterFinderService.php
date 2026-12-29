<?php

namespace App\Services;

use App\Enums\AlliancePositionEnum;
use App\Models\Nation;
use Illuminate\Support\Collection;

/**
 * Builds the counter finder roster shown to members with the view-wars permission.
 * The website and the public API both read it from here.
 */
class CounterFinderService
{
    public function __construct(
        private readonly NationMatchService $matchService,
        private readonly AllianceMembershipService $membershipService,
    ) {}

    public function findTarget(int $nationId): ?Nation
    {
        return Nation::with('military')->find($nationId);
    }

    /**
     * Every current member nation, without match scores.
     *
     * @return Collection<int, Nation>
     */
    public function roster(): Collection
    {
        return Nation::with('military')
            ->whereIn('alliance_id', $this->membershipService->getAllianceIds())
            ->whereIn('alliance_position', $this->memberPositions())
            ->get();
    }

    /**
     * Member nations outside vacation mode, scored against the target. Nations that can
     * declare on the target come first, best match first. Each nation gets `in_range`
     * and `match_score` attributes.
     *
     * @return Collection<int, Nation>
     */
    public function rosterAgainst(Nation $targetNation): Collection
    {
        $ourNations = Nation::with('military')
            ->whereIn('alliance_id', $this->membershipService->getAllianceIds())
            ->whereIn('alliance_position', $this->memberPositions())
            ->where('vacation_mode_turns', 0)
            ->get();

        return $ourNations->map(function ($nation) use ($targetNation) {
            if ($this->matchService->canAttack($nation, $targetNation)) {
                $nation->match_score = $this->matchService->score($nation, $targetNation);
                $nation->in_range = true;
            } else {
                $nation->match_score = null;
                $nation->in_range = false;
            }

            return $nation;
        })->sortBy(fn ($n) => ! $n->in_range)
            ->sortByDesc(fn ($n) => $n->match_score)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function memberPositions(): array
    {
        return [
            AlliancePositionEnum::MEMBER->value,
            AlliancePositionEnum::OFFICER->value,
            AlliancePositionEnum::HEIR->value,
            AlliancePositionEnum::LEADER->value,
        ];
    }
}
