<?php

namespace App\Services\GrantRepayments;

use App\DataTransferObjects\GrantRepayments\GrantCommitment;
use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Nation;
use App\Services\AllianceMembershipService;
use App\Services\Settings\FinancePolicySettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The "stay for X days or pay the grant back" rule.
 *
 * Every award stores its own `stay_until` date when it is paid out, so changing the number of days
 * only affects later awards. Switching a program off keeps those dates but stops enforcing them.
 */
class GrantStayPolicy
{
    public function __construct(
        private readonly FinancePolicySettings $settings,
        private readonly AllianceMembershipService $membershipService,
    ) {}

    public function isRequired(GrantRepaymentProgram $program): bool
    {
        return $this->settings->isGrantRepaymentRequired($program);
    }

    public function days(GrantRepaymentProgram $program): int
    {
        return $this->settings->getGrantRepaymentDays($program);
    }

    /**
     * The number of days to show applicants, or null when the rule is off.
     */
    public function noticeDays(GrantRepaymentProgram $program): ?int
    {
        return $this->isRequired($program) ? $this->days($program) : null;
    }

    /**
     * @return list<GrantRepaymentProgram>
     */
    public function requiredPrograms(): array
    {
        return array_values(array_filter(
            GrantRepaymentProgram::cases(),
            fn (GrantRepaymentProgram $program): bool => $this->isRequired($program),
        ));
    }

    /**
     * The date to store on an award that is being paid out now, or null when the rule is off.
     */
    public function stayUntil(GrantRepaymentProgram $program, CarbonInterface $paidAt): ?CarbonImmutable
    {
        return $this->isRequired($program)
            ? CarbonImmutable::instance($paidAt)->addDays($this->days($program))
            : null;
    }

    /**
     * Save the rule for one program.
     *
     * @return int How many existing awards were given a date because $coverExisting was set.
     */
    public function update(GrantRepaymentProgram $program, bool $required, int $days, bool $coverExisting): int
    {
        return DB::transaction(function () use ($program, $required, $days, $coverExisting): int {
            $this->settings->setGrantRepaymentPolicy($program, $required, $days);

            return $required && $coverExisting ? $this->coverExistingAwards($program) : 0;
        });
    }

    /**
     * Awards that would have to be paid back if this nation left now, soonest to lift first.
     *
     * @return Collection<int, GrantCommitment>
     */
    public function commitmentsFor(Nation $nation): Collection
    {
        return collect($this->requiredPrograms())
            ->flatMap(fn (GrantRepaymentProgram $program) => $this->restrictedAwards($program)
                ->where('nation_id', $nation->getKey())
                ->whereDoesntHave('repayments', fn (Builder $query) => $query
                    ->where('active_key', 1)
                    ->where('status', '!=', GrantRepaymentStatus::Outstanding->value))
                ->get())
            ->map(fn (GrantApplication|CityGrantRequest $award): GrantCommitment => GrantCommitment::fromAward($award))
            ->sortBy(fn (GrantCommitment $commitment): int => $commitment->stayUntil->getTimestamp())
            ->values();
    }

    /**
     * Awards that are still inside their window and have no live repayment flag.
     *
     * @return Builder<GrantApplication>|Builder<CityGrantRequest>
     */
    public function unflaggedAwards(GrantRepaymentProgram $program): Builder
    {
        return $this->restrictedAwards($program)
            ->whereDoesntHave('repayments', fn (Builder $query) => $query->where('active_key', 1));
    }

    /**
     * @return Builder<GrantApplication>|Builder<CityGrantRequest>
     */
    private function restrictedAwards(GrantRepaymentProgram $program): Builder
    {
        return $this->approvedAwards($program)->where('stay_until', '>', now());
    }

    /**
     * @return Builder<GrantApplication>|Builder<CityGrantRequest>
     */
    private function approvedAwards(GrantRepaymentProgram $program): Builder
    {
        $query = match ($program) {
            GrantRepaymentProgram::Grant => GrantApplication::query()->with('grant:id,name'),
            GrantRepaymentProgram::CityGrant => CityGrantRequest::query(),
        };

        return $query->where('status', 'approved')->whereNotNull('approved_at');
    }

    /**
     * Only current members are covered, so switching the rule on never bills people who left earlier.
     */
    private function coverExistingAwards(GrantRepaymentProgram $program): int
    {
        $days = $this->days($program);
        $covered = 0;

        $this->approvedAwards($program)
            ->whereNull('stay_until')
            ->where('approved_at', '>', now()->subDays($days))
            ->whereIn('nation_id', Nation::query()
                ->whereIn('alliance_id', $this->membershipService->getAllianceIds())
                ->select('id'))
            ->chunkById(200, function (Collection $awards) use ($days, &$covered): void {
                foreach ($awards as $award) {
                    $award->stay_until = CarbonImmutable::parse($award->approved_at)->addDays($days);
                    $award->timestamps = false;
                    $award->save();
                    $covered++;
                }
            });

        return $covered;
    }
}
