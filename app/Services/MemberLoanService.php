<?php

namespace App\Services;

use App\Enums\LoanStatus;
use App\Exceptions\UserErrorException;
use App\Models\Account;
use App\Models\Loan;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The member side of loans: what the loans page shows and the checks a member's
 * application or repayment must pass. The website and the public API both go through
 * this class so the two cannot drift apart.
 */
class MemberLoanService
{
    public const APPLICATIONS_CLOSED_MESSAGE = 'Loan applications are currently closed.';

    public function __construct(private readonly LoanService $loanService) {}

    /**
     * @return array<string, list<string>>
     */
    public static function applicationRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:100000'],
            'account_id' => ['required', 'exists:accounts,id'],
            'term_weeks' => ['required', 'integer', 'min:1', 'max:52'],
        ];
    }

    /**
     * Rules for a repayment, without the loan itself (the website sends it in the
     * form, the API names it in the URL).
     *
     * @return array<string, list<string>>
     */
    public static function repaymentRules(): array
    {
        return [
            'account_id' => ['required', 'exists:accounts,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    public function applicationsOpen(): bool
    {
        return SettingService::isLoanApplicationsEnabled();
    }

    /**
     * Submit a loan application after the same checks the loans page runs.
     *
     * @throws UserErrorException
     * @throws ValidationException
     */
    public function apply(Nation $nation, Account $account, float $amount, int $termWeeks): Loan
    {
        if (! $this->applicationsOpen()) {
            throw new UserErrorException(self::APPLICATIONS_CLOSED_MESSAGE);
        }

        $this->loanService->validateLoanEligibility($nation, $account);

        return $this->loanService->applyForLoan($nation, $account, $amount, $termWeeks);
    }

    /**
     * @throws ValidationException
     */
    public function assertRepaymentOwnership(Nation $nation, Loan $loan, Account $account): void
    {
        if ($loan->nation_id !== $nation->id) {
            throw ValidationException::withMessages(['loan_id' => 'You do not own this loan.']);
        }

        if ($account->nation_id !== $nation->id) {
            throw ValidationException::withMessages(['account_id' => 'You do not own this account.']);
        }
    }

    /**
     * @throws ValidationException
     */
    public function repay(Nation $nation, Loan $loan, Account $account, float $amount): void
    {
        $this->assertRepaymentOwnership($nation, $loan, $account);

        $this->loanService->repayLoan($loan, $account, $amount);
    }

    /**
     * Loans that are approved and still carry a balance.
     *
     * @return Builder<Loan>
     */
    public function activeLoansQuery(Nation $nation): Builder
    {
        return Loan::query()
            ->where('nation_id', $nation->id)
            ->whereIn('status', LoanStatus::activeValues())
            ->where('remaining_balance', '>', 0);
    }

    /**
     * Every loan the nation ever applied for, newest first.
     *
     * @return Builder<Loan>
     */
    public function historyQuery(Nation $nation): Builder
    {
        return Loan::query()
            ->where('nation_id', $nation->id)
            ->orderBy('created_at', 'desc');
    }

    /**
     * Active loans with the payment figures the loans page shows.
     *
     * @return Collection<int, Loan>
     */
    public function activeLoansWithPaymentFigures(Nation $nation): Collection
    {
        $paymentsEnabled = SettingService::isLoanPaymentsEnabled();

        return $this->activeLoansQuery($nation)
            ->with(['payments.account', 'account'])
            ->get()
            ->map(fn (Loan $loan): Loan => $this->attachPaymentFigures($loan, $paymentsEnabled));
    }

    public function isActive(Loan $loan): bool
    {
        return in_array($loan->statusValue(), LoanStatus::activeValues(), true)
            && (float) $loan->remaining_balance > 0;
    }

    /**
     * Put the computed payment figures on the loan as extra attributes:
     * scheduled_weekly_payment, next_payment_due, next_payment_preview, paid_this_cycle,
     * remaining_to_scheduled, cycle_start, cycle_end, effective_interest_due_now,
     * total_owed_now and amortization_schedule.
     */
    public function attachPaymentFigures(Loan $loan, ?bool $paymentsEnabled = null): Loan
    {
        $paymentsEnabled ??= SettingService::isLoanPaymentsEnabled();

        $loan->scheduled_weekly_payment = $this->loanService->calculateWeeklyPayment($loan);
        $loan->next_payment_due = $paymentsEnabled
            ? $this->loanService->calculateCurrentAmountDue($loan)
            : 0.0;
        $previewAmount = $loan->next_payment_due > 0
            ? $loan->next_payment_due
            : min(
                $loan->scheduled_weekly_payment,
                (float) $loan->remaining_balance + (float) $loan->accrued_interest_due
            );
        $loan->next_payment_preview = $this->loanService->previewPaymentBreakdown($loan, $previewAmount);
        $fullPreview = $this->loanService->previewPaymentBreakdown(
            $loan,
            (float) $loan->remaining_balance + (float) $loan->accrued_interest_due + 999999999
        );
        $cycleProgress = $this->loanService->getCurrentCycleProgress($loan);
        $loan->paid_this_cycle = $cycleProgress['paid_this_cycle'];
        $loan->remaining_to_scheduled = $cycleProgress['remaining_to_scheduled'];
        $loan->cycle_start = $cycleProgress['cycle_start'];
        $loan->cycle_end = $cycleProgress['cycle_end'];
        $loan->effective_interest_due_now = $fullPreview['interest'];
        $loan->total_owed_now = round((float) $loan->remaining_balance + (float) $loan->effective_interest_due_now, 2);
        $loan->amortization_schedule = $this->loanService->buildAmortizationSchedule($loan);

        return $loan;
    }
}
