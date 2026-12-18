<?php

namespace App\Http\Requests\API\V1\Staff\People;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListMembersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-members') === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'inactive' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'search.max' => 'The search text may not be longer than 100 characters.',
            'inactive.boolean' => 'Use inactive=1 to list only inactive members or inactive=0 to list only active members.',
        ];
    }

    public function searchTerm(): string
    {
        return mb_strtolower(trim((string) $this->validated('search', '')));
    }

    /**
     * Null means both active and inactive members are listed.
     */
    public function inactiveFilter(): ?bool
    {
        return $this->has('inactive') ? $this->boolean('inactive') : null;
    }
}
