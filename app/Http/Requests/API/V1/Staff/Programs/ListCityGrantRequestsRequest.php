<?php

namespace App\Http\Requests\API\V1\Staff\Programs;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCityGrantRequestsRequest extends FormRequest
{
    public const STATUSES = ['pending', 'approved', 'denied'];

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
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'city_number' => ['nullable', 'integer', 'min:1'],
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
            'status.in' => 'Status must be pending, approved or denied.',
            'city_number.integer' => 'The city number must be a whole number.',
            'nation_id.integer' => 'The nation ID must be a whole number.',
        ];
    }
}
