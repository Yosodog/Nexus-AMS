<?php

namespace App\Http\Requests\Admin\Raids;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changes how many of the top alliances by score are protected from raids. Shared by the admin page and the public API.
 */
class UpdateRaidTopCapRequest extends FormRequest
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
            'top_cap' => 'required|integer|min:1|max:1000',
        ];
    }
}
