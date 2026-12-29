<?php

namespace App\Http\Requests\Admin\SpyCampaign;

use App\Enums\SpyCampaignStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Updates a spy campaign. Shared by the admin page and the public API.
 */
class UpdateSpyCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-spies') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string', Rule::in(SpyCampaignStatus::values())],
            'settings.min_success_chance' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The status must be draft, active or archived.',
        ];
    }
}
