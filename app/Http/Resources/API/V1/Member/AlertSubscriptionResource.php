<?php

namespace App\Http\Resources\API\V1\Member;

use App\Enums\AlertDeliveryMode;
use App\Enums\AlertSubscriptionType;
use App\Http\Resources\Discord\AlertActivityResource as AlertEventLabels;
use App\Models\AlertSubscription;
use App\Services\Alerts\AlertSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

/**
 * One of the caller's alerts.
 *
 * @mixin AlertSubscription
 */
class AlertSubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $config = is_array($this->config) ? $this->config : [];
        $isMarket = $this->type === AlertSubscriptionType::Market;
        $targetId = $this->target_id ?? ($config['target_id'] ?? null);

        return [
            'id' => $this->id,
            'name' => $this->displayName(),
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'target_id' => $isMarket || ! is_numeric($targetId) ? null : (int) $targetId,
            'events' => collect($this->eventKeys())
                ->map(fn (string $key): array => ['key' => $key, 'label' => AlertEventLabels::eventLabel($key)])
                ->values()
                ->all(),
            'market' => $isMarket ? [
                'resource' => isset($config['resource']) ? (string) $config['resource'] : null,
                'direction' => isset($config['direction']) ? (string) $config['direction'] : null,
                'threshold' => is_numeric($config['threshold'] ?? null) ? (float) $config['threshold'] : null,
            ] : null,
            'active' => (bool) $this->is_active,
            'status' => $this->status?->value ?? ($this->is_active ? 'active' : 'paused'),
            'status_reason' => $this->status_reason,
            'cooldown_minutes' => (int) $this->cooldown_minutes,
            'rearm_percent' => (float) $this->rearm_percent,
            'delivery_mode' => ($this->delivery_mode ?? AlertDeliveryMode::Immediate)->value,
            'discord_enabled' => (bool) $this->discord_enabled,
            'timezone' => $this->timezone,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'last_evaluated_at' => $this->last_evaluated_at?->toIso8601String(),
            'last_triggered_at' => $this->last_triggered_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The stable event keys this alert watches. An alert saved with events that are no longer
     * supported lists none instead of failing the whole response.
     *
     * @return list<string>
     */
    private function eventKeys(): array
    {
        try {
            return app(AlertSubscriptionService::class)->eventKeysFor($this->resource);
        } catch (ValidationException) {
            return [];
        }
    }
}
