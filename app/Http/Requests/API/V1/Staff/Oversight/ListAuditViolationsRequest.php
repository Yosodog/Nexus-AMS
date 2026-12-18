<?php

namespace App\Http\Requests\API\V1\Staff\Oversight;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for one rule's current findings. The same filters as the admin violations page.
 */
class ListAuditViolationsRequest extends FormRequest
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
            'acknowledgement' => ['sometimes', 'nullable', 'string', Rule::in(['acknowledged', 'unacknowledged'])],
            'waiver' => ['sometimes', 'nullable', 'string', Rule::in(['active', 'none'])],
            'due' => ['sometimes', 'nullable', 'string', Rule::in(['overdue', 'upcoming', 'none'])],
            'target' => ['sometimes', 'nullable', 'string', 'max:255'],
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
            'acknowledgement.in' => 'The acknowledgement filter must be acknowledged or unacknowledged.',
            'waiver.in' => 'The waiver filter must be active or none.',
            'due.in' => 'The due filter must be overdue, upcoming or none.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->safe()->only(['acknowledgement', 'waiver', 'due', 'target']);
    }
}
