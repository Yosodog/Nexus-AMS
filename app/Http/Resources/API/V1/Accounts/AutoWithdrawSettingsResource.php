<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Models\AutoWithdrawSetting;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Auto withdraw settings for every resource, keyed the same way `PUT /accounts/auto-withdraw` expects them.
 *
 * The wrapped value is `['feature_enabled' => bool, 'settings' => Collection<string, AutoWithdrawSetting>]`.
 */
class AutoWithdrawSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<string, AutoWithdrawSetting> $settings */
        $settings = $this->resource['settings'];

        return [
            'feature_enabled' => (bool) $this->resource['feature_enabled'],
            'settings' => collect(PWHelperService::resources(false))
                ->mapWithKeys(function (string $resource) use ($settings): array {
                    $setting = $settings->get($resource);

                    return [$resource => [
                        'enabled' => (bool) ($setting?->enabled ?? false),
                        'account_id' => $setting?->account_id === null ? null : (int) $setting->account_id,
                        'account_name' => $setting?->account?->name,
                        'threshold' => (int) ($setting?->threshold ?? 0),
                        'withdraw_amount' => (int) ($setting?->withdraw_amount ?? 0),
                        'last_withdraw_at' => $setting?->last_withdraw_at?->toIso8601String(),
                    ]];
                })
                ->all(),
        ];
    }
}
