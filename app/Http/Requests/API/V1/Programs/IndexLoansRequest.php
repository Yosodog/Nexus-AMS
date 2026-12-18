<?php

namespace App\Http\Requests\API\V1\Programs;

use App\Enums\LoanStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexLoansRequest extends FormRequest
{
    public const STATUS_ACTIVE = 'active';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in([self::STATUS_ACTIVE, ...LoanStatus::values()])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'Status must be one of: '.implode(', ', [self::STATUS_ACTIVE, ...LoanStatus::values()]).'.',
        ];
    }
}
