<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDirectDepositBracketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-dd') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'city_number' => 'required|integer|min:0|unique:direct_deposit_tax_brackets,city_number',
        ];
    }
}
