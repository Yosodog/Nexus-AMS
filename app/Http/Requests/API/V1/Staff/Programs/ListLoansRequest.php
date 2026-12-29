<?php

namespace App\Http\Requests\API\V1\Staff\Programs;

use App\Enums\LoanStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListLoansRequest extends FormRequest
{
    /**
     * `active` is shorthand for the loans being repaid: approved and missed.
     */
    public const ACTIVE = 'active';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in([self::ACTIVE, ...LoanStatus::values()])],
            'nation_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Status must be active, pending, approved, denied, paid or missed.',
            'nation_id.integer' => 'The nation ID must be a whole number.',
        ];
    }

    /**
     * The stored statuses the filter selects, or null for every loan.
     *
     * @return list<string>|null
     */
    public function statuses(): ?array
    {
        $status = $this->validated('status');

        return match (true) {
            $status === null => null,
            $status === self::ACTIVE => LoanStatus::activeValues(),
            default => [$status],
        };
    }
}
