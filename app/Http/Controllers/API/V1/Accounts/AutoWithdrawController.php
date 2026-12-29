<?php

namespace App\Http\Controllers\API\V1\Accounts;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\UpdateAutoWithdrawRequest;
use App\Http\Resources\API\V1\Accounts\AutoWithdrawSettingsResource;
use App\Services\AutoWithdrawService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AutoWithdrawController extends ApiController
{
    public function __construct(private readonly AutoWithdrawService $autoWithdraw) {}

    /**
     * The caller's auto withdraw rule for every resource.
     */
    public function show(Request $request): AutoWithdrawSettingsResource
    {
        return $this->settings($this->nationId($request));
    }

    /**
     * Replace the caller's auto withdraw rules. Every resource must be sent.
     */
    public function update(UpdateAutoWithdrawRequest $request): AutoWithdrawSettingsResource|JsonResponse
    {
        $nationId = $this->nationId($request);

        if (! SettingService::isAutoWithdrawEnabled()) {
            return $this->fail(
                'Auto withdraw is disabled by administrators. Settings are read-only until it is re-enabled.',
                'auto_withdraw_disabled',
            );
        }

        $this->autoWithdraw->updateNationSettings($nationId, $request->validated('settings'));

        return $this->settings($nationId);
    }

    private function settings(int $nationId): AutoWithdrawSettingsResource
    {
        return new AutoWithdrawSettingsResource([
            'feature_enabled' => SettingService::isAutoWithdrawEnabled(),
            'settings' => $this->autoWithdraw->getNationSettings($nationId)->keyBy('resource'),
        ]);
    }
}
