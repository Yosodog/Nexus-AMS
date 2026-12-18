<?php

namespace App\Http\Requests\API\V1\Programs;

use App\Services\MemberLoanService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Uses the same rules as the loan application form on the website.
 */
class StoreLoanApplicationRequest extends FormRequest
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
        return MemberLoanService::applicationRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.min' => 'The smallest loan you can apply for is $100,000.',
            'account_id.exists' => 'The selected account could not be found.',
            'term_weeks.max' => 'A loan term can be at most 52 weeks.',
        ];
    }
}
