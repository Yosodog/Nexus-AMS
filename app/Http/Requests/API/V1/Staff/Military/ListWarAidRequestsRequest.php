<?php

namespace App\Http\Requests\API\V1\Staff\Military;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListWarAidRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-war-aid') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:pending,approved,denied'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The status filter must be pending, approved or denied.',
        ];
    }
}
