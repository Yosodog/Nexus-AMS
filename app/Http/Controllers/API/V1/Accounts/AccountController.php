<?php

namespace App\Http\Controllers\API\V1\Accounts;

use App\Http\Controllers\API\V1\Accounts\Concerns\ResolvesOwnedAccounts;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Accounts\StoreAccountRequest;
use App\Http\Resources\API\V1\Accounts\AccountResource;
use App\Http\Resources\API\V1\Accounts\AccountTransactionResource;
use App\Models\Account;
use App\Services\AccountService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class AccountController extends ApiController
{
    use ResolvesOwnedAccounts;

    /**
     * One of the caller's accounts with its balances.
     */
    public function show(Request $request, Account $account): AccountResource
    {
        return new AccountResource($this->ownedAccount($request, $account));
    }

    /**
     * The account's ledger, newest first. Same rows as the account page.
     */
    public function transactions(Request $request, Account $account): AnonymousResourceCollection
    {
        $account = $this->ownedAccount($request, $account);

        return AccountTransactionResource::collection(
            AccountService::getRelatedTransactions($account, $this->perPage($request))
        );
    }

    /**
     * Open a new, empty account for the caller's nation.
     */
    public function store(StoreAccountRequest $request): JsonResponse
    {
        $nationId = $this->nationId($request);

        try {
            $account = AccountService::createAccount($nationId, (string) $request->validated('name'));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => ['You already have an account with that name.'],
            ]);
        }

        return (new AccountResource($account->refresh()))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    /**
     * Delete an empty account with nothing pending against it.
     */
    public function destroy(Request $request, Account $account): JsonResponse
    {
        $account = $this->ownedAccount($request, $account);

        AccountService::deleteAccount($account, $this->nationId($request));

        return $this->ok(['id' => $account->id, 'deleted' => true]);
    }
}
