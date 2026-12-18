<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\MMRAssistantPurchase;
use App\Models\MMRConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation's MMR Assistant state. Wraps the array MemberProgramService::mmrAssistantStatus() returns.
 */
class MmrAssistantResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MMRConfig|null $config */
        $config = $this->resource['config'];
        /** @var list<string> $resources */
        $resources = $this->resource['resources'];
        $settings = $this->resource['settings'];
        $prices = $this->resource['prices'];

        return [
            'program_enabled' => (bool) $this->resource['program_enabled'],
            'preferences' => $config === null ? null : [
                'enabled' => (bool) $config->enabled,
                'auto_cover_resource_deficits' => (bool) $config->auto_cover_resource_deficits,
                'account_id' => $config->account_id === null ? null : (int) $config->account_id,
                'account' => $this->accountSummary($config->account),
                'allocations' => collect($resources)
                    ->mapWithKeys(fn (string $resource): array => [$resource => (float) $config->getAttribute("{$resource}_pct")])
                    ->all(),
            ],
            'resources' => collect($resources)
                ->map(fn (string $resource): array => [
                    'resource' => $resource,
                    'purchasable' => (bool) ($settings[$resource]->enabled ?? false),
                    'surcharge_percent' => (float) ($settings[$resource]->surcharge_pct ?? 0),
                    'price' => (float) ($prices[$resource] ?? 0),
                ])
                ->values(),
            'latest_after_tax_income' => (float) $this->resource['after_tax_income'],
            'automatic_plan' => $this->automaticPlan(),
            'recent_purchases' => $this->resource['recent_purchases']
                ->map(fn (MMRAssistantPurchase $purchase): array => [
                    'id' => $purchase->id,
                    'account_id' => (int) $purchase->account_id,
                    'account' => $this->accountSummary($purchase->account),
                    'allocation_mode' => $purchase->allocation_mode,
                    'total_spent' => (float) $purchase->total_spent,
                    'resources' => collect($resources)
                        ->mapWithKeys(fn (string $resource): array => [$resource => [
                            'quantity' => (float) $purchase->{$resource},
                            'price' => (float) $purchase->getAttribute("{$resource}_ppu"),
                        ]])
                        ->filter(fn (array $line): bool => $line['quantity'] > 0)
                        ->all(),
                    'purchased_at' => $this->isoDate($purchase->created_at),
                ])
                ->values(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function automaticPlan(): ?array
    {
        $plan = $this->resource['automatic_plan'];

        if ($plan === null) {
            return null;
        }

        return [
            'status' => (string) ($plan['status'] ?? 'projection_unavailable'),
            'total_spend' => (float) ($plan['total_spend'] ?? 0),
            'target_spend' => (float) ($plan['target_spend'] ?? 0),
            'coverage_percent' => $this->nullableFloat($plan['coverage_pct'] ?? null),
            'projection_calculated_at' => $this->isoDate($plan['projection_calculated_at'] ?? null),
            'unavailable_resources' => array_values((array) ($plan['unavailable_resources'] ?? [])),
            'purchases' => collect((array) ($plan['lines'] ?? []))
                ->map(fn (array $line, string $resource): array => [
                    'resource' => $resource,
                    'quantity' => (float) ($line['qty'] ?? 0),
                    'target_quantity' => (float) ($line['target_qty'] ?? 0),
                    'spend' => (float) ($line['spend'] ?? 0),
                    'price' => (float) ($line['ppu'] ?? 0),
                ])
                ->filter(fn (array $line): bool => $line['quantity'] > 0)
                ->values()
                ->all(),
        ];
    }
}
