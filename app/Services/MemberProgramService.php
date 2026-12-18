<?php

namespace App\Services;

use App\DataTransferObjects\DirectDepositConfiguration;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositLog;
use App\Models\DirectDepositTaxBracket;
use App\Models\GrowthCircleDistribution;
use App\Models\GrowthCircleEnrollment;
use App\Models\MMRAssistantPurchase;
use App\Models\MMRConfig;
use App\Models\MMRSetting;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Collection;

/**
 * The member side of Direct Deposit, Growth Circles and the MMR Assistant: the state the
 * accounts page shows for each program and the member actions that were written inline
 * in web controllers. The website and the public API both go through this class.
 */
class MemberProgramService
{
    public const RECENT_GROWTH_CIRCLE_DISTRIBUTIONS = 7;

    public const RECENT_MMR_PURCHASES = 10;

    public function __construct(
        private readonly DirectDepositService $directDeposit,
        private readonly DirectDepositConfigurationResolver $directDepositConfiguration,
        private readonly GrowthCircleService $growthCircles,
        private readonly InactivityModeService $inactivityMode,
    ) {}

    /**
     * @return array{
     *     enrollment: DirectDepositEnrollment|null,
     *     configuration: DirectDepositConfiguration,
     *     bracket: DirectDepositTaxBracket|null,
     *     growth_circles_enrolled: bool
     * }
     */
    public function directDepositStatus(Nation $nation): array
    {
        return [
            'enrollment' => DirectDepositEnrollment::with('account')->where('nation_id', $nation->id)->first(),
            'configuration' => $this->directDepositConfiguration->forNation($nation),
            'bracket' => $this->directDeposit->getApplicableBracket($nation),
            'growth_circles_enrolled' => GrowthCircleEnrollment::query()->where('nation_id', $nation->id)->exists(),
        ];
    }

    /**
     * Queue the nation's Direct Deposit disenrollment.
     *
     * @return bool false when the nation is not enrolled or its disenrollment is already queued
     */
    public function disenrollFromDirectDeposit(Nation $nation): bool
    {
        $queued = $this->directDeposit->disenroll($nation);

        if ($queued) {
            $this->inactivityMode->recordDirectDepositOptOut($nation);
        }

        return $queued;
    }

    /**
     * @return array{
     *     configured: bool,
     *     enrollment: GrowthCircleEnrollment|null,
     *     eligibility: array{eligible: bool, reason: ?string},
     *     recent_distributions: Collection<int, GrowthCircleDistribution>,
     *     direct_deposit_enrolled: bool
     * }
     */
    public function growthCircleStatus(Nation $nation): array
    {
        return [
            'configured' => SettingService::isGrowthCirclesEnabled(),
            'enrollment' => GrowthCircleEnrollment::with('account')->where('nation_id', $nation->id)->first(),
            'eligibility' => $this->growthCircles->evaluateEligibility($nation),
            'recent_distributions' => GrowthCircleDistribution::query()
                ->where('nation_id', $nation->id)
                ->orderByDesc('cycle_date')
                ->limit(self::RECENT_GROWTH_CIRCLE_DISTRIBUTIONS)
                ->get(),
            'direct_deposit_enrolled' => DirectDepositEnrollment::query()->where('nation_id', $nation->id)->exists(),
        ];
    }

    /**
     * @return array{
     *     program_enabled: bool,
     *     config: MMRConfig|null,
     *     settings: \Illuminate\Support\Collection<string, MMRSetting>,
     *     resources: array<int, string>,
     *     prices: array<string, float>,
     *     after_tax_income: float,
     *     automatic_plan: array<string, mixed>|null,
     *     recent_purchases: Collection<int, MMRAssistantPurchase>
     * }
     */
    public function mmrAssistantStatus(Nation $nation): array
    {
        $config = MMRConfig::with('account')->where('nation_id', $nation->id)->first();
        $afterTaxIncome = (float) (DirectDepositLog::query()
            ->where('nation_id', $nation->id)
            ->latest('created_at')
            ->value('money') ?? 0);

        $accountIds = $nation->accounts()->pluck('id');

        if ($config?->account_id) {
            $accountIds->push((int) $config->account_id);
        }

        return [
            'program_enabled' => SettingService::getMMRAssistantEnabled(),
            'config' => $config,
            'settings' => MMRSetting::orderBy('resource')->get()->keyBy('resource'),
            'resources' => PWHelperService::resources(false),
            'prices' => app(TradePriceService::class)->get24hAverageWithSurcharge(),
            'after_tax_income' => $afterTaxIncome,
            'automatic_plan' => $config?->enabled
                ? app(MMRAssistantService::class)->previewAutomaticPlan($nation, $afterTaxIncome)
                : null,
            'recent_purchases' => MMRAssistantPurchase::query()
                ->whereIn('account_id', $accountIds->unique()->values()->all())
                ->with(['account' => fn ($query) => $query->withTrashed()->select('id', 'name')])
                ->orderByDesc('created_at')
                ->limit(self::RECENT_MMR_PURCHASES)
                ->get(),
        ];
    }

    /**
     * Save a nation's MMR Assistant preferences from validated input.
     * `enabled` and `auto_cover_resource_deficits` keep their saved value when left out.
     *
     * @param  array<string, mixed>  $data  validated by UpdateMMRAssistantPreferencesRequest
     */
    public function updateMmrAssistantPreferences(Nation $nation, array $data): MMRConfig
    {
        $nationId = $nation->id;

        $previous = MMRConfig::where('nation_id', $nationId)->first();
        $enabled = array_key_exists('enabled', $data)
            ? (bool) $data['enabled']
            : ($previous?->enabled ?? false);
        $autoCoverResourceDeficits = array_key_exists('auto_cover_resource_deficits', $data)
            ? (bool) $data['auto_cover_resource_deficits']
            : ($previous?->auto_cover_resource_deficits ?? false);

        $resourcePercentages = collect(PWHelperService::resources(false))
            ->mapWithKeys(function (string $resource) use ($data): array {
                $field = "{$resource}_pct";

                return [$field => (float) $data[$field]];
            })
            ->all();

        return MMRConfig::updateOrCreate(
            ['nation_id' => $nationId],
            [
                'enabled' => $enabled,
                'auto_cover_resource_deficits' => $autoCoverResourceDeficits,
                'account_id' => $data['account_id'],
                ...$resourcePercentages,
            ]
        );
    }
}
