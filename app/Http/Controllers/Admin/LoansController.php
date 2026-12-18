<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LoanStatus;
use App\Http\Requests\Admin\ApproveLoanRequest;
use App\Http\Requests\Admin\UpdateLoanDefaultInterestRateRequest;
use App\Models\Loan;
use App\Services\AuditLogger;
use App\Services\Loans\LoanAdminReportService;
use App\Services\LoanService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LoansController
{
    use AuthorizesRequests;

    protected LoanService $loanService;

    protected AuditLogger $auditLogger;

    protected LoanAdminReportService $loanReports;

    public function __construct(LoanService $loanService, AuditLogger $auditLogger, LoanAdminReportService $loanReports)
    {
        $this->loanService = $loanService;
        $this->auditLogger = $auditLogger;
        $this->loanReports = $loanReports;
    }

    /**
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('view-loans');

        $totalApproved = Loan::whereIn('status', LoanStatus::activeValues())->count();
        $totalDenied = Loan::where('status', LoanStatus::Denied->value)->count();
        $pendingCount = Loan::where('status', LoanStatus::Pending->value)->count();
        $totalLoanedFunds = Loan::whereIn('status', LoanStatus::activeValues())->sum('amount');

        $pendingLoans = Loan::where('status', LoanStatus::Pending->value)->with('nation')->get();
        $activeLoans = Loan::whereIn('status', LoanStatus::activeValues())
            ->with(['nation', 'payments'])
            ->get()
            ->map(fn (Loan $loan): Loan => $this->loanReports->withActiveSummary($loan));

        $portfolioStats = $this->loanReports->portfolioStats($activeLoans);

        $defaultLoanInterestRate = SettingService::getDefaultLoanInterestRate();
        $loanApplicationsEnabled = SettingService::isLoanApplicationsEnabled();
        $loanPaymentsEnabled = SettingService::isLoanPaymentsEnabled();

        return view('admin.loans.index', compact(
            'totalApproved',
            'totalDenied',
            'pendingCount',
            'totalLoanedFunds',
            'portfolioStats',
            'pendingLoans',
            'activeLoans',
            'defaultLoanInterestRate',
            'loanApplicationsEnabled',
            'loanPaymentsEnabled'
        ));
    }

    /**
     * Approve a loan with modifications (amount, interest rate, term weeks).
     *
     * @throws AuthorizationException
     */
    public function approve(ApproveLoanRequest $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validated();

        $this->loanService->approveLoan(
            $loan,
            (float) $validated['amount'],
            (float) $validated['interest_rate'],
            (int) $validated['term_weeks']
        );

        return redirect()->route('admin.loans')->with('alert-message', 'Loan approved successfully! ✅')->with(
            'alert-type',
            'success'
        );
    }

    public function updateDefaultInterestRate(UpdateLoanDefaultInterestRateRequest $request): RedirectResponse
    {
        $previous = SettingService::getDefaultLoanInterestRate();
        $rate = (float) $request->validated()['default_interest_rate'];

        SettingService::setDefaultLoanInterestRate($rate);

        $this->auditLogger->success(
            category: 'settings',
            action: 'loan_default_interest_rate_updated',
            context: [
                'changes' => [
                    'loan_default_interest_rate' => [
                        'from' => $previous,
                        'to' => $rate,
                    ],
                ],
            ],
            message: 'Default loan interest rate updated.'
        );

        return redirect()->route('admin.loans')->with([
            'alert-message' => 'Default loan interest rate updated.',
            'alert-type' => 'success',
        ]);
    }

    public function updateLoanApplications(Request $request): RedirectResponse
    {
        $this->authorize('manage-loans');

        $request->validate([
            'loan_applications_enabled' => 'required|boolean',
        ]);

        $previous = SettingService::isLoanApplicationsEnabled();
        $enabled = $request->boolean('loan_applications_enabled');

        SettingService::setLoanApplicationsEnabled($enabled);

        $this->auditLogger->success(
            category: 'settings',
            action: 'loan_applications_updated',
            context: [
                'changes' => [
                    'loan_applications_enabled' => [
                        'from' => $previous,
                        'to' => $enabled,
                    ],
                ],
            ],
            message: 'Loan application availability updated.'
        );

        return redirect()->route('admin.loans')->with([
            'alert-message' => 'Loan application availability updated.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * Deny a loan application.
     *
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function deny(Loan $loan)
    {
        $this->authorize('manage-loans');

        $this->loanService->denyLoan($loan);

        return redirect()->route('admin.loans')->with('alert-message', 'Loan denied ❌')->with(
            'alert-type',
            'success'
        );
    }

    /**
     * Display the loan view/edit form.
     *
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function view(Loan $loan)
    {
        $this->authorize('view-loans');

        $loan->load(['payments.account', 'nation']);

        return view('admin.loans.view', [
            'loan' => $loan,
            ...$this->loanReports->detail($loan),
        ]);
    }

    /**
     * Handle the loan update request.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function update(Request $request, Loan $loan): RedirectResponse
    {
        $this->authorize('manage-loans');

        $this->loanService->updateLoan($loan, $request->only([
            'amount',
            'interest_rate',
            'term_weeks',
            'next_due_date',
            'remaining_balance',
        ]));

        return redirect()->route('admin.loans')->with('alert-message', 'Loan updated successfully! ✅')->with(
            'alert-type',
            'success'
        );
    }

    /**
     * @throws AuthorizationException
     */
    public function markAsPaid(Loan $loan): RedirectResponse
    {
        $this->authorize('manage-loans');

        // Ensure the loan is not already marked as paid
        if ($loan->status === LoanStatus::Paid) {
            return redirect()->route('admin.loans')->with(
                'alert-message',
                'This loan is already marked as paid.'
            )->with(
                'alert-type',
                'error'
            );
        }

        $this->loanService->markLoanAsPaid($loan);

        return redirect()->route('admin.loans')->with('alert-message', 'Loan successfully marked as paid! ✅')->with(
            'alert-type',
            'success'
        );
    }
}
