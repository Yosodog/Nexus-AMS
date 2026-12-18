<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Controllers\API\V1\Staff\Finance\Concerns\RespondsWithFinanceResults;
use App\Http\Requests\Admin\ReconcileWithdrawalRequest;
use App\Http\Requests\API\V1\Staff\Finance\DenyWithdrawalRequest;
use App\Http\Requests\API\V1\Staff\Finance\ListWithdrawalsRequest;
use App\Http\Resources\API\V1\Staff\Finance\TransactionResource;
use App\Models\Transaction;
use App\Services\Finance\FinanceActionResult;
use App\Services\Finance\StaffWithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WithdrawalController extends ApiController
{
    use RespondsWithFinanceResults;

    public function __construct(private readonly StaffWithdrawalService $withdrawals) {}

    /**
     * Withdrawals to nations: those waiting for a decision, those needing reconciliation, or all of them.
     */
    public function index(ListWithdrawalsRequest $request): AnonymousResourceCollection
    {
        $query = match ($request->validated('status') ?? 'all') {
            'pending' => $this->withdrawals->pendingApprovalQuery(),
            'reconciliation' => $this->withdrawals->reconciliationQuery(),
            default => Transaction::query()
                ->with(['fromAccount.nation', 'fromAccount.user', 'nation'])
                ->where('transaction_type', 'withdrawal')
                ->whereNull('to_account_id')
                ->orderByDesc('created_at'),
        };

        return TransactionResource::collection(
            $query->orderByDesc('id')->paginate($this->perPage($request))->withQueryString()
        );
    }

    public function approve(Request $request, Transaction $transaction): JsonResponse
    {
        return $this->respond($this->withdrawals->approve($transaction, $this->apiUser($request)->id));
    }

    public function deny(DenyWithdrawalRequest $request, Transaction $transaction): JsonResponse
    {
        return $this->respond($this->withdrawals->deny(
            $transaction,
            $request->validated('reason'),
            $this->apiUser($request)->id,
        ));
    }

    public function reconcile(ReconcileWithdrawalRequest $request, Transaction $transaction): JsonResponse
    {
        return $this->respond($this->withdrawals->reconcile(
            $transaction,
            $request->validated(),
            $this->apiUser($request)->id,
            $request->ip(),
        ));
    }

    public function refund(Request $request, Transaction $transaction): JsonResponse
    {
        return $this->respond($this->withdrawals->refund($transaction, $this->apiUser($request)->id, $request->ip()));
    }

    public function unstuckRefund(Request $request, Transaction $transaction): JsonResponse
    {
        return $this->respond($this->withdrawals->unstuckRefund($transaction, $this->apiUser($request)->id, $request->ip()));
    }

    private function respond(FinanceActionResult $result): JsonResponse
    {
        if (! $result->successful) {
            return $this->refused($result);
        }

        /** @var Transaction $transaction */
        $transaction = $result->subject;
        $transaction->loadMissing(['nation', 'fromAccount']);

        return $this->ok([
            'message' => $result->message,
            'transaction' => (new TransactionResource($transaction))->resolve(),
        ]);
    }
}
