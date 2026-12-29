<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Support\Finance\AccountStatementRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of an account statement. Amounts are signed: negative means the account paid it out.
 *
 * @mixin AccountStatementRow
 */
class AccountStatementRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'occurred_at' => $this->occurredAt->toIso8601String(),
            'type' => $this->type,
            'type_label' => $this->typeLabel,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'direction' => $this->direction,
            'reference_id' => $this->referenceId,
            'source_record_id' => $this->sourceRecordId,
            'description' => $this->description,
            'resources' => $this->resources,
        ];
    }
}
