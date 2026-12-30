<?php

namespace App\Services\GrantRepayments;

use App\DataTransferObjects\GrantRepayments\FormerMemberDebt;
use App\Enums\GrantRepaymentProgram;
use App\Enums\LoanStatus;
use App\Models\GrantRepayment;
use App\Models\Loan;
use App\Models\Nation;
use App\Models\User;
use App\Services\AllianceMembershipService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who left while still owing the alliance: flagged grants plus loans that are still active.
 */
class FormerMemberDebtReport
{
    public function __construct(private readonly AllianceMembershipService $membershipService) {}

    /**
     * Former members with something outstanding, limited to what this staff member may view.
     *
     * @return Collection<int, FormerMemberDebt>
     */
    public function forStaff(User $user): Collection
    {
        $programs = $this->viewablePrograms($user);
        $canViewLoans = $user->can('view-loans');

        $repayments = $programs === []
            ? collect()
            : $this->outstandingRepayments($programs)->get()->groupBy('nation_id');
        $loans = $canViewLoans
            ? $this->activeLoans()
                ->where(fn (Builder $query) => $query
                    ->whereIn('nation_id', $repayments->keys())
                    ->orWhereNotIn('nation_id', $this->memberNationIds()))
                ->get()
                ->groupBy('nation_id')
            : collect();

        $nationIds = $repayments->keys()->merge($loans->keys())->unique();
        $nations = Nation::withTrashed()->with('alliance:id,name')->findMany($nationIds)->keyBy('id');

        return $nationIds
            ->map(fn (int $nationId): FormerMemberDebt => $this->debt(
                $nationId,
                $nations->get($nationId),
                $repayments->get($nationId, collect()),
                $loans->get($nationId, collect()),
            ))
            ->sortByDesc(fn (FormerMemberDebt $debt): int => $debt->detectedAt()?->getTimestamp() ?? 0)
            ->values();
    }

    public function forNation(Nation $nation): FormerMemberDebt
    {
        return $this->debt(
            (int) $nation->getKey(),
            $nation,
            $this->outstandingRepayments(GrantRepaymentProgram::cases())->where('nation_id', $nation->getKey())->get(),
            $this->activeLoans()->where('nation_id', $nation->getKey())->get(),
        );
    }

    /**
     * @return list<GrantRepaymentProgram>
     */
    public function viewablePrograms(User $user): array
    {
        return array_values(array_filter(
            GrantRepaymentProgram::cases(),
            fn (GrantRepaymentProgram $program): bool => $user->can($program->viewAbility()),
        ));
    }

    /**
     * @param  Collection<int, GrantRepayment>  $repayments
     * @param  Collection<int, Loan>  $loans
     */
    private function debt(int $nationId, ?Nation $nation, Collection $repayments, Collection $loans): FormerMemberDebt
    {
        return new FormerMemberDebt(
            nationId: $nationId,
            nation: $nation,
            repayments: $repayments->values(),
            loans: $loans->values(),
            isMember: $nation !== null
                && ! $nation->trashed()
                && $this->membershipService->contains($nation->alliance_id),
        );
    }

    /**
     * @param  list<GrantRepaymentProgram>  $programs
     * @return Builder<GrantRepayment>
     */
    private function outstandingRepayments(array $programs): Builder
    {
        return GrantRepayment::query()
            ->outstanding()
            ->whereIn('program', $programs)
            ->orderBy('stay_until')
            ->orderBy('id');
    }

    /**
     * @return Builder<Loan>
     */
    private function activeLoans(): Builder
    {
        return Loan::query()
            ->whereIn('status', LoanStatus::activeValues())
            ->where(fn (Builder $query) => $query
                ->where('remaining_balance', '>', 0)
                ->orWhere('accrued_interest_due', '>', 0))
            ->orderBy('id');
    }

    /**
     * @return Builder<Nation>
     */
    private function memberNationIds(): Builder
    {
        return Nation::query()
            ->whereIn('alliance_id', $this->membershipService->getAllianceIdsWithDisabledOffshores())
            ->select('id');
    }
}
