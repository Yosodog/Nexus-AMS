<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Models\Transaction;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ledger row as the member's account page shows it. Internal review notes,
 * bank reconciliation details and staff identities are left out.
 *
 * @mixin Transaction
 */
class AccountTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->transaction_type,
            'from_account' => $this->from_account_id === null ? null : [
                'id' => (int) $this->from_account_id,
                'name' => $this->fromAccount?->name,
            ],
            'to_account' => $this->to_account_id === null ? null : [
                'id' => (int) $this->to_account_id,
                'name' => $this->toAccount?->name,
            ],
            'nation_id' => $this->nation_id === null ? null : (int) $this->nation_id,
            'nation_name' => $this->nation?->nation_name,
            'payroll_grade' => $this->payrollGrade?->name,
            'resources' => collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
            'note' => $this->note,
            'is_pending' => (bool) $this->is_pending,
            'requires_admin_approval' => (bool) $this->requires_admin_approval,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'denied_at' => $this->denied_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
