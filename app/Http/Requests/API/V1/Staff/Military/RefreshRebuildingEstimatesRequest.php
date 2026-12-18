<?php

namespace App\Http\Requests\API\V1\Staff\Military;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RefreshRebuildingEstimatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-rebuilding') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cycle_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cycle_id.integer' => 'The cycle ID must be a whole number.',
            'cycle_id.min' => 'The cycle ID must be 1 or higher.',
        ];
    }
}
