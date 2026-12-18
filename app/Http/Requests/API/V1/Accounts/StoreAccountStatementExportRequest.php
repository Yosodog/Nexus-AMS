<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Http\Requests\StoreAccountStatementExportRequest as WebStoreAccountStatementExportRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The statements page's export rules. An account that is not the caller's answers 404 instead of 403.
 */
class StoreAccountStatementExportRequest extends WebStoreAccountStatementExportRequest
{
    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException('Account not found.');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'account_id.required' => 'Choose the account to export.',
        ];
    }
}
