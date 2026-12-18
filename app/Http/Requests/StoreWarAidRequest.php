<?php

namespace App\Http\Requests;

use App\Services\PWHelperService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The fields of a war aid request. The website validates with `fieldRules()` after its
 * "war aid enabled" check; the public API resolves this request for the same rules.
 */
class StoreWarAidRequest extends FormRequest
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
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function fieldRules(): array
    {
        return [
            'account_id' => ['required', 'exists:accounts,id'],
            'note' => ['required', 'string', 'max:255'],
            ...collect(PWHelperService::resources())
                ->mapWithKeys(fn ($r) => [$r => ['nullable', 'integer', 'min:0']])
                ->toArray(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_id.required' => 'Choose the account that should receive the war aid.',
            'account_id.exists' => 'The selected account does not exist.',
            'note.required' => 'Explain what the war aid is for.',
        ];
    }
}
