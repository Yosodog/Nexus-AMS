<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\LoanPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One payment made toward a loan.
 *
 * @mixin LoanPayment
 */
class LoanPaymentResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'loan_id' => (int) $this->loan_id,
            'amount' => (float) $this->amount,
            'principal_paid' => (float) $this->principal_paid,
            'interest_paid' => (float) $this->interest_paid,
            'account_id' => (int) $this->account_id,
            'account' => $this->accountSummary($this->relationLoaded('account') ? $this->account : null),
            'paid_at' => $this->isoDate($this->payment_date),
        ];
    }
}
