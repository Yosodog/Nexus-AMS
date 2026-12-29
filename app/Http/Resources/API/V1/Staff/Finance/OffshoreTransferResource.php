<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Models\Offshore;
use App\Models\OffshoreTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A transfer between the main bank and an offshore.
 *
 * @mixin OffshoreTransfer
 */
class OffshoreTransferResource extends JsonResource
{
    private bool $showAmounts = true;

    /**
     * Hide what was moved from staff who may not see alliance balances.
     */
    public function showAmounts(bool $show): static
    {
        $this->showAmounts = $show;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'message' => $this->message,
            'source_type' => $this->source_type,
            'source_offshore' => $this->offshoreSummary($this->source_offshore_id, $this->sourceOffshore),
            'destination_type' => $this->destination_type,
            'destination_offshore' => $this->offshoreSummary($this->destination_offshore_id, $this->destinationOffshore),
            'resources' => $this->showAmounts
                ? collect((array) $this->payload)->map(fn (mixed $amount): float => (float) $amount)->all()
                : null,
            'resources_hidden' => ! $this->showAmounts,
            'note' => data_get($this->meta, 'note'),
            'requested_by' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, name: string|null, alliance_id: int|null}|null
     */
    private function offshoreSummary(?int $id, ?Offshore $offshore): ?array
    {
        return $id === null ? null : [
            'id' => $id,
            'name' => $offshore?->name,
            'alliance_id' => $offshore?->alliance_id,
        ];
    }
}
