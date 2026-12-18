<?php

namespace App\Http\Requests\Admin;

use App\Services\Settings\ApiAccessSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApiAccessSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && (bool) $user->is_admin
            && ! $user->disabled
            && $user->hasPermission('manage-system');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'api_token_access_mode' => ['required', 'string', Rule::in(ApiAccessSettings::MODES)],
            'api_dangerous_endpoints_enabled' => ['required', 'boolean'],
            'current_password' => ['required', 'string', 'current_password:web'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'api_token_access_mode.in' => 'Choose whether API tokens are on, read-only or off.',
            'current_password.required' => 'Enter your current password to change API access.',
            'current_password.current_password' => 'The current password is incorrect.',
        ];
    }
}
