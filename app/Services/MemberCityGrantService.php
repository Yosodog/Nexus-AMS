<?php

namespace App\Services;

use App\Enums\CityGrantFailureReason;
use App\Exceptions\CityGrantRequestException;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The member side of city grants: what the city grants page shows and how a request is
 * submitted. The website and the public API both go through this class.
 */
class MemberCityGrantService
{
    public function __construct(
        private readonly GrantRequirementService $requirements,
        private readonly CityCostService $cityCosts,
    ) {}

    /**
     * Everything the city grants page shows for a nation.
     *
     * Each grant gets its requirements normalized plus two extra attributes:
     * `requirements_valid` and `requirement_summary`.
     *
     * @return array{
     *     grants: Collection<int, CityGrant>,
     *     nextCityNumber: int,
     *     grantRequests: Collection<int, CityGrantRequest>,
     *     grantAmounts: \Illuminate\Support\Collection<int, float|null>,
     *     cityAverage: float|null,
     *     cityAverageUpdatedAt: Carbon|null,
     *     nextEligibilityReport: array{passes: bool, failures: array<int, string>, summary: array<int, string>}
     * }
     */
    public function overview(Nation $nation): array
    {
        $grants = CityGrant::query()
            ->where('enabled', true)
            ->orderBy('city_number')
            ->get();
        $nextCityNumber = $nation->num_cities + 1;
        $requirementService = $this->requirements;

        $grants->each(function (CityGrant $grant) use ($nation, $requirementService): void {
            $inspection = $requirementService->inspect($grant->requirements);

            if ($inspection['errors'] !== []) {
                Log::warning('City grant page encountered malformed stored requirements.', [
                    'city_grant_id' => $grant->id,
                    'city_number' => $grant->city_number,
                    'nation_id' => $nation->id,
                    'errors' => $inspection['errors'],
                ]);
            }

            $grant->requirements = $inspection['normalized'];
            $grant->setAttribute('requirements_valid', $inspection['errors'] === []);
            $grant->setAttribute(
                'requirement_summary',
                $inspection['errors'] === []
                    ? $requirementService->summarize($inspection['normalized'])
                    : ['City grant requirements are unavailable because the saved configuration is invalid.']
            );
        });

        $nextGrant = $grants->firstWhere('city_number', $nextCityNumber);
        $nextEligibilityReport = match (true) {
            $nextGrant === null => [
                'passes' => false,
                'failures' => ['No city grant is currently available for your next city.'],
                'summary' => [],
            ],
            ! $nextGrant->getAttribute('requirements_valid') => [
                'passes' => false,
                'failures' => ['This city grant has invalid eligibility requirements. Please contact an administrator.'],
                'summary' => $nextGrant->requirement_summary,
            ],
            default => $requirementService->evaluate($nextGrant->requirements, $nation),
        };
        $grantRequests = CityGrantRequest::where('nation_id', $nation->id)
            ->orderByDesc('city_number')
            ->orderBy('created_at', 'desc')
            ->get();
        $cityAverage = $this->cityCosts->getTop20Average();
        $cityAverageUpdatedAt = SettingService::getCityAverageUpdatedAt();
        $grantAmounts = $grants->mapWithKeys(
            fn (CityGrant $grant) => [$grant->id => $this->cityCosts->calculateGrantAmount($grant)]
        );

        return [
            'grants' => $grants,
            'nextCityNumber' => $nextCityNumber,
            'grantRequests' => $grantRequests,
            'grantAmounts' => $grantAmounts,
            'cityAverage' => $cityAverage,
            'cityAverageUpdatedAt' => $cityAverageUpdatedAt,
            'nextEligibilityReport' => $nextEligibilityReport,
        ];
    }

    /**
     * Request the grant for the nation's next city, paid into one of its own accounts.
     *
     * @throws CityGrantRequestException
     * @throws ModelNotFoundException when the account is not one of the nation's accounts
     */
    public function submitRequest(Nation $nation, int $accountId): CityGrantRequest
    {
        $account = $nation->accounts()->findOrFail($accountId);
        $cityGrant = CityGrantService::findGrantWithCityNum($nation->num_cities + 1);

        return CityGrantService::createRequest($cityGrant, $nation, $account->id);
    }

    /**
     * What to tell the member when a request is refused.
     */
    public function failureMessage(CityGrantFailureReason $reason): string
    {
        return match ($reason) {
            CityGrantFailureReason::Eligibility => 'You are not currently eligible for this city grant. Review the eligibility requirements shown on this page, correct any unmet items, and try again.',
            CityGrantFailureReason::Cooldown => 'Your city or project purchase cooldown is still active. Wait until the required turns have passed, refresh your nation data, and try again.',
            CityGrantFailureReason::PendingRequest => 'You already have a city grant request awaiting review. Wait for a decision before submitting another request.',
            CityGrantFailureReason::MissingAudit => 'A current nation audit is required for this city grant. Complete or refresh your audit, then try again.',
            CityGrantFailureReason::InsufficientData => 'There is not enough current nation data to verify this request. Refresh your nation data and try again; contact the economics team if the problem continues.',
            CityGrantFailureReason::PolicyLimit => 'This city grant is outside the currently available program limits or has already been used. Review the available grant tier shown on this page or contact the economics team.',
            CityGrantFailureReason::ExternalOutage => 'City-cost data is temporarily unavailable, so no request was submitted. Please try again later.',
        };
    }
}
