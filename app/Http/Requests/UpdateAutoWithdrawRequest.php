<?php

namespace App\Http\Requests;

use App\Services\PWHelperService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared by the member accounts page and the public API. Every resource must be sent,
 * and each one may only point at an account of the caller's own nation.
 */
class UpdateAutoWithdrawRequest extends FormRequest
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
        $nationId = $this->user()->nation_id;

        $rules = [
            'settings' => ['required', 'array'],
        ];

        foreach (PWHelperService::resources(false) as $resource) {
            $rules["settings.{$resource}.account_id"] = [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where('nation_id', $nationId),
            ];
            $rules["settings.{$resource}.threshold"] = ['required', 'integer', 'min:0'];
            $rules["settings.{$resource}.withdraw_amount"] = ['required', 'integer', 'min:0'];
            $rules["settings.{$resource}.enabled"] = ['nullable', 'boolean'];
        }

        return $rules;
    }
}
