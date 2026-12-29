<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\AllianceFinanceLedgerRequest;
use App\Http\Resources\API\V1\Staff\Finance\FinanceEntryResource;
use App\Services\Finance\AllianceFinanceLedgerReport;
use App\Services\Finance\AllianceFinanceService;
use App\Services\TaxDashboardService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends ApiController
{
    /**
     * The tax dashboard: the last 30 days of tax income, the trend and how fresh the data is.
     */
    public function taxes(Request $request, TaxDashboardService $dashboardService): JsonResponse
    {
        $dashboard = $dashboardService->getDashboard();

        $data = [
            'period' => [
                'starts_at' => $dashboard['period']['starts_at']->toIso8601String(),
                'ends_at' => $dashboard['period']['ends_at']->toIso8601String(),
                'record_count' => $dashboard['period']['record_count'],
                'total_money' => $dashboard['period']['total_money'],
                'average_daily_money' => $dashboard['period']['average_daily_money'],
                'resource_totals' => $dashboard['period']['resource_totals'],
                'latest_recorded_at' => $dashboard['period']['latest_recorded_at']?->toIso8601String(),
            ],
            'trend' => [
                'previous_starts_at' => $dashboard['trend']['previous_starts_at']->toIso8601String(),
                'previous_ends_at' => $dashboard['trend']['previous_ends_at']->toIso8601String(),
                'previous_money' => $dashboard['trend']['previous_money'],
                'delta_money' => $dashboard['trend']['delta_money'],
                'percent_change' => $dashboard['trend']['percent_change'],
                'direction' => $dashboard['trend']['direction'],
            ],
            'freshness' => [
                'status' => $dashboard['freshness']['status'],
                'oldest_successful_at' => $dashboard['freshness']['oldest_successful_at']?->toIso8601String(),
                'latest_attempted_at' => $dashboard['freshness']['latest_attempted_at']?->toIso8601String(),
                'expected_interval_minutes' => $dashboard['freshness']['expected_interval_minutes'],
                'stale_after_minutes' => $dashboard['freshness']['stale_after_minutes'],
                'exceptions' => array_map(static fn (array $exception): array => [
                    'alliance_id' => $exception['alliance_id'],
                    'type' => $exception['type'],
                    'message' => $exception['message'],
                    'occurred_at' => $exception['occurred_at']?->toIso8601String(),
                ], $dashboard['freshness']['exceptions']),
            ],
            'daily_resource_totals' => $dashboard['daily_resource_totals'],
        ];

        if ($this->apiUser($request)->can('view-financial-reports')) {
            $data['ledger_filters'] = $dashboard['ledger_filters'];
        }

        return $this->ok($data);
    }

    /**
     * The alliance finance ledger: filtered entries plus the totals and per-day series for the range.
     */
    public function ledger(
        AllianceFinanceLedgerRequest $request,
        AllianceFinanceService $financeService,
        AllianceFinanceLedgerReport $report,
    ): AnonymousResourceCollection {
        $filterBag = $report->resolveFilters($request->validated());
        $from = $filterBag['from'];
        $to = $filterBag['to'];
        $filters = $filterBag['filters'];

        $entries = $financeService->paginateEntries(
            $from,
            $to,
            $filters,
            $filterBag['sort'],
            $filterBag['sort_direction'],
            $this->perPage($request),
        );
        $entries->appends([...$filterBag['query'], 'per_page' => $this->perPage($request)]);

        $dateLabels = $report->enumerateDates($from, $to);
        $dailyNet = $report->buildDailyNet($financeService->getDailySummary($from, $to, $filters), $dateLabels);

        return FinanceEntryResource::collection($entries)->additional([
            'summary' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'filters' => $this->appliedFilters($filterBag),
                'totals' => $financeService->getTotals($from, $to, $filters),
                'daily' => $dailyNet->values()->all(),
                'best_day' => $dailyNet->sortByDesc('net')->first(),
                'worst_day' => $dailyNet->sortBy('net')->first(),
                'categories' => collect($report->buildCategoryDatasets(
                    $financeService->getDailyCategoryBreakdown($from, $to, $filters),
                    $dateLabels,
                ))->map(static fn (array $dataset): array => [
                    'key' => $dataset['key'],
                    'label' => $dataset['label'],
                    'total' => (float) array_sum($dataset['data']),
                    'daily' => array_combine($dateLabels, $dataset['data']),
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * Every ledger entry of one day that matches the filters.
     */
    public function day(
        AllianceFinanceLedgerRequest $request,
        string $date,
        AllianceFinanceService $financeService,
        AllianceFinanceLedgerReport $report,
    ): JsonResponse {
        $selectedDate = $this->parseDay($date);

        if ($selectedDate === null) {
            return $this->fail('The date must be a real calendar day in the YYYY-MM-DD format.', 'invalid_date', Response::HTTP_NOT_FOUND);
        }

        $filterBag = $report->resolveFilters($request->validated());
        $entries = $financeService->getEntriesForDate($selectedDate, $filterBag['filters']);

        return $this->ok([
            'date' => $selectedDate->toDateString(),
            'filters' => $this->appliedFilters($filterBag),
            'totals' => [
                'income' => (float) $entries->where('direction', 'income')->sum('money'),
                'expense' => (float) $entries->where('direction', 'expense')->sum('money'),
            ],
            'entries' => FinanceEntryResource::collection($entries)->resolve(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filterBag
     * @return array{direction: string, categories: list<string>, search: string|null, resource: string|null, sort: string, sort_direction: string}
     */
    private function appliedFilters(array $filterBag): array
    {
        return [
            'direction' => $filterBag['direction'],
            'categories' => array_values($filterBag['selected_categories']),
            'search' => $filterBag['search'],
            'resource' => $filterBag['resource'],
            'sort' => $filterBag['sort'],
            'sort_direction' => $filterBag['sort_direction'],
        ];
    }

    private function parseDay(string $date): ?CarbonInterface
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map(intval(...), explode('-', $date));

        return checkdate($month, $day, $year) ? Carbon::create($year, $month, $day)->startOfDay() : null;
    }
}
