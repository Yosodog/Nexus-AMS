<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\LoanPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
        $account = $this->account;

        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'principal_paid' => (float) $this->principal_paid,
            'interest_paid' => (float) $this->interest_paid,
            'payment_date' => $this->iso($this->payment_date),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
        ];
    }
}
