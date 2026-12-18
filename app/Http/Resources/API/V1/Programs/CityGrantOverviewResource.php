<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The city grants page as data. Wraps the array MemberCityGrantService::overview() returns.
 */
class CityGrantOverviewResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $overview = $this->resource;
        $nextCityNumber = (int) $overview['nextCityNumber'];
        $amounts = $overview['grantAmounts'];
        $eligibility = $overview['nextEligibilityReport'];
        $grants = $overview['grants']->map(fn (CityGrant $grant): array => [
            'id' => $grant->id,
            'city_number' => (int) $grant->city_number,
            'description' => $grant->description,
            'grant_percent' => (float) $grant->grant_amount,
            'estimated_amount' => $this->nullableFloat($amounts[$grant->id] ?? null),
            'requirements_valid' => (bool) $grant->getAttribute('requirements_valid'),
            'requirements' => array_values((array) $grant->getAttribute('requirement_summary')),
            'is_next' => (int) $grant->city_number === $nextCityNumber,
        ])->values();

        return [
            'next_city_number' => $nextCityNumber,
            'city_average' => $this->nullableFloat($overview['cityAverage']),
            'city_average_updated_at' => $this->isoDate($overview['cityAverageUpdatedAt']),
            'has_pending_request' => $overview['grantRequests']
                ->contains(fn (CityGrantRequest $cityGrantRequest): bool => $cityGrantRequest->status === 'pending'),
            'next_grant' => $grants->firstWhere('is_next', true),
            'next_eligibility' => [
                'passes' => (bool) $eligibility['passes'],
                'failures' => array_values($eligibility['failures']),
                'requirements' => array_values($eligibility['summary']),
            ],
            'grants' => $grants,
            'requests' => CityGrantRequestResource::collection($overview['grantRequests']),
        ];
    }
}
