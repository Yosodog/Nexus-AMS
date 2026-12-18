<?php

namespace App\Http\Resources\API\V1\Accounts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An alliance member who can receive a transfer, with the accounts that can take it.
 *
 * The wrapped value is one row from `MemberTransferService::searchRecipients()`.
 */
class TransferRecipientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'nation_id' => (int) $this->resource['nation_id'],
            'nation_name' => $this->resource['nation_name'],
            'leader_name' => $this->resource['leader_name'],
            'accounts' => collect($this->resource['accounts'])
                ->map(fn (array $account): array => [
                    'id' => (int) $account['id'],
                    'name' => $account['name'],
                ])
                ->values()
                ->all(),
        ];
    }
}
