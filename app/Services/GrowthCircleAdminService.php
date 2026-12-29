<?php

namespace App\Services;

use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Staff oversight of Growth Circles, shared by the admin pages and the public API.
 */
class GrowthCircleAdminService
{
    public function __construct(
        private readonly GrowthCircleService $growthCircles,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Every enrollment with its live eligibility, last distribution and seven-day totals.
     *
     * @return Collection<int, array{
     *     enrollment: GrowthCircleEnrollment,
     *     eligibility: array{eligible: bool, reason: ?string},
     *     last: GrowthCircleDistribution|null,
     *     seven_day_resources: array<string, float>
     * }>
     */
    public function enrollmentRows(): Collection
    {
        $resourceKeys = GrowthCircleDistribution::distributionResourceKeys();

        return GrowthCircleEnrollment::query()
            ->with(['nation', 'account'])
            ->orderBy('enrolled_at')
            ->get()
            ->map(function (GrowthCircleEnrollment $enrollment) use ($resourceKeys): array {
                $eligibility = $enrollment->nation
                    ? $this->growthCircles->evaluateEligibility($enrollment->nation)
                    : ['eligible' => false, 'reason' => 'Nation no longer exists.'];

                $last = GrowthCircleDistribution::query()
                    ->where('nation_id', $enrollment->nation_id)
                    ->orderByDesc('cycle_date')
                    ->first();

                $sevenDayTotal = GrowthCircleDistribution::query()
                    ->where('nation_id', $enrollment->nation_id)
                    ->where('cycle_date', '>=', now()->subDays(7)->toDateString())
                    ->selectRaw(collect($resourceKeys)->map(fn (string $resource): string => "COALESCE(SUM(`{$resource}`), 0) as `{$resource}`")->implode(', '))
                    ->first();

                $sevenDayResources = collect($resourceKeys)
                    ->mapWithKeys(fn (string $resource): array => [
                        $resource => (float) ($sevenDayTotal->{$resource} ?? 0),
                    ])
                    ->all();

                return [
                    'enrollment' => $enrollment,
                    'eligibility' => $eligibility,
                    'last' => $last,
                    'seven_day_resources' => $sevenDayResources,
                ];
            });
    }

    /**
     * Distribution history, newest first, narrowed by the optional filters.
     *
     * @param  array{from?: mixed, to?: mixed, nation_id?: mixed, account_id?: mixed}  $filters
     * @return Builder<GrowthCircleDistribution>
     */
    public function historyQuery(array $filters): Builder
    {
        $query = GrowthCircleDistribution::query()
            ->with(['nation:id,nation_name', 'account:id,name'])
            ->orderByDesc('cycle_date')
            ->orderByDesc('id');

        if ($from = $filters['from'] ?? null) {
            $query->where('cycle_date', '>=', $from);
        }
        if ($to = $filters['to'] ?? null) {
            $query->where('cycle_date', '<=', $to);
        }
        if ($nationId = $filters['nation_id'] ?? null) {
            $query->where('nation_id', (int) $nationId);
        }
        if ($accountId = $filters['account_id'] ?? null) {
            $query->where('account_id', (int) $accountId);
        }

        return $query;
    }

    /**
     * Remove a nation from Growth Circles on staff authority and put its tax bracket back.
     */
    public function forceDisenroll(Nation $nation): void
    {
        $this->growthCircles->disenroll($nation, logAudit: false);

        $this->auditLogger->success(
            category: 'growth_circles',
            action: 'admin_disenrolled',
            subject: $nation,
            context: ['data' => ['nation_id' => $nation->id]],
            message: "Admin force-disenrolled nation {$nation->nation_name} from Growth Circles.",
        );
    }

    /**
     * Queue the Growth Circles tax bracket for the nation again.
     *
     * @return bool False when no Growth Circles tax bracket is configured, in which case nothing is queued.
     */
    public function reapplyBracket(Nation $nation): bool
    {
        $taxId = SettingService::getGrowthCirclesTaxId();

        if ($taxId <= 0) {
            return false;
        }

        $mutation = new TaxBracketService;
        $mutation->id = $taxId;
        $mutation->target_id = (int) $nation->id;
        $mutation->send();

        $this->auditLogger->success(
            category: 'growth_circles',
            action: 'bracket_reapplied',
            subject: $nation,
            context: ['data' => ['nation_id' => $nation->id, 'tax_id' => $taxId]],
            message: "Re-applied Growth Circles tax bracket for nation {$nation->nation_name}.",
        );

        return true;
    }
}
