<?php

namespace App\Http\Controllers\API\V1\Accounts\Concerns;

use App\Models\Account;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

trait ResolvesOwnedAccounts
{
    /**
     * Answer 404 for any account that does not belong to the caller's nation,
     * so the existence of other members' accounts is never confirmed.
     */
    protected function ownedAccount(Request $request, Account $account): Account
    {
        abort_unless(
            $account->nation_id !== null && (int) $account->nation_id === $this->nationId($request),
            Response::HTTP_NOT_FOUND,
        );

        return $account;
    }
}
