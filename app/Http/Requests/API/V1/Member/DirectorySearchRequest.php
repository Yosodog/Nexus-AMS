<?php

namespace App\Http\Requests\API\V1\Member;

use Illuminate\Foundation\Http\FormRequest;

class DirectorySearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'query' => ['nullable', 'string', 'max:64', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'alliance_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'query.max' => 'Search for at most 64 characters.',
            'query.not_regex' => 'The search text contains characters that cannot be searched.',
            'alliance_id.integer' => 'alliance_id must be a Politics & War alliance ID.',
        ];
    }

    public function searchText(): string
    {
        return trim((string) $this->query('query', ''));
    }
}
