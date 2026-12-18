<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Controllers\API\V1\Staff\Finance\Concerns\RespondsWithFinanceResults;
use App\Http\Requests\API\V1\Staff\Finance\AdjustAccountBalanceRequest;
use App\Http\Resources\API\V1\Staff\Finance\AccountAdjustmentResource;
use App\Http\Resources\API\V1\Staff\Finance\AccountResource;
use App\Http\Resources\API\V1\Staff\Finance\TransactionResource;
use App\Models\Account;
use App\Models\Offshore;
use App\Services\AccountService;
use App\Services\Finance\StaffAccountService;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use App\Services\PWHelperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class AccountController extends ApiController
{
    use RespondsWithFinanceResults;

    public function __construct(private readonly StaffAccountService $accounts) {}

    /**
     * Accounts of nations in our alliances. Alliance liquidity is added for staff who may see it.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $accounts = $this->accounts->allianceAccountsQuery()
            ->with('nation:id,nation_name,leader_name,alliance_id')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        $collection = AccountResource::collection($accounts);

        if (! $this->accounts->canViewAllianceLiquidity($this->apiUser($request))) {
            return $collection;
        }

        return $collection->additional(['meta' => ['alliance_liquidity' => $this->allianceLiquidity()]]);
    }

    /**
     * One account with its owner and any withdrawals stuck in the pending state.
     */
    public function show(Account $account): JsonResponse
    {
        $account->load(['nation:id,nation_name,leader_name,alliance_id', 'user']);

        return $this->ok([
            ...(new AccountResource($account))->resolve(),
            'stuck_withdrawals' => TransactionResource::collection(
                $this->accounts->stuckWithdrawalsQuery($account)->get()
            )->resolve(),
        ]);
    }

    /**
     * Ledger rows into or out of the account, newest first.
     */
    public function transactions(Request $request, Account $account): AnonymousResourceCollection
    {
        return TransactionResource::collection(
            AccountService::getRelatedTransactions($account, $this->perPage($request))
        );
    }

    /**
     * Manual balance changes staff made to the account, newest first.
     */
    public function adjustments(Request $request, Account $account): AnonymousResourceCollection
    {
        return AccountAdjustmentResource::collection(
            AccountService::getRelatedManualTransactions($account, $this->perPage($request))
        );
    }

    public function freeze(Account $account): JsonResponse
    {
        return $this->frozenResponse($account, $this->accounts->setFrozen($account, true));
    }

    public function unfreeze(Account $account): JsonResponse
    {
        return $this->frozenResponse($account, $this->accounts->setFrozen($account, false));
    }

    /**
     * Add to or subtract from the account balance, exactly as the admin account page does.
     */
    public function adjust(AdjustAccountBalanceRequest $request, Account $account): JsonResponse
    {
        $adjustment = $this->accounts->adjustBalance(
            $account,
            $request->only([...PWHelperService::resources(), 'note']),
            $this->apiUser($request)->id,
            $request->ip(),
            $this->durableIdempotencyUuid($request),
        );

        return $this->ok([
            'replayed' => ! $adjustment->wasRecentlyCreated,
            'adjustment' => (new AccountAdjustmentResource($adjustment))->resolve(),
            'account' => (new AccountResource($account->refresh()))->resolve(),
        ], status: $adjustment->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function frozenResponse(Account $account, bool $changed): JsonResponse
    {
        return $this->ok([
            'changed' => $changed,
            'account' => (new AccountResource($account->refresh()))->resolve(),
        ]);
    }

    /**
     * The cached main bank and enabled offshore balances the accounts dashboard shows.
     *
     * @return array{main_bank: array{balances: array<string, float>, cached_at: string|null}, offshores: list<array{id: int, name: string, balances: array<string, float>, cached_at: string|null}>}
     */
    private function allianceLiquidity(): array
    {
        $mainBank = app(MainBankService::class)->getCachedSnapshot();
        $offshoreService = app(OffshoreService::class);

        return [
            'main_bank' => [
                'balances' => $this->balances($mainBank['balances'] ?? []),
                'cached_at' => ($mainBank['cached_at'] ?? null)?->toIso8601String(),
            ],
            'offshores' => $offshoreService->all()
                ->map(function (Offshore $offshore) use ($offshoreService): array {
                    $snapshot = $offshoreService->getCachedSnapshot($offshore);

                    return [
                        'id' => $offshore->id,
                        'name' => $offshore->name,
                        'balances' => $this->balances($snapshot['balances'] ?? []),
                        'cached_at' => ($snapshot['cached_at'] ?? null)?->toIso8601String(),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $balances
     * @return array<string, float>
     */
    private function balances(array $balances): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($balances[$resource] ?? 0)])
            ->all();
    }
}
