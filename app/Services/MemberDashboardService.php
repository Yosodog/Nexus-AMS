<?php

namespace App\Services;

use App\Models\Nation;

/**
 * Assembles everything the member dashboard shows, so the web page and the public API
 * read the same data.
 */
class MemberDashboardService
{
    public function __construct(
        private readonly NationDashboardService $dashboardService,
        private readonly MemberFinanceSummaryService $financeSummaryService,
        private readonly MemberDashboardAttentionService $attentionService,
        private readonly MemberInactivityExceptionEvaluator $exceptionEvaluator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forNation(Nation $nation): array
    {
        $dashboardData = $this->dashboardService->getDashboardData($nation);

        return array_merge(
            ['nation' => $nation],
            $dashboardData,
            $this->financeSummaryService->forNation($nation),
            $this->attentionService->forNation($nation, $dashboardData),
            ['memberInactivityExceptionEffects' => $this->exceptionEvaluator->memberVisibleEffectsForNation($nation)],
        );
    }
}
