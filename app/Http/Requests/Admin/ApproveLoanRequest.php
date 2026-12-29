<?php

namespace App\Http\Requests\Admin;

use App\Models\Loan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Approval terms for a pending loan. Shared by the admin page and the public API.
 */
class ApproveLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-loans') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:'.$this->requestedLoan()->amount],
            'interest_rate' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'term_weeks' => ['required', 'integer', 'between:1,52'],
        ];
    }

    /**
     * The admin page binds the loan as `Loan`, the public API as `loan`.
     */
    private function requestedLoan(): Loan
    {
        /** @var Loan $loan */
        $loan = $this->route('Loan') ?? $this->route('loan');

        return $loan;
    }
}
