<?php

namespace App\Http\Requests\Admin\SpyCampaign;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adds an allied or enemy alliance to a spy campaign. Shared by the admin page and the public API.
 */
class StoreSpyCampaignAllianceRequest extends FormRequest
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
            'alliance_id' => ['required', 'exists:alliances,id'],
            'role' => ['required', 'in:ally,enemy'],
        ];
    }
}
