<?php

namespace App\DataTransferObjects\GrantRepayments;

use App\Enums\GrantRepaymentProgram;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use Carbon\CarbonImmutable;

/**
 * A paid-out grant whose recipient has to stay until a given date or pay it back.
 */
final readonly class GrantCommitment
{
    /**
     * @param  array<string, int>  $amounts  Non-zero payout keyed by resource name, money included.
     */
    private function __construct(
        public GrantRepaymentProgram $program,
        public int $sourceId,
        public int $nationId,
        public string $label,
        public array $amounts,
        public CarbonImmutable $grantedAt,
        public CarbonImmutable $stayUntil,
    ) {}

    public static function fromAward(GrantApplication|CityGrantRequest $award): self
    {
        $isCityGrant = $award instanceof CityGrantRequest;

        return new self(
            program: $isCityGrant ? GrantRepaymentProgram::CityGrant : GrantRepaymentProgram::Grant,
            sourceId: (int) $award->getKey(),
            nationId: (int) $award->nation_id,
            label: $isCityGrant
                ? 'City #'.$award->city_number.' grant'
                : ($award->program_name_snapshot ?? $award->grant?->name ?? 'Grant #'.$award->grant_id),
            amounts: $isCityGrant
                ? ['money' => (int) $award->grant_amount]
                : collect(GrantApplication::PAYOUT_COLUMNS)
                    ->mapWithKeys(fn (string $resource): array => [$resource => (int) $award->{$resource}])
                    ->filter(fn (int $amount): bool => $amount > 0)
                    ->all(),
            grantedAt: CarbonImmutable::parse($award->approved_at),
            stayUntil: CarbonImmutable::parse($award->stay_until),
        );
    }
}
