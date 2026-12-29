<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Loan;
use App\Services\LoanService;
use App\Services\MemberLoanService;
use App\Services\SettingService;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoansController extends Controller
{
    public function __construct(
        private LoanService $loanService,
        private MemberLoanService $memberLoanService,
    ) {}

    public function apply(Request $request): RedirectResponse
    {
        if (! $this->memberLoanService->applicationsOpen()) {
            return redirect()->back()->with('alert-message', MemberLoanService::APPLICATIONS_CLOSED_MESSAGE)->with(
                'alert-type',
                'error'
            );
        }

        $request->validate(MemberLoanService::applicationRules());

        $nation = Auth::user()->nation;
        $account = Account::findOrFail($request->account_id);

        try {
            $this->memberLoanService->apply($nation, $account, $request->amount, $request->term_weeks);

            return redirect()->back()->with('alert-message', 'Loan application submitted.')->with(
                'alert-type',
                'success'
            );
        } catch (Exception $e) {
            return redirect()->back()->with('alert-message', $e->getMessage())->with('alert-type', 'error');
        }
    }

    public function index(): View
    {
        $nation = Auth::user()->nation;
        $loanPaymentsEnabled = SettingService::isLoanPaymentsEnabled();
        $loanPaymentsPausedAt = SettingService::getLoanPaymentsPausedAt();
        $loanApplicationsEnabled = $this->memberLoanService->applicationsOpen();

        // Get only active loans (approved and not fully paid)
        $activeLoans = $this->memberLoanService->activeLoansWithPaymentFigures($nation);

        // Fetch all loans for history (pending, denied, and paid)
        $loanHistory = $this->memberLoanService->historyQuery($nation)
            ->with('account')
            ->get();

        // Fetch all accounts
        $accounts = $nation->accounts;

        return view('loans.index', compact(
            'activeLoans',
            'loanHistory',
            'accounts',
            'loanPaymentsEnabled',
            'loanPaymentsPausedAt',
            'loanApplicationsEnabled'
        ));
    }

    /**
     * @throws ValidationException
     */
    public function repay(Request $request): RedirectResponse
    {
        $request->validate([
            'loan_id' => 'required|exists:loans,id',
            ...MemberLoanService::repaymentRules(),
        ]);

        $loan = Loan::findOrFail($request->loan_id);
        $account = Account::findOrFail($request->account_id);
        $userNation = Auth::user()->nation;

        $this->memberLoanService->assertRepaymentOwnership($userNation, $loan, $account);

        // Process the loan repayment
        try {
            $this->loanService->repayLoan($loan, $account, $request->amount);

            return redirect()->back()->with('alert-message', 'Loan payment received.')->with(
                'alert-type',
                'success'
            );
        } catch (Exception $e) {
            return redirect()->back()->with('alert-message', $e->getMessage())->with('alert-type', 'error');
        }
    }
}
