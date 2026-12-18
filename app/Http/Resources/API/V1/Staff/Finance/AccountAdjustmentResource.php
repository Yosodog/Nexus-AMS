<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\ManualTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A manual change staff made to an account balance.
 *
 * @mixin ManualTransaction
 */
class AccountAdjustmentResource extends JsonResource
{
    use FormatsResourceAmounts;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'admin_id' => $this->admin_id,
            'admin' => $this->whenLoaded('admin', fn (): ?array => $this->admin === null ? null : [
                'id' => $this->admin->id,
                'name' => $this->admin->name,
            ]),
            'changes' => $this->resourceAmounts($this->resource),
            'note' => $this->note,
            'balances_before' => $this->balances('before_balances'),
            'balances_after' => $this->balances('after_balances'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, float>|null
     */
    private function balances(string $key): ?array
    {
        $balances = data_get($this->meta, $key);

        return is_array($balances) ? $this->resourceAmounts($balances) : null;
    }
}
