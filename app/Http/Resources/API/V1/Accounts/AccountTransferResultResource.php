<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Support\Finance\MemberAccountTransferResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The outcome of `POST /accounts/transfers`.
 *
 * @mixin MemberAccountTransferResult
 */
class AccountTransferResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->type,
            'status' => $this->status,
            'message' => $this->message,
            'transaction' => $this->transaction === null
                ? null
                : (new AccountTransactionResource($this->transaction))->toArray($request),
            'member_transfer' => $this->memberTransfer === null
                ? null
                : (new MemberTransferResource($this->memberTransfer))->toArray($request),
        ];
    }
}
