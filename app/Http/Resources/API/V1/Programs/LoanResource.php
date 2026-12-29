<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Enums\LoanStatus;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member's loan. Active loans carry `payment_summary`, the figures the loans page
 * shows, when MemberLoanService::attachPaymentFigures() ran on the model first.
 *
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->statusValue(),
            'is_active' => in_array($this->statusValue(), LoanStatus::activeValues(), true)
                && (float) $this->remaining_balance > 0,
            'amount' => (float) $this->amount,
            'interest_rate' => $this->nullableFloat($this->interest_rate),
            'term_weeks' => $this->term_weeks === null ? null : (int) $this->term_weeks,
            'remaining_balance' => (float) $this->remaining_balance,
            'scheduled_weekly_payment' => (float) $this->scheduled_weekly_payment,
            'past_due_amount' => (float) $this->past_due_amount,
            'accrued_interest_due' => (float) $this->accrued_interest_due,
            'account_id' => (int) $this->account_id,
            'account' => $this->accountSummary($this->relationLoaded('account') ? $this->account : null),
            'approved_at' => $this->isoDate($this->approved_at),
            'next_due_date' => $this->isoDate($this->next_due_date),
            'created_at' => $this->isoDate($this->created_at),
            'updated_at' => $this->isoDate($this->updated_at),
            'payment_summary' => $this->paymentSummary(),
        ];
    }

    protected function hasPaymentFigures(): bool
    {
        return array_key_exists('total_owed_now', $this->resource->getAttributes());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function paymentSummary(): ?array
    {
        if (! $this->hasPaymentFigures()) {
            return null;
        }

        $preview = (array) $this->next_payment_preview;

        return [
            'next_payment_due' => (float) $this->next_payment_due,
            'next_payment_preview' => [
                'amount' => (float) ($preview['amount'] ?? 0),
                'interest' => (float) ($preview['interest'] ?? 0),
                'principal' => (float) ($preview['principal'] ?? 0),
                'remaining_after' => (float) ($preview['remaining_after'] ?? 0),
                'accrued_interest_after' => (float) ($preview['accrued_interest_after'] ?? 0),
            ],
            'paid_this_cycle' => (float) $this->paid_this_cycle,
            'remaining_to_scheduled' => (float) $this->remaining_to_scheduled,
            'cycle_start' => $this->cycle_start,
            'cycle_end' => $this->cycle_end,
            'interest_due_now' => (float) $this->effective_interest_due_now,
            'total_owed_now' => (float) $this->total_owed_now,
        ];
    }
}
