<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DeleteDirectDepositBracketsRequest extends FormRequest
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
            'selected' => 'required|array',
            'selected.*' => 'exists:direct_deposit_tax_brackets,id',
        ];
    }
}
