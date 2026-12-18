<?php

namespace App\Http\Requests\API\V1\Programs;

use App\Services\MemberLoanService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Uses the same rules as the repayment form on the website. The loan comes from the URL.
 */
class StoreLoanPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return MemberLoanService::repaymentRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.exists' => 'The selected account could not be found.',
            'amount.min' => 'A payment must be at least $0.01.',
        ];
    }
}
