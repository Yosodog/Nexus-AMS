<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Api\ApiScopes;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreApiTokenRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'current_password' => ['required', 'string', 'current_password:web'],
            'scopes' => [$this->isRegeneration() ? 'nullable' : 'required', 'array', 'min:1'],
            'scopes.*' => ['string', 'distinct', Rule::in(array_keys(ApiScopes::grantableTo($user)))],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->isRegeneration()) {
                    return;
                }

                /** @var User $user */
                $user = $this->user();
                $staffScopes = array_filter($this->scopes(), ApiScopes::isStaff(...));

                if ($staffScopes !== [] && ! $user->hasEnabledTwoFactorAuthentication()) {
                    $validator->errors()->add(
                        'scopes',
                        'Turn on two-factor authentication before creating a token with staff scopes.',
                    );
                }

                if ($user->tokens()->count() >= (int) config('api.max_tokens_per_user', 10)) {
                    $validator->errors()->add(
                        'name',
                        'You have reached the limit of '.config('api.max_tokens_per_user', 10).' API tokens. Revoke one first.',
                    );
                }
            },
        ];
    }

    /**
     * The validated scopes for a new token.
     *
     * @return list<string>
     */
    public function scopes(): array
    {
        return array_values(array_unique(array_map(strval(...), (array) $this->input('scopes', []))));
    }

    public function isRegeneration(): bool
    {
        return $this->routeIs('user.settings.api-tokens.regenerate');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Provide a name for the token.',
            'name.max' => 'Token names may not be longer than 255 characters.',
            'expires_at.date' => 'Expiration must be a valid date.',
            'expires_at.after_or_equal' => 'Expiration must be today or later.',
            'current_password.required' => 'Enter your current password to manage API tokens.',
            'current_password.current_password' => 'The current password is incorrect.',
            'scopes.required' => 'Choose at least one scope for the token.',
            'scopes.min' => 'Choose at least one scope for the token.',
            'scopes.*.in' => 'One of the selected scopes is not available to your account.',
        ];
    }
}
