<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Http\Requests\MemberTransferSearchRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The accounts page's recipient search, with the search text sent as `query` instead of `q`.
 * Authorization (the caller must be in the alliance) is inherited unchanged.
 */
class SearchTransferRecipientsRequest extends MemberTransferSearchRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        return [
            'query' => $rules['q'],
            'limit' => $rules['limit'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'query.required' => 'Send the text to search for in the query parameter.',
            'query.min' => 'Search for at least 2 characters.',
            'query.max' => 'The search text may not be longer than 100 characters.',
            'limit.max' => 'At most 25 recipients can be returned.',
        ];
    }
}
