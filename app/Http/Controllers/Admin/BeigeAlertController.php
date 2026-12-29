<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BeigeAlertSettingsRequest;
use App\Http\Requests\Admin\StoreBeigeAlertAllianceRequest;
use App\Models\BeigeAlertAlliance;
use App\Services\AuditLogger;
use App\Services\BeigeAlertService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BeigeAlertController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(BeigeAlertService $beigeAlertService): View
    {
        $this->authorize('view-raids');

        return view('admin.defense.beige-alerts', $beigeAlertService->staffOverview());
    }

    public function updateSettings(BeigeAlertSettingsRequest $request): RedirectResponse
    {
        $this->authorize('manage-raids');

        $previousEnabled = SettingService::isBeigeAlertsEnabled();
        $previousChannel = SettingService::getBeigeAlertsDiscordChannelId();
        $validated = $request->validated();

        $enabled = (bool) $validated['beige_alerts_enabled'];
        $channelId = trim((string) ($validated['beige_alerts_discord_channel_id'] ?? ''));

        SettingService::setBeigeAlertsEnabled($enabled);
        SettingService::setBeigeAlertsDiscordChannelId($channelId);

        $this->auditLogger->success(
            category: 'settings',
            action: 'beige_alert_settings_updated',
            context: [
                'changes' => [
                    'beige_alerts_enabled' => [
                        'from' => $previousEnabled,
                        'to' => $enabled,
                    ],
                    'beige_alerts_discord_channel_id' => [
                        'from' => $previousChannel,
                        'to' => $channelId,
                    ],
                ],
            ],
            message: 'Beige alert settings updated.'
        );

        return redirect()->route('admin.beige-alerts.index')->with([
            'alert-message' => 'Beige alert settings updated.',
            'alert-type' => 'success',
        ]);
    }

    public function storeAlliance(StoreBeigeAlertAllianceRequest $request, BeigeAlertService $beigeAlertService): RedirectResponse
    {
        $this->authorize('manage-raids');

        $beigeAlertService->trackAlliance((int) $request->validated('alliance_id'));

        return redirect()->route('admin.beige-alerts.index')->with([
            'alert-message' => 'Alliance added to beige alerts.',
            'alert-type' => 'success',
        ]);
    }

    public function destroyAlliance(BeigeAlertAlliance $beigeAlertAlliance, BeigeAlertService $beigeAlertService): RedirectResponse
    {
        $this->authorize('manage-raids');

        $beigeAlertService->untrackAlliance($beigeAlertAlliance);

        return redirect()->route('admin.beige-alerts.index')->with([
            'alert-message' => 'Alliance removed from beige alerts.',
            'alert-type' => 'success',
        ]);
    }
}
