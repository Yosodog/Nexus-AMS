<?php

namespace App\Services\Audit;

use App\Enums\AuditPriority;
use App\Exceptions\ProfitabilityContextUnavailable;
use App\Exceptions\ProfitabilityPricingUnavailable;
use App\Jobs\RefreshNationBuildRecommendationJob;
use App\Models\AuditResult;
use App\Models\AuditResultEvent;
use App\Models\Nation;
use App\Models\NationBuildRecommendation;
use App\Services\Economy\EconomyRules;
use App\Services\NationBuildRecommendationService;
use Illuminate\Support\Collection;

/**
 * What a member sees in the audit center: their current findings, their remediation history
 * and their build recommendation. Shared by the web page and the public API.
 */
class MemberAuditCenterService
{
    public const HISTORY_LIMIT = 25;

    public function __construct(
        private readonly AuditService $auditService,
        private readonly NationBuildRecommendationService $recommendationService,
    ) {}

    /**
     * @return list<AuditPriority>
     */
    public function priorityOrder(): array
    {
        return [
            AuditPriority::High,
            AuditPriority::Medium,
            AuditPriority::Low,
            AuditPriority::Info,
        ];
    }

    /**
     * Current nation and city findings, grouped by rule priority.
     *
     * @return Collection<string, Collection<int, AuditResult>>
     */
    public function findingsByPriority(Nation $nation): Collection
    {
        $violations = $this->auditService->getNationAndCityViolationsForNation($nation);

        return $violations['nation']
            ->concat($violations['cities'])
            ->groupBy(fn (AuditResult $result): string => $result->rule?->priority->value ?? AuditPriority::Info->value);
    }

    /**
     * @return Collection<int, AuditResultEvent>
     */
    public function remediationHistory(Nation $nation): Collection
    {
        return AuditResultEvent::query()
            ->with(['rule:id,name,priority', 'city:id,name'])
            ->where('nation_id', $nation->id)
            ->latest('occurred_at')
            ->limit(self::HISTORY_LIMIT)
            ->get();
    }

    /**
     * The stored build recommendation, hidden while it still comes from an older economy model.
     *
     * @return array{recommendation: NationBuildRecommendation|null, pending: bool}
     */
    public function buildRecommendation(Nation $nation): array
    {
        $recommendation = $nation->buildRecommendation;
        $pending = $recommendation !== null
            && $recommendation->model_version !== EconomyRules::MODEL_VERSION;

        return [
            'recommendation' => $pending ? null : $recommendation,
            'pending' => $pending,
        ];
    }

    /**
     * Queue a fresh build recommendation for the nation.
     *
     * @throws ProfitabilityPricingUnavailable
     * @throws ProfitabilityContextUnavailable
     */
    public function queueBuildRecommendationRefresh(Nation $nation): void
    {
        $prices = $this->recommendationService->getPriceSetForBatch();

        if ($prices->snapshotId === null) {
            throw new ProfitabilityPricingUnavailable;
        }

        $radiationSnapshot = $this->recommendationService->getRadiationSnapshotForBatch();
        $this->recommendationService->assertCalculationContextAvailable($nation, $radiationSnapshot);
        RefreshNationBuildRecommendationJob::dispatch(
            (int) $nation->id,
            $prices->snapshotId,
            $radiationSnapshot->id
        );
    }
}
