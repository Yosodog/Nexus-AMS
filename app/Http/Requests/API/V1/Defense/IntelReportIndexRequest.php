<?php

namespace App\Http\Requests\API\V1\Defense;

use Illuminate\Foundation\Http\FormRequest;

class IntelReportIndexRequest extends FormRequest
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nation_id.integer' => 'The nation ID must be a number.',
            'nation_id.min' => 'The nation ID must be a positive number.',
        ];
    }
}
