<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Http\Requests\AccountStatementRequest as WebAccountStatementRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The statements page's filters. An account that is not the caller's answers 404 instead of 403.
 */
class AccountStatementRequest extends WebAccountStatementRequest
{
    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException('Account not found.');
    }
}
