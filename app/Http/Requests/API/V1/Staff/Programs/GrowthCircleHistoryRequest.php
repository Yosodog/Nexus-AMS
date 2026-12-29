<?php

namespace App\Http\Requests\API\V1\Staff\Programs;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GrowthCircleHistoryRequest extends FormRequest
{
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'nation_id' => ['nullable', 'integer', 'min:1'],
            'account_id' => ['nullable', 'integer', 'min:1'],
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
            'from.date_format' => 'Write the start date as YYYY-MM-DD.',
            'to.date_format' => 'Write the end date as YYYY-MM-DD.',
            'nation_id.integer' => 'The nation ID must be a whole number.',
            'account_id.integer' => 'The account ID must be a whole number.',
        ];
    }

    /**
     * @return array{from?: string|null, to?: string|null, nation_id?: int|string|null, account_id?: int|string|null}
     */
    public function filters(): array
    {
        return $this->safe()->only(['from', 'to', 'nation_id', 'account_id']);
    }
}
