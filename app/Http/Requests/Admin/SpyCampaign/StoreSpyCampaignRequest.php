<?php

namespace App\Http\Requests\Admin\SpyCampaign;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a spy campaign. Shared by the admin page and the public API.
 */
class StoreSpyCampaignRequest extends FormRequest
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
            'settings.min_success_chance' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
