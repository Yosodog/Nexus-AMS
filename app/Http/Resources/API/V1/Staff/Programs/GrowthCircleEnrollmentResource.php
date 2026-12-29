<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of GrowthCircleAdminService::enrollmentRows(): the enrollment, its live eligibility,
 * the last distribution and the seven-day totals.
 */
class GrowthCircleEnrollmentResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var GrowthCircleEnrollment $enrollment */
        $enrollment = $this->resource['enrollment'];
        /** @var GrowthCircleDistribution|null $last */
        $last = $this->resource['last'];
        $account = $enrollment->account;

        return [
            'id' => $enrollment->id,
            'nation_id' => (int) $enrollment->nation_id,
            'nation' => $this->nationSummary($enrollment->nation),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
            'enrolled_at' => $this->iso($enrollment->enrolled_at),
            'eligible' => (bool) $this->resource['eligibility']['eligible'],
            'ineligible_reason' => $this->resource['eligibility']['reason'],
            'last_distribution' => $last === null ? null : [
                'cycle_date' => $last->cycle_date?->toDateString(),
                'resources' => $this->distributionResources($last),
            ],
            'seven_day_resources' => $this->resource['seven_day_resources'],
        ];
    }

    /**
     * @return array<string, float>
     */
    private function distributionResources(GrowthCircleDistribution $distribution): array
    {
        return collect(GrowthCircleDistribution::distributionResourceKeys())
            ->mapWithKeys(fn (string $resource): array => [$resource => (float) $distribution->{$resource}])
            ->all();
    }
}
