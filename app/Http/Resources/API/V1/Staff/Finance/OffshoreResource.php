<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\Offshore;
use App\Models\OffshoreGuardrail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * An offshore alliance bank. Stored game API keys are never part of the output.
 *
 * @mixin Offshore
 */
class OffshoreResource extends JsonResource
{
    use FormatsResourceAmounts;

    /** @var array{balances: array<string, float>, cached_at: Carbon|null}|null */
    private ?array $snapshot = null;

    /**
     * Attach the cached balances, for callers who may see them.
     *
     * @param  array{balances: array<string, float>, cached_at: Carbon|null}|null  $snapshot
     */
    public function withSnapshot(?array $snapshot): static
    {
        $this->snapshot = $snapshot;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'alliance_id' => $this->alliance_id,
            'enabled' => (bool) $this->enabled,
            'priority' => $this->priority,
            'direct_deposit_enabled' => (bool) $this->direct_deposit_enabled,
            'guardrails' => $this->whenLoaded('guardrails', fn (): array => $this->guardrails
                ->mapWithKeys(fn (OffshoreGuardrail $guardrail): array => [
                    $guardrail->resource => (float) $guardrail->minimum_amount,
                ])
                ->all()),
            'balances' => $this->snapshot === null ? null : $this->resourceAmounts($this->snapshot['balances'] ?? []),
            'balances_cached_at' => ($this->snapshot['cached_at'] ?? null)?->toIso8601String(),
        ];
    }
}
