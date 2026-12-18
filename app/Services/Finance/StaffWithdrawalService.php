<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Transaction;
use App\Notifications\WithdrawalDeniedNotification;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\PendingRequestsService;
use App\Services\PWHelperService;
use App\Services\SelfApprovalGuard;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Staff decisions on member withdrawals: approve, deny, refund, unstick and reconcile.
 * The admin pages and the public API both call this class, so the state checks, the row
 * locks, the self-restriction and the audit trail are the same on both.
 */
class StaffWithdrawalService
{
    public function __construct(
        private readonly SelfApprovalGuard $selfApprovalGuard,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Withdrawals waiting for a staff decision.
     *
     * @return Builder<Transaction>
     */
    public function pendingApprovalQuery(): Builder
    {
        return Transaction::query()
            ->with(['fromAccount.nation', 'fromAccount.user', 'nation'])
            ->where('transaction_type', 'withdrawal')
            ->where('requires_admin_approval', true)
            ->where(function ($query): void {
                $query->whereNull('bank_attempt_status')
                    ->orWhere('bank_attempt_status', '!=', Transaction::BANK_ATTEMPT_NEEDS_RECONCILIATION);
            })
            ->whereNull('approved_at')
            ->whereNull('denied_at')
            ->orderBy('created_at');
    }

    /**
     * Withdrawals whose bank send had an unknown outcome and must be reconciled by hand.
     *
     * @return Builder<Transaction>
     */
    public function reconciliationQuery(): Builder
    {
        return Transaction::query()
            ->with(['fromAccount.nation', 'fromAccount.user', 'nation', 'approvedBy'])
            ->where('transaction_type', 'withdrawal')
            ->where('bank_attempt_status', Transaction::BANK_ATTEMPT_NEEDS_RECONCILIATION)
            ->orderBy('bank_attempted_at');
    }

    /**
     * Return a withdrawal that was never sent to its source account.
     *
     * @throws AuthorizationException when staff act on their own withdrawal
     */
    public function refund(Transaction $transaction, ?int $adminId, ?string $ipAddress): FinanceActionResult
    {
        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $transaction->nation_id,
            context: 'refund your own withdrawal request'
        );

        if (! $transaction->isNationWithdrawal()) {
            abort(403, 'This transaction cannot be refunded.');
        }

        if ($transaction->denied_at) {
            abort(403, 'Denied withdrawals cannot be refunded.');
        }

        $messages = [
            'missing' => 'This transaction no longer exists.',
            'refunded' => 'This transaction has already been refunded.',
            'account-missing' => 'Original sender account not found.',
            'denied' => 'Denied withdrawals cannot be refunded.',
            'reconciliation' => 'This withdrawal may already have been sent. Resolve its reconciliation record before returning any funds.',
            'processing' => 'This withdrawal is already processing or sent and cannot be refunded automatically.',
            'sent' => 'This withdrawal is already processing or sent and cannot be refunded automatically.',
        ];

        if ($transaction->requiresBankReconciliation()) {
            return FinanceActionResult::refused('reconciliation', $messages['reconciliation'], $transaction);
        }

        if ($transaction->sent_at || $transaction->bank_record_id || $transaction->bank_processing_at) {
            return FinanceActionResult::refused('processing', $messages['processing'], $transaction);
        }

        if ($transaction->isRefunded()) {
            return FinanceActionResult::refused('refunded', $messages['refunded'], $transaction);
        }

        $result = $this->refundLocked($transaction, "Refund for Transaction #{$transaction->id}", $adminId, $ipAddress);

        if ($result !== 'ok') {
            return FinanceActionResult::refused($result, $messages[$result], $transaction);
        }

        $this->recordRefundAudit($transaction, 'withdrawal_refunded', 'Withdrawal refunded.');

        return FinanceActionResult::success('Refund successful.', $transaction->refresh());
    }

    /**
     * Resolve a withdrawal stuck in the pending state by refunding it to its source account.
     *
     * @throws AuthorizationException when staff act on their own withdrawal
     */
    public function unstuckRefund(Transaction $transaction, ?int $adminId, ?string $ipAddress): FinanceActionResult
    {
        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $transaction->nation_id,
            context: 'unstick and refund a withdrawal'
        );

        if (! $transaction->isNationWithdrawal()) {
            abort(403, 'This transaction cannot be unstuck/refunded.');
        }

        if ($transaction->sent_at) {
            abort(403, 'A sent transaction cannot be unstuck/refunded.');
        }

        $messages = [
            'missing' => 'This transaction no longer exists.',
            'refunded' => 'This transaction has already been refunded.',
            'account-missing' => 'Original sender account not found.',
            'denied' => 'Denied withdrawals cannot be refunded.',
            'sent' => 'Sent withdrawals cannot be unstuck/refunded.',
            'reconciliation' => 'This withdrawal may already have been sent. It cannot be unstuck or refunded without reconciliation evidence.',
            'processing' => 'This withdrawal is currently processing and cannot be unstuck/refunded automatically.',
        ];

        if ($transaction->requiresBankReconciliation()) {
            return FinanceActionResult::refused('reconciliation', $messages['reconciliation'], $transaction);
        }

        if ($transaction->bank_processing_at) {
            return FinanceActionResult::refused('processing', $messages['processing'], $transaction);
        }

        if ($transaction->isRefunded()) {
            return FinanceActionResult::refused('refunded', $messages['refunded'], $transaction);
        }

        $result = $this->refundLocked($transaction, "Unstuck refund for Transaction #{$transaction->id}", $adminId, $ipAddress);

        if ($result !== 'ok') {
            return FinanceActionResult::refused($result, $messages[$result], $transaction);
        }

        $this->recordRefundAudit($transaction, 'withdrawal_unstuck_refunded', 'Stuck withdrawal refunded and marked resolved.');

        return FinanceActionResult::success('Transaction unstuck and refunded successfully.', $transaction->refresh());
    }

    /**
     * Approve a withdrawal that was held for review and queue the bank send.
     *
     * @throws AuthorizationException when staff approve their own withdrawal
     * @throws Exception
     */
    public function approve(Transaction $transaction, ?int $adminId): FinanceActionResult
    {
        if ($transaction->requiresBankReconciliation()) {
            return FinanceActionResult::refused(
                'reconciliation',
                'This withdrawal may already have been sent. Reconcile the recorded bank attempt instead of approving another send.',
                $transaction,
            );
        }

        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $transaction->nation_id,
            context: 'approve your own withdrawal request'
        );

        $approvedTransaction = DB::transaction(function () use ($transaction, $adminId) {
            $lockedTransaction = Transaction::query()
                ->lockForUpdate()
                ->find($transaction->id);

            if (! $lockedTransaction
                || ! $lockedTransaction->requires_admin_approval
                || $lockedTransaction->requiresBankReconciliation()
                || $lockedTransaction->approved_at
                || $lockedTransaction->denied_at) {
                return null;
            }

            $lockedTransaction->requires_admin_approval = false;
            $lockedTransaction->approved_at = now();
            $lockedTransaction->approved_by = $adminId;
            $lockedTransaction->save();

            return $lockedTransaction;
        });

        if (! $approvedTransaction) {
            return FinanceActionResult::refused('not-pending', 'This withdrawal request is no longer pending.', $transaction);
        }

        AccountService::dispatchWithdrawal($approvedTransaction);

        $this->auditLogger->recordAfterCommit(
            category: 'finance',
            action: 'withdrawal_approved',
            outcome: 'success',
            severity: 'info',
            subject: $approvedTransaction,
            context: [
                'related' => [
                    ['type' => 'Account', 'id' => (string) $approvedTransaction->from_account_id, 'role' => 'from_account'],
                ],
                'data' => [
                    'nation_id' => $approvedTransaction->nation_id,
                    'resources' => PWHelperService::resources()
                        ? collect(PWHelperService::resources())
                            ->mapWithKeys(fn ($resource) => [$resource => $approvedTransaction->{$resource}])
                            ->all()
                        : [],
                ],
            ],
            message: 'Withdrawal approved.'
        );

        return FinanceActionResult::success('Withdrawal approved and queued for processing.', $approvedTransaction);
    }

    /**
     * Validation for denying a withdrawal.
     *
     * @return array<string, list<string>>
     */
    public static function denialRules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * The checks that run before a denial reason is even looked at. Returns the refusal, or
     * null when the withdrawal may be denied by this user.
     *
     * @throws AuthorizationException when staff deny their own withdrawal
     */
    public function guardDenial(Transaction $transaction): ?FinanceActionResult
    {
        if ($transaction->requiresBankReconciliation()) {
            return FinanceActionResult::refused(
                'reconciliation',
                'This withdrawal may already have been sent. Reconcile the recorded bank attempt before returning any funds.',
                $transaction,
            );
        }

        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $transaction->nation_id,
            context: 'deny your own withdrawal request'
        );

        return null;
    }

    /**
     * Deny a withdrawal that was held for review and return the funds to the account.
     *
     * @throws AuthorizationException when staff deny their own withdrawal
     * @throws Exception
     */
    public function deny(Transaction $transaction, string $reason, ?int $adminId): FinanceActionResult
    {
        $refusal = $this->guardDenial($transaction);

        if ($refusal) {
            return $refusal;
        }

        $accountName = null;
        $deniedTransaction = null;

        $denied = DB::transaction(function () use ($transaction, $reason, $adminId, &$accountName, &$deniedTransaction) {
            $lockedTransaction = Transaction::query()
                ->lockForUpdate()
                ->find($transaction->id);

            if (! $lockedTransaction
                || ! $lockedTransaction->requires_admin_approval
                || $lockedTransaction->requiresBankReconciliation()
                || $lockedTransaction->approved_at
                || $lockedTransaction->denied_at) {
                return false;
            }

            $account = AccountService::getAccountById($lockedTransaction->from_account_id);

            $accountName = $account->name;

            foreach (PWHelperService::resources() as $resource) {
                $account->{$resource} += $lockedTransaction->{$resource};
            }

            $account->save();

            $lockedTransaction->is_pending = false;
            $lockedTransaction->requires_admin_approval = false;
            $lockedTransaction->denied_at = now();
            $lockedTransaction->denied_by = $adminId;
            $lockedTransaction->denial_reason = $reason;
            $lockedTransaction->save();

            $deniedTransaction = $lockedTransaction;

            return true;
        });

        if (! $denied || ! $deniedTransaction) {
            return FinanceActionResult::refused('not-pending', 'This withdrawal request is no longer pending.', $transaction);
        }

        $deniedTransaction->refresh();
        $deniedTransaction->loadMissing('nation', 'fromAccount');

        app(PendingRequestsService::class)->flushCache();

        if ($deniedTransaction->nation) {
            $deniedTransaction->nation->notify(new WithdrawalDeniedNotification(
                nationId: $deniedTransaction->nation_id,
                transaction: $deniedTransaction,
                accountName: $accountName ?? $deniedTransaction->fromAccount?->name,
            ));
        }

        $this->auditLogger->recordAfterCommit(
            category: 'finance',
            action: 'withdrawal_denied',
            outcome: 'denied',
            severity: 'warning',
            subject: $deniedTransaction,
            context: [
                'related' => [
                    ['type' => 'Account', 'id' => (string) $deniedTransaction->from_account_id, 'role' => 'from_account'],
                ],
                'data' => [
                    'nation_id' => $deniedTransaction->nation_id,
                    'reason' => $reason,
                    'resources' => collect(PWHelperService::resources())
                        ->mapWithKeys(fn ($resource) => [$resource => $deniedTransaction->{$resource}])
                        ->all(),
                ],
            ],
            message: 'Withdrawal denied.'
        );

        return FinanceActionResult::success(
            'Withdrawal request denied and funds returned to the account.',
            $deniedTransaction,
        );
    }

    /**
     * Resolve a withdrawal whose bank send had an unknown outcome, from documented evidence.
     *
     * @param  array{resolution: string, evidence: string, bank_record_id?: int|string|null, legacy_refund_credit_status?: string|null}  $validated  validated ReconcileWithdrawalRequest input
     *
     * @throws AuthorizationException when staff reconcile their own withdrawal
     */
    public function reconcile(Transaction $transaction, array $validated, ?int $adminId, ?string $ipAddress): FinanceActionResult
    {
        if (! $transaction->isNationWithdrawal()) {
            abort(403, 'This transaction cannot be reconciled as a withdrawal.');
        }

        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $transaction->nation_id,
            context: 'reconcile your own withdrawal request'
        );

        $resolvedTransaction = null;

        try {
            $result = DB::transaction(function () use ($ipAddress, $adminId, $transaction, $validated, &$resolvedTransaction): string {
                $lockedTransaction = Transaction::query()
                    ->lockForUpdate()
                    ->find($transaction->id);

                if (! $lockedTransaction || ! $lockedTransaction->requiresBankReconciliation()) {
                    return 'not-pending';
                }

                $isLegacyPendingGuardAutoRefund = $lockedTransaction->hasLegacyPendingGuardAutoRefund();
                $legacyCreditStatus = $validated['legacy_refund_credit_status'] ?? null;
                $localBalanceAction = 'none';

                if ($validated['resolution'] === 'confirmed_sent') {
                    $bankRecordId = (int) $validated['bank_record_id'];
                    $recordAlreadyAssigned = Transaction::query()
                        ->where('bank_record_id', $bankRecordId)
                        ->where('id', '!=', $lockedTransaction->id)
                        ->exists();

                    if ($recordAlreadyAssigned) {
                        return 'duplicate-bank-record';
                    }

                    if ($isLegacyPendingGuardAutoRefund && $legacyCreditStatus === 'confirmed_applied') {
                        $fromAccount = Account::query()->find($lockedTransaction->from_account_id);

                        if (! $fromAccount) {
                            return 'account-missing';
                        }

                        $adjustment = collect(PWHelperService::resources())
                            ->mapWithKeys(function (string $resource) use ($lockedTransaction): array {
                                $recordedCredit = max(0, (float) $lockedTransaction->{$resource});

                                return [$resource => -$recordedCredit];
                            })
                            ->all();
                        $adjustment['note'] = "Reversal of legacy migration auto-refund for Transaction #{$lockedTransaction->id}";

                        AccountService::adjustAccountBalance(
                            $fromAccount,
                            $adjustment,
                            $adminId,
                            $ipAddress,
                            [
                                'correlation_id' => $lockedTransaction->bank_correlation_id,
                                'withdrawal_transaction_id' => $lockedTransaction->id,
                                'legacy_pending_guard_refund_reversal' => true,
                            ],
                        );
                        $localBalanceAction = 'legacy_credit_reversed';
                    } elseif ($isLegacyPendingGuardAutoRefund) {
                        $localBalanceAction = 'no_legacy_credit_to_reverse';
                    }

                    $lockedTransaction->is_pending = false;
                    $lockedTransaction->requires_admin_approval = false;
                    $lockedTransaction->bank_processing_at = null;
                    $lockedTransaction->sent_at = $isLegacyPendingGuardAutoRefund
                        ? $lockedTransaction->bank_attempted_at
                        : ($lockedTransaction->bank_attempted_at ?? now());
                    $lockedTransaction->refunded_at = null;
                    $lockedTransaction->bank_record_id = $bankRecordId;
                    $lockedTransaction->bank_attempt_status = Transaction::BANK_ATTEMPT_RECONCILED_SENT;
                } else {
                    $shouldApplyRefund = ! $isLegacyPendingGuardAutoRefund
                        || $legacyCreditStatus === 'confirmed_not_applied';

                    if ($shouldApplyRefund) {
                        if (is_null($lockedTransaction->from_account_id)) {
                            return 'account-missing';
                        }

                        $fromAccount = AccountService::getAccountById($lockedTransaction->from_account_id);
                        $adjustment = collect(PWHelperService::resources())
                            ->mapWithKeys(fn (string $resource): array => [$resource => $lockedTransaction->{$resource}])
                            ->all();
                        $adjustment['note'] = "Evidence-based reconciliation refund for Transaction #{$lockedTransaction->id}";

                        AccountService::adjustAccountBalance(
                            $fromAccount,
                            $adjustment,
                            $adminId,
                            $ipAddress,
                            [
                                'correlation_id' => $lockedTransaction->bank_correlation_id,
                                'withdrawal_transaction_id' => $lockedTransaction->id,
                                'legacy_pending_guard_refund' => $isLegacyPendingGuardAutoRefund,
                            ],
                        );
                        $localBalanceAction = $isLegacyPendingGuardAutoRefund
                            ? 'missing_legacy_credit_applied'
                            : 'refund_applied';
                    } else {
                        $localBalanceAction = 'existing_legacy_credit_preserved';
                    }

                    $lockedTransaction->is_pending = false;
                    $lockedTransaction->requires_admin_approval = false;
                    $lockedTransaction->bank_processing_at = null;
                    $lockedTransaction->refunded_at = $shouldApplyRefund
                        ? now()
                        : $lockedTransaction->refunded_at;
                    $lockedTransaction->bank_attempt_status = Transaction::BANK_ATTEMPT_RECONCILED_REFUNDED;
                }

                $reconciliationDetails = array_merge(
                    $lockedTransaction->bank_reconciliation_details ?? [],
                    [
                        'resolution' => $validated['resolution'],
                        'evidence' => $validated['evidence'],
                        'resolved_at' => now()->toISOString(),
                        'resolved_by' => $adminId,
                        'bank_record_id' => $validated['bank_record_id'] ?? null,
                    ]
                );

                if ($isLegacyPendingGuardAutoRefund) {
                    $reconciliationDetails['legacy_pending_guard_auto_refund']['local_credit_outcome'] = $legacyCreditStatus;
                    $reconciliationDetails['legacy_pending_guard_auto_refund']['local_balance_action'] = $localBalanceAction;
                }

                $lockedTransaction->bank_reconciliation_details = $reconciliationDetails;
                $lockedTransaction->save();

                $this->auditLogger->record(
                    category: 'finance',
                    action: $validated['resolution'] === 'confirmed_sent'
                        ? 'withdrawal_reconciled_sent'
                        : 'withdrawal_reconciled_refunded',
                    outcome: 'success',
                    severity: 'warning',
                    subject: $lockedTransaction,
                    context: [
                        'related' => [
                            ['type' => 'Account', 'id' => (string) $lockedTransaction->from_account_id, 'role' => 'from_account'],
                        ],
                        'data' => [
                            'nation_id' => $lockedTransaction->nation_id,
                            'correlation_id' => $lockedTransaction->bank_correlation_id,
                            'resolution' => $validated['resolution'],
                            'evidence' => $validated['evidence'],
                            'bank_record_id' => $validated['bank_record_id'] ?? null,
                            'legacy_pending_guard_auto_refund' => $isLegacyPendingGuardAutoRefund,
                            'legacy_refund_credit_status' => $legacyCreditStatus,
                            'local_balance_action' => $localBalanceAction,
                        ],
                    ],
                    message: 'Ambiguous withdrawal resolved from documented external evidence.'
                );

                $resolvedTransaction = $lockedTransaction;

                return 'resolved';
            });
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();

            if ($validated['resolution'] !== 'confirmed_sent'
                || (! str_contains($message, 'transactions.bank_record_id')
                    && ! str_contains($message, 'transactions_bank_record_id_unique'))) {
                throw $exception;
            }

            $result = 'duplicate-bank-record';
        }

        if ($result === 'duplicate-bank-record') {
            return FinanceActionResult::refused(
                $result,
                'That Politics & War bank record is already assigned to another transaction.',
                $transaction,
            );
        }

        if ($result === 'account-missing') {
            return FinanceActionResult::refused(
                $result,
                'The source account no longer exists, so the withdrawal cannot be refunded automatically.',
                $transaction,
            );
        }

        if ($result !== 'resolved' || ! $resolvedTransaction) {
            return FinanceActionResult::refused(
                'not-pending',
                'This withdrawal no longer requires reconciliation.',
                $transaction,
            );
        }

        app(PendingRequestsService::class)->flushCache();

        return FinanceActionResult::success(
            $validated['resolution'] === 'confirmed_sent'
                ? 'Withdrawal reconciled as sent using the supplied Politics & War bank record.'
                : 'Withdrawal reconciled as not sent and refunded to the source account.',
            $resolvedTransaction,
        );
    }

    /**
     * Lock the withdrawal, re-check its state and credit it back to the source account.
     *
     * @return 'ok'|'missing'|'denied'|'reconciliation'|'refunded'|'sent'|'processing'|'account-missing'
     */
    private function refundLocked(Transaction $transaction, string $note, ?int $adminId, ?string $ipAddress): string
    {
        $adjustment = [];
        foreach (PWHelperService::resources() as $resource) {
            $adjustment[$resource] = $transaction->$resource;
        }

        $adjustment['note'] = $note;

        return DB::transaction(function () use ($transaction, $adjustment, $adminId, $ipAddress) {
            $lockedTransaction = Transaction::query()
                ->lockForUpdate()
                ->find($transaction->id);

            if (! $lockedTransaction) {
                return 'missing';
            }

            if ($lockedTransaction->denied_at) {
                return 'denied';
            }

            if ($lockedTransaction->requiresBankReconciliation()) {
                return 'reconciliation';
            }

            if ($lockedTransaction->isRefunded()) {
                return 'refunded';
            }

            if ($lockedTransaction->sent_at || $lockedTransaction->bank_record_id) {
                return 'sent';
            }

            if ($lockedTransaction->bank_processing_at) {
                return 'processing';
            }

            $fromAccount = $lockedTransaction->fromAccount;
            if (! $fromAccount) {
                return 'account-missing';
            }

            $lockedTransaction->is_pending = false;
            $lockedTransaction->refunded_at = now();
            $lockedTransaction->bank_processing_at = null;
            $lockedTransaction->save();

            AccountService::adjustAccountBalance(
                $fromAccount,
                $adjustment,
                $adminId,
                $ipAddress
            );

            return 'ok';
        });
    }

    private function recordRefundAudit(Transaction $transaction, string $action, string $message): void
    {
        $this->auditLogger->recordAfterCommit(
            category: 'finance',
            action: $action,
            outcome: 'success',
            severity: 'info',
            subject: $transaction,
            context: [
                'related' => [
                    ['type' => 'Account', 'id' => (string) $transaction->from_account_id, 'role' => 'from_account'],
                ],
                'data' => [
                    'nation_id' => $transaction->nation_id,
                    'resources' => collect(PWHelperService::resources())
                        ->mapWithKeys(fn ($resource) => [$resource => $transaction->{$resource}])
                        ->all(),
                ],
            ],
            message: $message
        );
    }
}
