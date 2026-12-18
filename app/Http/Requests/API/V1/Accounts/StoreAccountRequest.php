<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Http\Requests\CreateAccountRequest;

/**
 * Same rules as the accounts page; only the wording of the refusals is API-specific.
 */
class StoreAccountRequest extends CreateAccountRequest
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Give the account a name.',
            'name.max' => 'The account name may not be longer than 255 characters.',
            'name.unique' => 'You already have an account with that name.',
        ];
    }
}
