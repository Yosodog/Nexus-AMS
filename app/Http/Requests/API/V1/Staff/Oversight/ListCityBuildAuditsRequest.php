<?php

namespace App\Http\Requests\API\V1\Staff\Oversight;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Search for the member city build audit. The same search as the admin page.
 */
class ListCityBuildAuditsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-audits') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'search.string' => 'The search must be a nation name, a leader name or a nation ID.',
        ];
    }

    public function search(): string
    {
        return trim((string) $this->validated('search'));
    }
}
