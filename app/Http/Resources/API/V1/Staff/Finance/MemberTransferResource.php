<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\Account;
use App\Models\MemberTransfer;
use App\Models\Nation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A transfer one member offered to another member's account.
 *
 * @mixin MemberTransfer
 */
class MemberTransferResource extends JsonResource
{
    use FormatsResourceAmounts;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'resources' => $this->resourceAmounts($this->resource),
            'from_account' => $this->accountSummary($this->from_account_id, $this->fromAccount),
            'to_account' => $this->accountSummary($this->to_account_id, $this->toAccount),
            'from_nation' => $this->nationSummary($this->from_nation_id, $this->fromNation),
            'to_nation' => $this->nationSummary($this->to_nation_id, $this->toNation),
            'created_by' => $this->createdBy === null ? null : [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ],
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'declined_at' => $this->declined_at?->toIso8601String(),
            'canceled_at' => $this->canceled_at?->toIso8601String(),
            'canceled_by' => $this->canceled_by,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, name: string|null}|null
     */
    private function accountSummary(?int $id, ?Account $account): ?array
    {
        return $id === null ? null : ['id' => $id, 'name' => $account?->name];
    }

    /**
     * @return array{id: int, nation_name: string|null, leader_name: string|null}|null
     */
    private function nationSummary(?int $id, ?Nation $nation): ?array
    {
        return $id === null ? null : [
            'id' => $id,
            'nation_name' => $nation?->nation_name,
            'leader_name' => $nation?->leader_name,
        ];
    }
}
