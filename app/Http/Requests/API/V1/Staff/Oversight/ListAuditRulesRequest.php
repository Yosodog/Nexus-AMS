<?php

namespace App\Http\Requests\API\V1\Staff\Oversight;

use App\Enums\AuditEvaluationStatus;
use App\Enums\AuditPriority;
use App\Enums\AuditTargetType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for the audit rule list. The same filters as the admin rules page.
 */
class ListAuditRulesRequest extends FormRequest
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
            'target' => ['sometimes', 'nullable', 'string', Rule::in(AuditTargetType::values())],
            'priority' => ['sometimes', 'nullable', 'string', Rule::in(AuditPriority::values())],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(AuditEvaluationStatus::values())],
            'enabled' => ['sometimes', 'nullable', 'string', Rule::in(['0', '1'])],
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
            'target.in' => 'The target must be nation or city.',
            'priority.in' => 'The priority must be high, medium, low or info.',
            'status.in' => 'The status is not a known evaluation status.',
            'enabled.in' => 'Use enabled=1 for enabled rules or enabled=0 for disabled rules.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->safe()->only(['target', 'priority', 'status', 'enabled', 'search']);
    }
}
