<?php

namespace App\Http\Requests\API\V1\Staff\People;

use App\Enums\ApplicationStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListApplicationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-applications') === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(array_map(strtolower(...), ApplicationStatus::values()))],
            'nation_id' => ['sometimes', 'integer', 'min:1'],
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
            'status.in' => 'Status must be pending, approved, denied or cancelled.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->query('status'))) {
            $this->merge(['status' => strtolower($this->query('status'))]);
        }
    }

    public function status(): ?ApplicationStatus
    {
        $status = $this->validated('status');

        return $status === null ? null : ApplicationStatus::from(strtoupper((string) $status));
    }
}
