<?php

namespace App\Http\Controllers\API\V1\Accounts;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Accounts\AccountStatementRequest;
use App\Http\Requests\API\V1\Accounts\StoreAccountStatementExportRequest;
use App\Http\Resources\API\V1\Accounts\AccountStatementExportResource;
use App\Http\Resources\API\V1\Accounts\AccountStatementRowResource;
use App\Models\AccountStatementExport;
use App\Services\Finance\AccountStatementExportService;
use App\Services\Finance\MemberAccountStatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountStatementController extends ApiController
{
    public function __construct(
        private readonly MemberAccountStatementService $statements,
        private readonly AccountStatementExportService $exports,
    ) {}

    /**
     * The statement of one account: every movement from every source, filtered and paginated.
     */
    public function index(AccountStatementRequest $request): AnonymousResourceCollection|JsonResponse
    {
        $this->nationId($request);
        $accounts = $this->exports->ownedAccounts($this->apiUser($request));

        if ($accounts->isEmpty()) {
            return $this->fail('You have no accounts yet. Create one first.', 'no_accounts', Response::HTTP_NOT_FOUND);
        }

        $account = $this->exports->selectedAccount($accounts, $request->validated('account_id'));
        $filters = $this->statements->normalizeFilters($request->validated());

        return AccountStatementRowResource::collection(
            $this->statements->paginate($account, $filters, $this->perPage($request))
        )->additional([
            'meta' => [
                'account' => ['id' => $account->id, 'name' => $account->name],
                'filters' => $filters,
            ],
        ]);
    }

    /**
     * Queue a CSV export of a statement, or return the identical export that is still being prepared.
     */
    public function storeExport(StoreAccountStatementExportRequest $request): JsonResponse
    {
        $this->nationId($request);
        $user = $this->apiUser($request);
        $account = $this->exports->ownedAccount($user, $request->integer('account_id'));
        $filters = $this->statements->normalizeFilters($request->validated());

        [$export, $created] = $this->exports->requestQueuedExport(
            $user,
            $account,
            $filters,
            $this->statements->count($account, $filters),
        );

        return (new AccountStatementExportResource($export->refresh()))
            ->additional(['meta' => ['created' => $created]])
            ->response()
            ->setStatusCode($created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * The current state of one of the caller's exports.
     */
    public function showExport(Request $request, AccountStatementExport $statementExport): AccountStatementExportResource
    {
        $export = $this->exports->ownedExport($this->apiUser($request), $statementExport);
        $this->exports->markExpired($export);

        return new AccountStatementExportResource($export);
    }

    /**
     * Download a finished export as a CSV file.
     */
    public function downloadExport(Request $request, AccountStatementExport $statementExport): StreamedResponse
    {
        return $this->exports->download($this->apiUser($request), $statementExport);
    }
}
