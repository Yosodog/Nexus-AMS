<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A loan as staff see it. `current` is present for loans being repaid once
 * LoanAdminReportService::withActiveSummary() has run; `detail` is set by the show endpoint.
 *
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $detail = null;

    /**
     * Attach the figures of the loan detail page (LoanAdminReportService::detail()).
     *
     * @param  array<string, mixed>  $detail
     */
    public function withDetail(array $detail): static
    {
        $this->detail = $detail;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasActiveSummary = array_key_exists('total_owed_now', $this->resource->getAttributes());

        return [
            'id' => $this->id,
            'status' => $this->statusValue(),
            'nation_id' => (int) $this->nation_id,
            'nation' => $this->nationSummary($this->nation),
            'account_id' => $this->account_id === null ? null : (int) $this->account_id,
            'amount' => (float) $this->amount,
            'interest_rate' => $this->interest_rate === null ? null : (float) $this->interest_rate,
            'term_weeks' => $this->term_weeks === null ? null : (int) $this->term_weeks,
            'remaining_balance' => (float) $this->remaining_balance,
            'scheduled_weekly_payment' => (float) $this->scheduled_weekly_payment,
            'past_due_amount' => (float) $this->past_due_amount,
            'accrued_interest_due' => (float) $this->accrued_interest_due,
            'approved_at' => $this->iso($this->approved_at),
            'next_due_date' => $this->iso($this->next_due_date),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
            'current' => $this->when($hasActiveSummary, fn (): array => [
                'amount_due' => (float) $this->current_amount_due,
                'interest_due' => (float) $this->effective_interest_due_now,
                'total_owed' => (float) $this->total_owed_now,
                'cycle_start' => $this->cycle_start,
                'cycle_end' => $this->cycle_end,
                'cycle_paid' => (float) $this->cycle_paid,
                'cycle_remaining' => (float) $this->cycle_remaining,
                'days_to_due' => $this->days_to_due === null ? null : (int) $this->days_to_due,
            ]),
            'detail' => $this->when($this->detail !== null, fn (): array => $this->detailPayload()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(): array
    {
        $detail = (array) $this->detail;

        return [
            'payments_enabled' => (bool) $detail['loanPaymentsEnabled'],
            'next_minimum_payment' => (float) $detail['nextMinimumPayment'],
            'scheduled_weekly_payment' => (float) $detail['scheduledWeeklyPayment'],
            'next_payment_preview' => $detail['nextPaymentPreview'],
            'full_payoff_preview' => $detail['fullPayoffPreview'],
            'cycle' => $detail['cycleProgress'],
            'weeks_elapsed' => (int) $detail['weeksElapsed'],
            'paid' => [
                'total' => (float) $detail['totals']['paid_total'],
                'principal' => (float) $detail['totals']['paid_principal'],
                'interest' => (float) $detail['totals']['paid_interest'],
            ],
            'amortization_schedule' => array_values($detail['amortizationSchedule']),
            'payments' => LoanPaymentResource::collection($this->payments)->resolve(),
        ];
    }
}
