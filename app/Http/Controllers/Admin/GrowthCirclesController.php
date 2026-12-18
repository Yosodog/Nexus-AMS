<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveGrowthCirclesSettingsRequest;
use App\Models\GrowthCircleDistribution;
use App\Models\Nation;
use App\Services\AuditLogger;
use App\Services\GrowthCircleAdminService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GrowthCirclesController extends Controller
{
    public function __construct(
        protected GrowthCircleAdminService $growthCircleAdmin,
        protected AuditLogger $auditLogger,
    ) {}

    public function index(): View
    {
        $this->authorize('view-growth-circles');

        return view('admin.growth-circles.index', [
            'taxId' => SettingService::getGrowthCirclesTaxId(),
            'fallbackTaxId' => SettingService::getGrowthCirclesFallbackTaxId(),
            'resourceLabels' => GrowthCircleDistribution::distributionResourceLabels(),
            'rows' => $this->growthCircleAdmin->enrollmentRows(),
        ]);
    }

    public function history(Request $request): View
    {
        $this->authorize('view-growth-circles');

        $query = $this->growthCircleAdmin->historyQuery($request->query());

        return view('admin.growth-circles.history', [
            'resourceLabels' => GrowthCircleDistribution::distributionResourceLabels(),
            'rows' => $query->paginate(50)->withQueryString(),
        ]);
    }

    public function saveSettings(SaveGrowthCirclesSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $previous = [
            'growth_circles_tax_id' => SettingService::getGrowthCirclesTaxId(),
            'growth_circles_fallback_tax_id' => SettingService::getGrowthCirclesFallbackTaxId(),
        ];

        SettingService::setGrowthCirclesTaxId((int) $validated['growth_circles_tax_id']);
        SettingService::setGrowthCirclesFallbackTaxId((int) $validated['growth_circles_fallback_tax_id']);

        $this->auditLogger->success(
            category: 'growth_circles',
            action: 'settings_updated',
            context: [
                'changes' => [
                    'growth_circles_tax_id' => [
                        'from' => $previous['growth_circles_tax_id'],
                        'to' => (int) $validated['growth_circles_tax_id'],
                    ],
                    'growth_circles_fallback_tax_id' => [
                        'from' => $previous['growth_circles_fallback_tax_id'],
                        'to' => (int) $validated['growth_circles_fallback_tax_id'],
                    ],
                ],
            ],
        );

        return back()->with([
            'alert-message' => 'Growth Circles settings saved.',
            'alert-type' => 'success',
        ]);
    }

    public function forceDisenroll(Nation $nation): RedirectResponse
    {
        $this->authorize('manage-growth-circles');

        $this->growthCircleAdmin->forceDisenroll($nation);

        return back()->with([
            'alert-message' => "Force-disenrolled {$nation->nation_name} from Growth Circles.",
            'alert-type' => 'success',
        ]);
    }

    public function reapplyBracket(Nation $nation): RedirectResponse
    {
        $this->authorize('manage-growth-circles');
        $this->authorize('view-diagnostic-info');

        if (! $this->growthCircleAdmin->reapplyBracket($nation)) {
            return back()->with([
                'alert-message' => 'Growth Circles tax bracket is not configured.',
                'alert-type' => 'error',
            ]);
        }

        return back()->with([
            'alert-message' => "Re-applied Growth Circles tax bracket for {$nation->nation_name}.",
            'alert-type' => 'success',
        ]);
    }
}
