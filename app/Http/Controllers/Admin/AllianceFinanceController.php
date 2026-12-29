<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AllianceFinanceLedgerRequest;
use App\Services\Finance\AllianceFinanceLedgerReport;
use App\Services\Finance\AllianceFinanceService;
use App\Services\Finance\FinanceCategoryRegistry;
use App\Support\CsvExport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\View\View as ViewResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AllianceFinanceController extends Controller
{
    /**
     * Display the ledger dashboard.
     */
    public function index(
        AllianceFinanceLedgerRequest $request,
        AllianceFinanceService $financeService,
        FinanceCategoryRegistry $categoryRegistry,
        AllianceFinanceLedgerReport $report,
    ): View {
        $filterBag = $report->resolveFilters($request->validated());
        $from = $filterBag['from'];
        $to = $filterBag['to'];
        $filters = $filterBag['filters'];

        $dailySummary = $financeService->getDailySummary($from, $to, $filters);
        $categoryBreakdown = $financeService->getDailyCategoryBreakdown($from, $to, $filters);
        $totals = $financeService->getTotals($from, $to, $filters);
        $transactions = $financeService->paginateEntries(
            $from,
            $to,
            $filters,
            $filterBag['sort'],
            $filterBag['sort_direction'],
        );
        $transactions->appends($filterBag['query']);

        $dateLabels = $report->enumerateDates($from, $to);
        $dailyNet = $report->buildDailyNet($dailySummary, $dateLabels);
        $bestDay = $dailyNet->sortByDesc('net')->first();
        $worstDay = $dailyNet->sortBy('net')->first();

        $netChart = [
            'labels' => $dateLabels,
            'income' => $dailyNet->map(fn ($row) => $row['income'] ?? 0.0)->values()->all(),
            'expense' => $dailyNet->map(fn ($row) => $row['expense'] ?? 0.0)->values()->all(),
            'net' => $dailyNet->map(fn ($row) => $row['net'] ?? 0.0)->values()->all(),
        ];

        $categoryDatasets = $report->buildCategoryDatasets($categoryBreakdown, $dateLabels);

        return view('admin.finance.index', [
            'categories' => $categoryRegistry->all(),
            'selectedDirection' => $filterBag['direction'],
            'selectedCategories' => $filterBag['selected_categories'],
            'selectedSearch' => $filterBag['search'],
            'selectedResource' => $filterBag['resource'],
            'resources' => AllianceFinanceService::FILTERABLE_RESOURCES,
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'transactions' => $transactions,
            'netChart' => $netChart,
            'categoryDatasets' => $categoryDatasets,
            'bestDay' => $bestDay,
            'worstDay' => $worstDay,
            'sort' => $filterBag['sort'],
            'sortDirection' => $filterBag['sort_direction'],
            'sortUrls' => $this->sortUrls($filterBag),
            'activeFilters' => $this->activeFilters($filterBag, $categoryRegistry),
            'hasNarrowingFilters' => $this->hasNarrowingFilters($filterBag),
            'exportUrl' => route('admin.finance.export', $filterBag['query']),
        ]);
    }

    public function dayDetails(
        AllianceFinanceLedgerRequest $request,
        string $date,
        AllianceFinanceService $financeService,
        FinanceCategoryRegistry $categoryRegistry,
        AllianceFinanceLedgerReport $report,
    ): ViewResponse {
        $filterBag = $report->resolveFilters($request->validated());
        $selectedDate = Carbon::parse($date)->startOfDay();
        $entries = $financeService->getEntriesForDate($selectedDate, $filterBag['filters']);

        return view('admin.finance.partials.day-entries', [
            'entries' => $entries,
            'categories' => $categoryRegistry->all(),
        ]);
    }

    /**
     * Export the filtered ledger to CSV.
     */
    public function exportCsv(
        AllianceFinanceLedgerRequest $request,
        AllianceFinanceService $financeService,
        AllianceFinanceLedgerReport $report,
    ): StreamedResponse {
        $filterBag = $report->resolveFilters($request->validated());

        $filename = sprintf(
            'alliance-finance-ledger_%s_to_%s.csv',
            $filterBag['from']->format('Ymd'),
            $filterBag['to']->format('Ymd')
        );

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($financeService, $filterBag): void {
            $handle = fopen('php://output', 'w');

            CsvExport::writeRow($handle, [
                'Date',
                'Time',
                'Direction',
                'Category',
                'Description',
                'Money',
                'Coal',
                'Oil',
                'Uranium',
                'Iron',
                'Bauxite',
                'Lead',
                'Gasoline',
                'Munitions',
                'Steel',
                'Aluminum',
                'Food',
                'Nation',
                'Account',
                'Source Type',
                'Source ID',
            ]);

            foreach ($financeService->streamEntries($filterBag['from'], $filterBag['to'], $filterBag['filters']) as $entry) {
                CsvExport::writeRow($handle, [
                    $entry->date?->toDateString(),
                    optional($entry->created_at)->format('H:i'),
                    ucfirst($entry->direction),
                    $entry->category,
                    $entry->description,
                    $entry->money,
                    $entry->coal,
                    $entry->oil,
                    $entry->uranium,
                    $entry->iron,
                    $entry->bauxite,
                    $entry->lead,
                    $entry->gasoline,
                    $entry->munitions,
                    $entry->steel,
                    $entry->aluminum,
                    $entry->food,
                    $entry->nation?->nation_name,
                    $entry->account?->name,
                    $entry->source_type,
                    $entry->source_id,
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, $headers);
    }

    /**
     * @param  array<string, mixed>  $filterBag
     * @return array{date: string, amount: string}
     */
    private function sortUrls(array $filterBag): array
    {
        $urls = [];

        foreach (['date', 'amount'] as $column) {
            $query = $filterBag['query'];
            $query['sort'] = $column;
            $query['sort_direction'] = $filterBag['sort'] === $column && $filterBag['sort_direction'] === 'desc'
                ? 'asc'
                : 'desc';

            $urls[$column] = route('admin.finance.index', $query);
        }

        return $urls;
    }

    /**
     * @param  array<string, mixed>  $filterBag
     * @return array<int, array{label: string, url: string}>
     */
    private function activeFilters(array $filterBag, FinanceCategoryRegistry $registry): array
    {
        $activeFilters = [];
        $query = $filterBag['query'];
        $dateQuery = $query;
        unset($dateQuery['from'], $dateQuery['to']);

        $activeFilters[] = [
            'label' => sprintf(
                'Date: %s – %s',
                $filterBag['from']->toFormattedDateString(),
                $filterBag['to']->toFormattedDateString(),
            ),
            'url' => route('admin.finance.index', $dateQuery),
        ];

        if ($filterBag['direction'] !== 'both') {
            $directionQuery = $query;
            $directionQuery['direction'] = 'both';
            $activeFilters[] = [
                'label' => 'Direction: '.ucfirst($filterBag['direction']),
                'url' => route('admin.finance.index', $directionQuery),
            ];
        }

        foreach ($filterBag['selected_categories'] as $category) {
            $categoryQuery = $query;
            $remainingCategories = array_values(array_diff(
                $filterBag['selected_categories'],
                [$category],
            ));

            if ($remainingCategories === []) {
                unset($categoryQuery['categories']);
            } else {
                $categoryQuery['categories'] = $remainingCategories;
            }

            $activeFilters[] = [
                'label' => 'Category: '.$registry->label($category),
                'url' => route('admin.finance.index', $categoryQuery),
            ];
        }

        if ($filterBag['search'] !== null) {
            $searchQuery = $query;
            unset($searchQuery['search']);
            $activeFilters[] = [
                'label' => 'Search: '.$filterBag['search'],
                'url' => route('admin.finance.index', $searchQuery),
            ];
        }

        if ($filterBag['resource'] !== null) {
            $resourceQuery = $query;
            unset($resourceQuery['resource']);
            $activeFilters[] = [
                'label' => 'Resource: '.ucfirst($filterBag['resource']),
                'url' => route('admin.finance.index', $resourceQuery),
            ];
        }

        return $activeFilters;
    }

    /**
     * @param  array<string, mixed>  $filterBag
     */
    private function hasNarrowingFilters(array $filterBag): bool
    {
        return $filterBag['direction'] !== 'both'
            || $filterBag['selected_categories'] !== []
            || $filterBag['search'] !== null
            || $filterBag['resource'] !== null;
    }
}
