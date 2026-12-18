<?php

namespace App\Http\Controllers\API\V1\Accounts;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Accounts\StoreAccountTransferRequest;
use App\Http\Resources\API\V1\Accounts\AccountTransferResultResource;
use App\Services\Finance\MemberAccountTransferService;
use App\Services\PWHelperService;
use Illuminate\Http\JsonResponse;

class AccountTransferController extends ApiController
{
    public function __construct(private readonly MemberAccountTransferService $transfers) {}

    /**
     * Move resources out of one of the caller's accounts: to another of their accounts,
     * to another member's account (held until that member accepts), or to their nation.
     */
    public function store(StoreAccountTransferRequest $request): JsonResponse
    {
        $this->nationId($request);

        $result = $this->transfers->transfer(
            $this->apiUser($request),
            (int) $request->input('from'),
            $request->input('to'),
            $request->only(PWHelperService::resources())
        );

        return (new AccountTransferResultResource($result))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
