<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreMMRTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-mmr') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'city_count' => 'required|integer|min:1|unique:mmr_tiers,city_count',
        ];
    }
}
