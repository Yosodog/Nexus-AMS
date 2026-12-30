<?php

namespace App\DataTransferObjects\GrantRepayments;

use App\Models\GrantRepayment;
use App\Models\Loan;
use App\Models\Nation;
use App\Services\PWHelperService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Everything one former member still owes the alliance.
 */
final readonly class FormerMemberDebt
{
    /**
     * @param  Collection<int, GrantRepayment>  $repayments
     * @param  Collection<int, Loan>  $loans
     */
    public function __construct(
        public int $nationId,
        public ?Nation $nation,
        public Collection $repayments,
        public Collection $loans,
        public bool $isMember,
    ) {}

    public function leaderName(): string
    {
        return $this->nation?->leader_name
            ?? $this->repayments->first()?->leader_name
            ?? 'Nation #'.$this->nationId;
    }

    public function nationName(): ?string
    {
        return $this->nation?->nation_name ?? $this->repayments->first()?->nation_name;
    }

    public function isDeleted(): bool
    {
        return $this->nation === null || $this->nation->trashed();
    }

    public function detectedAt(): ?CarbonInterface
    {
        return $this->repayments->max('detected_at');
    }

    /**
     * @return array<string, int> Non-zero totals in the standard resource order, money first.
     */
    public function grantTotals(): array
    {
        return self::sumAmounts($this->repayments->pluck('amounts'));
    }

    public function loanTotal(): float
    {
        return round($this->loans->sum(fn (Loan $loan): float => self::loanBalance($loan)), 2);
    }

    public static function loanBalance(Loan $loan): float
    {
        return round((float) $loan->remaining_balance + (float) $loan->accrued_interest_due, 2);
    }

    /**
     * @param  Collection<int, array<string, int>>  $amounts
     * @return array<string, int>
     */
    public static function sumAmounts(Collection $amounts): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [
                $resource => (int) $amounts->sum(fn (array $vector): int => (int) ($vector[$resource] ?? 0)),
            ])
            ->filter()
            ->all();
    }
}
