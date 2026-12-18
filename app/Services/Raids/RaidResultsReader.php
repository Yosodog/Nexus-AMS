<?php

namespace App\Services\Raids;

use App\Models\RaidPrediction;
use App\Services\RaidAssessmentService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads raid predictions and their reconciled outcomes for the "My raid results" page,
 * the staff raid assessment page and the public API.
 */
class RaidResultsReader
{
    public const LIST_COLUMNS = [
        'id',
        'war_id',
        'attacker_nation_id',
        'target_nation_id',
        'declared_at',
        'expected_net',
        'expected_net_low',
        'expected_net_high',
        'actual_net',
        'outcome_status',
        'capture_status',
        'confidence',
        'finder_rank',
        'model_version',
    ];

    public function __construct(private readonly RaidAssessmentService $assessment) {}

    /**
     * Predictions newest first. Pass a nation ID to limit them to raids that nation declared.
     *
     * @return Builder<RaidPrediction>
     */
    public function predictions(?int $attackerNationId = null): Builder
    {
        return RaidPrediction::query()
            ->select(self::LIST_COLUMNS)
            ->when($attackerNationId !== null, fn (Builder $query) => $query->where('attacker_nation_id', $attackerNationId))
            ->with(['attacker', 'target'])
            ->latest('declared_at');
    }

    /**
     * The headline accuracy figures the "My raid results" page shows for one nation's raids
     * over the last 30 days.
     *
     * @return array{
     *     completed_raids: int,
     *     mean_absolute_error: float|null,
     *     range_coverage_percent: float|null,
     *     victory_actual_percent: float|null,
     *     victory_predicted_percent: float|null,
     *     window: array{from: string|null, to: string|null}
     * }
     */
    public function memberSummary(int $attackerNationId): array
    {
        $assessment = $this->assessment->assess(attackerNationId: $attackerNationId);

        return [
            'completed_raids' => (int) data_get($assessment, 'sample_count', 0),
            'mean_absolute_error' => $this->number(data_get($assessment, 'metrics.mean_absolute_error')),
            'range_coverage_percent' => $this->number(data_get($assessment, 'metrics.range_coverage.percent')),
            'victory_actual_percent' => $this->number(data_get($assessment, 'metrics.victory_calibration.actual_percent')),
            'victory_predicted_percent' => $this->number(data_get($assessment, 'metrics.victory_calibration.predicted_percent')),
            'window' => [
                'from' => data_get($assessment, 'window.from'),
                'to' => data_get($assessment, 'window.to'),
            ],
        ];
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
