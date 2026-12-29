<?php

namespace App\Services\Loans;

use App\Enums\LoanStatus;
use App\Models\Loan;
use App\Services\LoanService;
use App\Services\SettingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Figures staff see for loans: what is owed right now, cycle progress and the repayment schedule.
 * Shared by the admin loan pages and the public API.
 */
class LoanAdminReportService
{
    private const FULL_PAYOFF_PROBE = 999999999;

    public function __construct(private readonly LoanService $loanService) {}

    /**
     * What an active loan owes today.
     *
     * @return array{
     *     current_amount_due: float,
     *     cycle_paid: float,
     *     cycle_remaining: float,
     *     cycle_start: string|null,
     *     cycle_end: string|null,
     *     effective_interest_due_now: float,
     *     total_owed_now: float,
     *     days_to_due: int|float|null
     * }
     */
    public function activeSummary(Loan $loan): array
    {
        $cycleProgress = $this->loanService->getCurrentCycleProgress($loan);
        $fullPreview = $this->fullPayoffPreview($loan);
        $effectiveInterestDueNow = (float) $fullPreview['interest'];

        return [
            'current_amount_due' => $this->loanService->calculateCurrentAmountDue($loan),
            'cycle_paid' => $cycleProgress['paid_this_cycle'],
            'cycle_remaining' => $cycleProgress['remaining_to_scheduled'],
            'cycle_start' => $cycleProgress['cycle_start'],
            'cycle_end' => $cycleProgress['cycle_end'],
            'effective_interest_due_now' => $effectiveInterestDueNow,
            'total_owed_now' => round((float) $loan->remaining_balance + $effectiveInterestDueNow, 2),
            'days_to_due' => $loan->next_due_date
                ? now()->startOfDay()->diffInDays($loan->next_due_date->copy()->startOfDay(), false)
                : null,
        ];
    }

    /**
     * Copy the active summary onto the loan so views and resources can read it as attributes.
     */
    public function withActiveSummary(Loan $loan): Loan
    {
        foreach ($this->activeSummary($loan) as $key => $value) {
            $loan->{$key} = $value;
        }

        return $loan;
    }

    /**
     * Totals across active loans that already carry their active summary.
     *
     * @param  Collection<int, Loan>  $activeLoans
     * @return array{
     *     active_count: int,
     *     missed_count: int,
     *     outstanding_principal: float,
     *     past_due_total: float,
     *     accrued_interest_total: float,
     *     current_due_total: float,
     *     total_payoff_now: float
     * }
     */
    public function portfolioStats(Collection $activeLoans): array
    {
        return [
            'active_count' => $activeLoans->count(),
            'missed_count' => $activeLoans->where('status', LoanStatus::Missed)->count(),
            'outstanding_principal' => (float) $activeLoans->sum('remaining_balance'),
            'past_due_total' => (float) $activeLoans->sum('past_due_amount'),
            'accrued_interest_total' => (float) $activeLoans->sum('effective_interest_due_now'),
            'current_due_total' => (float) $activeLoans->sum('current_amount_due'),
            'total_payoff_now' => (float) $activeLoans->sum('total_owed_now'),
        ];
    }

    /**
     * Everything the loan detail page shows. Expects `payments` to be loaded.
     *
     * @return array{
     *     nextMinimumPayment: float,
     *     scheduledWeeklyPayment: float,
     *     nextPaymentPreview: array{amount: float, interest: float, principal: float, remaining_after: float, accrued_interest_after: float},
     *     fullPayoffPreview: array{amount: float, interest: float, principal: float, remaining_after: float, accrued_interest_after: float},
     *     cycleProgress: array{paid_this_cycle: float, remaining_to_scheduled: float, cycle_start: string|null, cycle_end: string|null},
     *     weeksElapsed: int,
     *     totals: array{paid_total: float, paid_principal: float, paid_interest: float},
     *     loanPaymentsEnabled: bool,
     *     amortizationSchedule: array<int, mixed>
     * }
     */
    public function detail(Loan $loan): array
    {
        $nextMinimumPayment = $this->loanService->calculateCurrentAmountDue($loan);
        $scheduledWeeklyPayment = $this->loanService->calculateWeeklyPayment($loan);
        $nextPaymentPreview = $this->loanService->previewPaymentBreakdown(
            $loan,
            $nextMinimumPayment > 0
                ? $nextMinimumPayment
                : min(
                    $scheduledWeeklyPayment,
                    (float) $loan->remaining_balance + (float) $loan->accrued_interest_due
                )
        );
        $approvedAt = $loan->approved_at ? Carbon::parse($loan->approved_at) : null;
        $payments = $loan->payments;

        return [
            'nextMinimumPayment' => $nextMinimumPayment,
            'scheduledWeeklyPayment' => $scheduledWeeklyPayment,
            'nextPaymentPreview' => $nextPaymentPreview,
            'fullPayoffPreview' => $this->fullPayoffPreview($loan),
            'cycleProgress' => $this->loanService->getCurrentCycleProgress($loan),
            'weeksElapsed' => $approvedAt
                ? max(0, (int) floor($approvedAt->diffInDays(now()) / 7))
                : 0,
            'totals' => [
                'paid_total' => (float) $payments->sum('amount'),
                'paid_principal' => (float) $payments->sum('principal_paid'),
                'paid_interest' => (float) $payments->sum('interest_paid'),
            ],
            'loanPaymentsEnabled' => SettingService::isLoanPaymentsEnabled(),
            'amortizationSchedule' => $this->loanService->buildAmortizationSchedule($loan),
        ];
    }

    /**
     * @return array{amount: float, interest: float, principal: float, remaining_after: float, accrued_interest_after: float}
     */
    private function fullPayoffPreview(Loan $loan): array
    {
        return $this->loanService->previewPaymentBreakdown(
            $loan,
            (float) $loan->remaining_balance + (float) $loan->accrued_interest_due + self::FULL_PAYOFF_PROBE
        );
    }
}
