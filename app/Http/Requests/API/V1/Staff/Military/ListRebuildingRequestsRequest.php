<?php

namespace App\Http\Requests\API\V1\Staff\Military;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListRebuildingRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-rebuilding') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:pending,approved,denied,expired'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The status filter must be pending, approved, denied or expired.',
        ];
    }
}
