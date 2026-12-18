<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member bank account as staff see it.
 *
 * @mixin Account
 */
class AccountResource extends JsonResource
{
    use FormatsResourceAmounts;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'nation_id' => $this->nation_id,
            'frozen' => (bool) $this->frozen,
            'balances' => $this->resourceAmounts($this->resource),
            'nation' => $this->whenLoaded('nation', fn (): ?array => $this->nation === null ? null : [
                'id' => $this->nation->id,
                'nation_name' => $this->nation->nation_name,
                'leader_name' => $this->nation->leader_name,
                'alliance_id' => $this->nation->alliance_id,
            ]),
            'owner' => $this->whenLoaded('user', fn (): ?array => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
