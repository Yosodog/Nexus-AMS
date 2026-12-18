<?php

namespace App\Http\Resources\API\V1\Programs;

use App\DataTransferObjects\DirectDepositConfiguration;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositTaxBracket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation's Direct Deposit state. Wraps the array MemberProgramService::directDepositStatus() returns.
 */
class DirectDepositResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DirectDepositEnrollment|null $enrollment */
        $enrollment = $this->resource['enrollment'];
        /** @var DirectDepositConfiguration $configuration */
        $configuration = $this->resource['configuration'];
        /** @var DirectDepositTaxBracket|null $bracket */
        $bracket = $this->resource['bracket'];
        $available = $configuration->isAvailable();

        return [
            'available' => $available,
            'unavailable_reason' => $available
                ? null
                : ($configuration->unavailableReason ?? 'Direct Deposit is not configured for your alliance.'),
            'enrolled' => $enrollment !== null && $enrollment->account !== null,
            'disenrollment_pending' => $enrollment?->disenrollment_requested_at !== null,
            'growth_circles_enrolled' => (bool) $this->resource['growth_circles_enrolled'],
            'enrollment' => $enrollment === null ? null : [
                'account_id' => (int) $enrollment->account_id,
                'account' => $this->accountSummary($enrollment->account),
                'enrolled_at' => $this->isoDate($enrollment->enrolled_at),
                'disenrollment_requested_at' => $this->isoDate($enrollment->disenrollment_requested_at),
            ],
            'tax_bracket' => $bracket === null ? null : [
                'city_number' => (int) $bracket->city_number,
                'rates' => collect(DirectDepositTaxBracket::rateFields())
                    ->mapWithKeys(fn (string $field): array => [$field => (float) $bracket->{$field}])
                    ->all(),
            ],
        ];
    }
}
