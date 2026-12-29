<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnrollDirectDepositRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $nationId = (int) ($this->user()?->nation_id ?? 0);

        return [
            'account_id' => [
                'required',
                Rule::exists('accounts', 'id')
                    ->where('nation_id', $nationId)
                    ->where('frozen', 0)
                    ->whereNull('deleted_at'),
            ],
        ];
    }
}
