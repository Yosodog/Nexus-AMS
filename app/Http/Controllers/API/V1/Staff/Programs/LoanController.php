<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Enums\LoanStatus;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\ApproveLoanRequest;
use App\Http\Requests\API\V1\Staff\Programs\ListLoansRequest;
use App\Http\Resources\API\V1\Staff\Programs\LoanResource;
use App\Models\Loan;
use App\Services\Loans\LoanAdminReportService;
use App\Services\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Loan review and servicing. Decisions and edits run through LoanService, exactly like the admin page:
 * the self-approval rule, term validation, membership re-checks, the payout and the audit log.
 */
class LoanController extends ApiController
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly LoanAdminReportService $loanReports,
    ) {}

    public function index(ListLoansRequest $request): AnonymousResourceCollection
    {
        $statuses = $request->statuses();

        $loans = Loan::query()
            ->with('nation:id,leader_name,nation_name')
            ->when($statuses !== null, fn ($query) => $query->whereIn('status', $statuses))
            ->when($request->filled('nation_id'), fn ($query) => $query->where('nation_id', $request->integer('nation_id')))
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $loans->getCollection()->each(fn (Loan $loan): Loan => $this->present($loan));

        return LoanResource::collection($loans)->additional([
            'meta' => [
                'pending_count' => $this->loanService->countPending(),
            ],
        ]);
    }

    public function show(Loan $loan): LoanResource
    {
        return $this->detailed($loan);
    }

    public function approve(ApproveLoanRequest $request, Loan $loan): LoanResource
    {
        $validated = $request->validated();

        $loan = $this->loanService->approveLoan(
            $loan,
            (float) $validated['amount'],
            (float) $validated['interest_rate'],
            (int) $validated['term_weeks']
        );

        return $this->detailed($loan);
    }

    public function deny(Loan $loan): LoanResource
    {
        $this->loanService->denyLoan($loan);

        return $this->detailed($loan->refresh());
    }

    public function update(Request $request, Loan $loan): LoanResource
    {
        $loan = $this->loanService->updateLoan($loan, $request->only([
            'amount',
            'interest_rate',
            'term_weeks',
            'next_due_date',
            'remaining_balance',
        ]));

        return $this->detailed($loan);
    }

    public function markPaid(Loan $loan): JsonResponse|LoanResource
    {
        if ($loan->status === LoanStatus::Paid) {
            return $this->fail('This loan is already marked as paid.', 'already_paid');
        }

        $this->loanService->markLoanAsPaid($loan);

        return $this->detailed($loan->refresh());
    }

    /**
     * Loans being repaid carry what they owe today, like the active table on the admin page.
     */
    private function present(Loan $loan): Loan
    {
        if ($loan->status instanceof LoanStatus && $loan->status->isActive()) {
            $this->loanReports->withActiveSummary($loan);
        }

        return $loan;
    }

    private function detailed(Loan $loan): LoanResource
    {
        $loan->load(['payments.account', 'nation']);
        $detail = $this->loanReports->detail($loan);

        return (new LoanResource($this->present($loan)))->withDetail($detail);
    }
}
