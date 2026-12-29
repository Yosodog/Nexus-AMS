<?php

namespace App\Http\Requests\API\V1\Defense;

use Illuminate\Foundation\Http\FormRequest;

class WarStatsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'nation_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nation_id.integer' => 'The nation ID must be a number.',
            'from.date' => 'The start date must be a valid date, for example 2026-11-01.',
            'to.date' => 'The end date must be a valid date, for example 2026-11-30.',
        ];
    }
}
