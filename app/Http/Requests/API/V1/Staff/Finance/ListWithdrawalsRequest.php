<?php

namespace App\Http\Requests\API\V1\Staff\Finance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListWithdrawalsRequest extends FormRequest
{
    public const STATUSES = ['all', 'pending', 'reconciliation'];

    public function authorize(): bool
    {
        return $this->user()?->canAny(['view-accounts', 'manage-accounts']) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The status filter must be one of: all, pending, reconciliation.',
        ];
    }
}
