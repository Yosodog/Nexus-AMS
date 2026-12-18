<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\API\V1\Programs\IndexLoansRequest;
use App\Http\Requests\API\V1\Programs\StoreLoanApplicationRequest;
use App\Http\Requests\API\V1\Programs\StoreLoanPaymentRequest;
use App\Http\Resources\API\V1\Programs\LoanDetailResource;
use App\Http\Resources\API\V1\Programs\LoanPaymentResource;
use App\Http\Resources\API\V1\Programs\LoanResource;
use App\Models\Account;
use App\Models\Loan;
use App\Models\Nation;
use App\Services\MemberLoanService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class LoanController extends ProgramApiController
{
    public function __construct(private readonly MemberLoanService $memberLoans) {}

    /**
     * The caller's loans, newest first. Active loans carry the payment figures the loans page shows.
     */
    public function index(IndexLoansRequest $request): AnonymousResourceCollection
    {
        $nation = $this->nation($request);
        $status = $request->validated('status');

        $query = $status === IndexLoansRequest::STATUS_ACTIVE
            ? $this->memberLoans->activeLoansQuery($nation)->orderBy('created_at', 'desc')
            : $this->memberLoans->historyQuery($nation)
                ->when($status !== null, fn ($loans) => $loans->where('status', $status));

        $loans = $query
            ->orderByDesc('id')
            ->with('account')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $paymentsEnabled = SettingService::isLoanPaymentsEnabled();

        $loans->getCollection()
            ->filter(fn (Loan $loan): bool => $this->memberLoans->isActive($loan))
            ->each(fn (Loan $loan): Loan => $this->memberLoans->attachPaymentFigures($loan, $paymentsEnabled));

        return LoanResource::collection($loans)->additional([
            'meta' => [
                'applications_open' => $this->memberLoans->applicationsOpen(),
                'payments_enabled' => $paymentsEnabled,
                'payments_paused_at' => SettingService::getLoanPaymentsPausedAt()?->toIso8601String(),
            ],
        ]);
    }

    /**
     * One of the caller's loans with its payments.
     */
    public function show(Request $request, string $loan): LoanDetailResource
    {
        return $this->detail($this->ownedLoan($this->nation($request), $loan));
    }

    /**
     * Apply for a loan, through the same checks as the loans page.
     */
    public function storeApplication(StoreLoanApplicationRequest $request): JsonResponse
    {
        $nation = $this->nation($request);
        $account = Account::findOrFail($request->integer('account_id'));

        $loan = $this->memberLoans->apply(
            $nation,
            $account,
            (float) $request->validated('amount'),
            (int) $request->validated('term_weeks'),
        );

        return (new LoanResource($loan->fresh(['account'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Pay toward one of the caller's loans from one of their accounts.
     */
    public function storePayment(StoreLoanPaymentRequest $request, string $loan): JsonResponse
    {
        $nation = $this->nation($request);
        $ownedLoan = $this->ownedLoan($nation, $loan);
        $account = Account::findOrFail($request->integer('account_id'));

        $this->memberLoans->repay($nation, $ownedLoan, $account, (float) $request->validated('amount'));

        $payment = $ownedLoan->payments()->with('account')->latest('id')->first();

        return $this->created([
            'payment' => $payment === null ? null : new LoanPaymentResource($payment),
            'loan' => $this->detail($ownedLoan->fresh()),
        ]);
    }

    /**
     * Another member's loan is reported exactly like a loan that does not exist.
     */
    private function ownedLoan(Nation $nation, string $loanId): Loan
    {
        return Loan::query()
            ->where('nation_id', $nation->id)
            ->findOrFail((int) $loanId);
    }

    private function detail(Loan $loan): LoanDetailResource
    {
        $loan->load([
            'account',
            'payments' => fn ($payments) => $payments->orderByDesc('payment_date')->orderByDesc('id'),
            'payments.account',
        ]);

        if ($this->memberLoans->isActive($loan)) {
            $this->memberLoans->attachPaymentFigures($loan);
        }

        return new LoanDetailResource($loan);
    }
}
