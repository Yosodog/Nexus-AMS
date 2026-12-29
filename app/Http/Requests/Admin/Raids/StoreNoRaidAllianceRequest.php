<?php

namespace App\Http\Requests\Admin\Raids;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adds an alliance to the no-raid list. Shared by the admin page and the public API.
 */
class StoreNoRaidAllianceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-raids') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'alliance_id' => [
                'required',
                'integer',
                'unique:no_raid_list,alliance_id',
                'exists:alliances,id',
            ],
        ];
    }
}
