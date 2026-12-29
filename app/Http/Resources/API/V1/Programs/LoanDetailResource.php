<?php

namespace App\Http\Resources\API\V1\Programs;

use Illuminate\Http\Request;

/**
 * One loan with its payments and, while it is active, its amortization schedule.
 */
class LoanDetailResource extends LoanResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'amortization_schedule' => $this->hasPaymentFigures()
                ? array_values((array) $this->amortization_schedule)
                : [],
            'payments' => LoanPaymentResource::collection($this->relationLoaded('payments') ? $this->payments : []),
        ];
    }
}
