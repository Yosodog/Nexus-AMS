<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation's Growth Circles state. Wraps the array MemberProgramService::growthCircleStatus() returns.
 */
class GrowthCircleResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GrowthCircleEnrollment|null $enrollment */
        $enrollment = $this->resource['enrollment'];
        $eligibility = $this->resource['eligibility'];
        $eligible = (bool) $eligibility['eligible'];

        return [
            'configured' => (bool) $this->resource['configured'],
            'enrolled' => $enrollment !== null,
            'paused' => $enrollment !== null && ! $eligible,
            'eligibility' => [
                'eligible' => $eligible,
                'reason' => $eligibility['reason'],
            ],
            'direct_deposit_enrolled' => (bool) $this->resource['direct_deposit_enrolled'],
            'enrollment' => $enrollment === null ? null : [
                'account_id' => (int) $enrollment->account_id,
                'account' => $this->accountSummary($enrollment->account),
                'enrolled_at' => $this->isoDate($enrollment->enrolled_at),
            ],
            'recent_distributions' => $this->resource['recent_distributions']
                ->map(fn (GrowthCircleDistribution $distribution): array => [
                    'cycle_date' => $distribution->cycle_date?->toDateString(),
                    'account_id' => (int) $distribution->account_id,
                    'resources' => collect(GrowthCircleDistribution::distributionResourceKeys())
                        ->mapWithKeys(fn (string $resource): array => [$resource => (float) $distribution->{$resource}])
                        ->all(),
                ])
                ->values(),
        ];
    }
}
