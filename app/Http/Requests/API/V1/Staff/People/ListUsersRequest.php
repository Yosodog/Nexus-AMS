<?php

namespace App\Http\Requests\API\V1\Staff\People;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The same filters as the admin user directory. The admin page silently falls back to its
 * defaults for unknown values; the API rejects them so a typo is not mistaken for a filter.
 */
class ListUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-users') === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['enabled', 'disabled', 'all'])],
            'verification' => ['sometimes', Rule::in(['any', 'verified', 'unverified'])],
            'is_admin' => ['sometimes', 'boolean'],
            'alliance_member' => ['sometimes', 'boolean'],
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
            'status.in' => 'Status must be enabled, disabled or all.',
            'verification.in' => 'Verification must be any, verified or unverified.',
        ];
    }
}
