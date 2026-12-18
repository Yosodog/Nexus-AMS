<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\AllianceFinanceEntry;
use App\Services\Finance\FinanceCategoryRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the alliance finance ledger.
 *
 * @mixin AllianceFinanceEntry
 */
class FinanceEntryResource extends JsonResource
{
    use FormatsResourceAmounts;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date?->toDateString(),
            'recorded_at' => $this->created_at?->toIso8601String(),
            'direction' => $this->direction,
            'category' => $this->category,
            'category_label' => app(FinanceCategoryRegistry::class)->label((string) $this->category),
            'description' => $this->description,
            'resources' => $this->resourceAmounts($this->resource),
            'nation' => $this->nation_id === null ? null : [
                'id' => $this->nation_id,
                'nation_name' => $this->nation?->nation_name,
                'leader_name' => $this->nation?->leader_name,
            ],
            'account' => $this->account_id === null ? null : [
                'id' => $this->account_id,
                'name' => $this->account?->name,
            ],
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
        ];
    }
}
