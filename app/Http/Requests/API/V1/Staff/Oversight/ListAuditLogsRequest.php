<?php

namespace App\Http\Requests\API\V1\Staff\Oversight;

use App\Services\AuditLogSearch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters for the audit log. The same filters as the admin audit-log page.
 */
class ListAuditLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-diagnostic-info') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...collect([...AuditLogSearch::EXACT_FILTERS, 'q'])
                ->mapWithKeys(fn (string $filter): array => [$filter => ['sometimes', 'nullable', 'string', 'max:255']])
                ->all(),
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
            '*.string' => 'Each filter must be a single text value.',
            '*.max' => 'Each filter may be at most 255 characters.',
        ];
    }
}
