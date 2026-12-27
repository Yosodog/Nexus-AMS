<?php

namespace App\Services\Discord;

use App\Domain\Milcom\Enums\AssignmentStatus;
use App\Domain\Milcom\Enums\OperationStatus;
use App\Domain\Milcom\Enums\OperationType;
use App\Models\MilcomAssignment;
use App\Models\MilcomObjective;
use App\Models\Nation;
use App\Models\User;
use App\Services\AllianceMemberEligibilityService;
use App\Services\NationMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the counter guidance returned to Discord's /war counter command.
 */
final readonly class DiscordWarCounterService
{
    private const SUGGESTION_LIMIT = 5;

    /** @var list<string> */
    private const COMMITTED_ASSIGNMENT_STATUSES = [
        AssignmentStatus::Approved->value,
        AssignmentStatus::Dispatched->value,
        AssignmentStatus::Engaged->value,
    ];

    public function __construct(
        private AllianceMemberEligibilityService $memberEligibility,
        private NationMatchService $matches,
    ) {}

    /**
     * Prefer the open Milcom objective the actor may see, then fall back to counter finder suggestions.
     *
     * @return array<string, mixed>|null
     */
    public function guidance(User $actor, int $targetNationId): ?array
    {
        return $this->activeCounter($actor, $targetNationId)
            ?? $this->suggestedCounter($actor, $targetNationId);
    }

    /** @return array<string, mixed>|null */
    private function activeCounter(User $actor, int $targetNationId): ?array
    {
        $canManage = Gate::forUser($actor)->allows('manage-war-room');
        $visibleStatuses = $canManage
            ? [AssignmentStatus::Proposed->value, ...self::COMMITTED_ASSIGNMENT_STATUSES]
            : self::COMMITTED_ASSIGNMENT_STATUSES;

        $objective = MilcomObjective::query()
            ->open()
            ->where('target_nation_id', $targetNationId)
            ->whereHas('operation', fn (Builder $operation) => $operation
                ->where('federation_action_required', false)
                ->whereNotIn('status', [
                    OperationStatus::Completed->value,
                    OperationStatus::Archived->value,
                ]))
            ->when(! $canManage, fn (Builder $query) => $query
                ->whereHas('assignments', fn (Builder $assignment) => $assignment
                    ->where('friendly_nation_id', $actor->nation_id)
                    ->whereIn('status', self::COMMITTED_ASSIGNMENT_STATUSES)))
            ->with([
                'operation:id,type',
                'target:id,nation_name,leader_name,alliance_id',
                'assignments' => fn ($query) => $query
                    ->whereIn('status', $visibleStatuses)
                    ->orderBy('rank')
                    ->orderBy('id'),
                'assignments.friendlyNation:id,nation_name,leader_name,alliance_id',
            ])
            ->latest('id')
            ->first();

        if (! $objective instanceof MilcomObjective) {
            return null;
        }

        return [
            'id' => (int) $objective->id,
            'status' => $objective->status->value,
            'type' => strtolower((string) $objective->war_type),
            'target' => $this->nationSummary($objective->target),
            'team_size' => (int) $objective->desired_team_depth,
            'assigned_nation_ids' => $objective->assignments
                ->reject(fn (MilcomAssignment $assignment): bool => $assignment->status === AssignmentStatus::Proposed)
                ->map(fn (MilcomAssignment $assignment): int => (int) $assignment->friendly_nation_id)
                ->values()
                ->all(),
            'recommended_nations' => $objective->assignments
                ->map(fn (MilcomAssignment $assignment): ?array => $this->nationSummary($assignment->friendlyNation))
                ->filter()
                ->values()
                ->all(),
            'deep_link_path' => $canManage ? $this->managerPath($objective) : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function suggestedCounter(User $actor, int $targetNationId): ?array
    {
        if (! Gate::forUser($actor)->allows('view-wars')
            || $actor->nation === null
            || ! $this->memberEligibility->isEligibleNation($actor->nation)) {
            return null;
        }

        $target = Nation::query()->with('military')->whereHas('military')->find($targetNationId);

        if (! $target instanceof Nation) {
            return null;
        }

        $candidates = $this->memberEligibility
            ->applyEligibilityToQuery(Nation::query())
            ->whereKeyNot($target->id)
            ->where('vacation_mode_turns', 0)
            ->whereHas('military')
            ->with('military')
            ->get();

        $suggestions = $this->matches->rankAgainstTarget($target, $candidates)
            ->filter(fn (Nation $nation): bool => $nation->match_score > 0)
            ->take(self::SUGGESTION_LIMIT)
            ->values();

        return [
            'id' => null,
            'status' => $suggestions->isEmpty() ? 'no_available_members' : 'suggested',
            'type' => null,
            'target' => $this->nationSummary($target),
            'team_size' => $suggestions->count(),
            'assigned_nation_ids' => [],
            'recommended_nations' => $suggestions
                ->map(fn (Nation $nation): array => [
                    ...$this->nationSummary($nation),
                    'match_score' => (int) $nation->match_score,
                ])
                ->all(),
            'deep_link_path' => route('defense.counters', ['nation' => $target->id], absolute: false),
        ];
    }

    private function managerPath(MilcomObjective $objective): string
    {
        return $objective->operation->type === OperationType::Plan
            ? route('admin.milcom.plans.show', ['operation' => $objective->operation_id], absolute: false)
            : route('admin.milcom.counters', ['objective' => $objective->id], absolute: false);
    }

    /** @return array{id: int, nation_name: string, leader_name: string, alliance_id: int|null, nation_url: string}|null */
    private function nationSummary(?Nation $nation): ?array
    {
        return $nation instanceof Nation ? [
            'id' => (int) $nation->id,
            'nation_name' => (string) $nation->nation_name,
            'leader_name' => (string) $nation->leader_name,
            'alliance_id' => $nation->alliance_id !== null ? (int) $nation->alliance_id : null,
            'nation_url' => 'https://politicsandwar.com/nation/id='.$nation->id,
        ] : null;
    }
}
