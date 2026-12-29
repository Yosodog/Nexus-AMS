<?php

namespace App\Services\Finance;

use App\Models\AllianceFinanceEntry;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Shapes the alliance finance ledger for display: the filter defaults and the per-day series.
 * The admin ledger page and the public API both build their output from this class.
 */
final class AllianceFinanceLedgerReport
{
    public function __construct(private readonly FinanceCategoryRegistry $categories) {}

    /**
     * Turn validated ledger input into the date range, filters and query string the ledger uses.
     *
     * @param  array<string, mixed>  $validated  the output of AllianceFinanceLedgerRequest
     * @return array{
     *     from: CarbonInterface,
     *     to: CarbonInterface,
     *     direction: string,
     *     selected_categories: array<int, string>,
     *     search: string|null,
     *     resource: string|null,
     *     sort: string,
     *     sort_direction: string,
     *     filters: array<string, mixed>,
     *     query: array<string, mixed>
     * }
     */
    public function resolveFilters(array $validated): array
    {
        $registry = $this->categories;
        $fromInput = $validated['from'] ?? null;
        $toInput = $validated['to'] ?? null;

        $from = $fromInput ? Carbon::parse($fromInput) : now()->subDays(14);
        $to = $toInput ? Carbon::parse($toInput) : now();

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $direction = (string) ($validated['direction'] ?? 'both');
        $normalizedDirection = in_array($direction, ['income', 'expense'], true) ? $direction : 'both';

        $availableCategories = array_keys($registry->all());
        $selectedCategories = array_values(array_intersect(
            $availableCategories,
            $validated['categories'] ?? [],
        ));
        sort($selectedCategories);

        $search = $validated['search'] ?? null;
        $resource = $validated['resource'] ?? null;
        $sort = (string) ($validated['sort'] ?? 'date');
        $sortDirection = (string) ($validated['sort_direction'] ?? 'desc');

        $filters = [
            'categories' => $selectedCategories,
        ];

        if ($normalizedDirection !== 'both') {
            $filters['direction'] = $normalizedDirection;
        }

        if (is_string($search) && $search !== '') {
            $filters['search'] = $search;
        }

        if (is_string($resource) && in_array($resource, AllianceFinanceService::FILTERABLE_RESOURCES, true)) {
            $filters['resource'] = $resource;
        } else {
            $resource = null;
        }

        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $query = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'direction' => $normalizedDirection,
            'sort' => $sort,
            'sort_direction' => $sortDirection,
        ];

        if ($selectedCategories !== []) {
            $query['categories'] = $selectedCategories;
        }

        if (is_string($search) && $search !== '') {
            $query['search'] = $search;
        }

        if ($resource !== null) {
            $query['resource'] = $resource;
        }

        return [
            'from' => $from,
            'to' => $to,
            'direction' => $normalizedDirection,
            'selected_categories' => $selectedCategories,
            'search' => $search,
            'resource' => $resource,
            'sort' => $sort,
            'sort_direction' => $sortDirection,
            'filters' => $filters,
            'query' => $query,
        ];
    }

    /**
     * Every calendar day in the range, as Y-m-d strings.
     *
     * @return array<int, string>
     */
    public function enumerateDates(CarbonInterface $from, CarbonInterface $to): array
    {
        $period = CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay());
        $labels = [];

        foreach ($period as $day) {
            $labels[] = $day->toDateString();
        }

        return $labels;
    }

    /**
     * Income, expense and net money per day, with zero rows for days without entries.
     *
     * @param  Collection<int, mixed>  $dailySummary
     * @param  array<int, string>  $dateLabels
     * @return Collection<string, array{date: string, income: float, expense: float, net: float}>
     */
    public function buildDailyNet(Collection $dailySummary, array $dateLabels): Collection
    {
        $grouped = $dailySummary->groupBy(
            fn ($row): string => $this->dateKey($row->date)
        );

        return collect($dateLabels)->mapWithKeys(function (string $date) use ($grouped) {
            /** @var Collection<int, mixed> $rows */
            $rows = $grouped->get($date, collect());

            $incomeRow = $rows->firstWhere('direction', AllianceFinanceEntry::DIRECTION_INCOME);
            $expenseRow = $rows->firstWhere('direction', AllianceFinanceEntry::DIRECTION_EXPENSE);

            $income = $incomeRow ? (float) $incomeRow->money : 0.0;
            $expense = $expenseRow ? (float) $expenseRow->money : 0.0;

            return [
                $date => [
                    'date' => $date,
                    'income' => $income,
                    'expense' => $expense,
                    'net' => $income - $expense,
                ],
            ];
        });
    }

    /**
     * Money per day for each category, aligned to the given day labels.
     *
     * @param  Collection<int, mixed>  $categoryBreakdown
     * @param  array<int, string>  $labels
     * @return array<int, array<string, mixed>>
     */
    public function buildCategoryDatasets(Collection $categoryBreakdown, array $labels): array
    {
        $registry = $this->categories;
        $grouped = $categoryBreakdown->groupBy('category');
        $datasets = [];

        foreach ($grouped as $category => $rows) {
            $rowsByDate = $rows->keyBy(
                fn ($row): string => $this->dateKey($row->date)
            );
            $data = collect($labels)->map(function (string $date) use ($rowsByDate) {
                $match = $rowsByDate->get($date);

                return $match ? (float) $match->money : 0.0;
            })->all();

            $datasets[] = [
                'key' => $category,
                'label' => $registry->label($category),
                'color' => $registry->color($category),
                'data' => $data,
            ];
        }

        return $datasets;
    }

    private function dateKey(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return Carbon::parse((string) $value)->toDateString();
    }
}
