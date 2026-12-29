<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Http\Resources\API\V1\Staff\Finance\Concerns\FormatsResourceAmounts;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ledger row: a deposit, a transfer, a payroll payout or a withdrawal to a nation.
 *
 * Who decided a withdrawal, why it was denied and the bank send details are only shown on the
 * website inside the withdrawal queues, which need `manage-accounts`. Staff who can only view
 * accounts do not get those fields here either.
 *
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    use FormatsResourceAmounts;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canManage = $request->user()?->can('manage-accounts') ?? false;

        return [
            'id' => $this->id,
            'type' => $this->transaction_type,
            'state' => $this->withdrawalState(),
            'nation_id' => $this->nation_id,
            'nation' => $this->whenLoaded('nation', fn (): ?array => $this->nation === null ? null : [
                'id' => $this->nation->id,
                'nation_name' => $this->nation->nation_name,
                'leader_name' => $this->nation->leader_name,
            ]),
            'from_account_id' => $this->from_account_id,
            'from_account' => $this->whenLoaded('fromAccount', fn (): ?array => $this->accountSummary($this->fromAccount)),
            'to_account_id' => $this->to_account_id,
            'to_account' => $this->whenLoaded('toAccount', fn (): ?array => $this->accountSummary($this->toAccount)),
            'resources' => $this->resourceAmounts($this->resource),
            'note' => $this->note,
            'is_pending' => (bool) $this->is_pending,
            'requires_admin_approval' => (bool) $this->requires_admin_approval,
            'pending_reason' => $this->pending_reason,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->when($canManage, fn (): ?int => $this->approved_by),
            'denied_at' => $this->denied_at?->toIso8601String(),
            'denied_by' => $this->when($canManage, fn (): ?int => $this->denied_by),
            'denial_reason' => $this->when($canManage, fn (): ?string => $this->denial_reason),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'bank_record_id' => $this->when($canManage, fn (): ?int => $this->bank_record_id),
            'bank_attempt' => $this->when($canManage, fn (): array => [
                'status' => $this->bank_attempt_status,
                'count' => (int) $this->bank_attempt_count,
                'attempted_at' => $this->bank_attempted_at?->toIso8601String(),
                'correlation_id' => $this->bank_correlation_id,
                'processing_since' => $this->bank_processing_at?->toIso8601String(),
            ]),
            'requires_reconciliation' => $this->requiresBankReconciliation(),
            'legacy_refund_credit_status_required' => $this->when($canManage, fn (): bool => $this->hasLegacyPendingGuardAutoRefund()),
            'payroll_grade' => $this->whenLoaded('payrollGrade', fn (): ?array => $this->payrollGrade === null ? null : [
                'id' => $this->payrollGrade->id,
                'name' => $this->payrollGrade->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Where a withdrawal to a nation stands. Null for every other kind of transaction.
     */
    private function withdrawalState(): ?string
    {
        if (! $this->isNationWithdrawal()) {
            return null;
        }

        return match (true) {
            $this->requiresBankReconciliation() => 'needs_reconciliation',
            $this->denied_at !== null => 'denied',
            $this->refunded_at !== null => 'refunded',
            $this->sent_at !== null => 'sent',
            (bool) $this->requires_admin_approval => 'awaiting_approval',
            $this->bank_processing_at !== null => 'sending',
            (bool) $this->is_pending => 'queued',
            default => 'closed',
        };
    }

    /**
     * @return array{id: int, name: string, nation_id: int|null}|null
     */
    private function accountSummary(?Account $account): ?array
    {
        return $account === null ? null : [
            'id' => $account->id,
            'name' => $account->name,
            'nation_id' => $account->nation_id,
        ];
    }
}
