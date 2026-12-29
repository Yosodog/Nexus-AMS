<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\ManualTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AllianceMembershipService;
use App\Services\AuditLogger;
use App\Services\PWHelperService;
use App\Services\SelfApprovalGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Staff actions on member accounts. The admin pages and the public API both go through
 * this class so the validation, self-restriction, bookkeeping and audit trail cannot drift.
 */
class StaffAccountService
{
    public function __construct(
        private readonly SelfApprovalGuard $selfApprovalGuard,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Accounts owned by nations in our alliances, the list the accounts dashboard shows.
     *
     * @return Builder<Account>
     */
    public function allianceAccountsQuery(): Builder
    {
        $allianceIds = app(AllianceMembershipService::class)->getAllianceIds();

        return Account::with('user')
            ->whereHas('nation', function ($q) use ($allianceIds) {
                $q->whereIn('alliance_id', $allianceIds);
            })
            ->orderBy('nation_id');
    }

    /**
     * Withdrawals from the account that were never sent, refunded or denied.
     *
     * @return Builder<Transaction>
     */
    public function stuckWithdrawalsQuery(Account $account): Builder
    {
        return Transaction::query()
            ->with(['nation', 'fromAccount', 'toAccount'])
            ->where('from_account_id', $account->id)
            ->where('transaction_type', 'withdrawal')
            ->where('is_pending', true)
            ->whereNull('sent_at')
            ->whereNull('refunded_at')
            ->whereNull('denied_at')
            ->orderBy('created_at', 'asc');
    }

    /**
     * Staff who may see the main bank and offshore balances next to member accounts.
     */
    public function canViewAllianceLiquidity(User $user): bool
    {
        return Gate::forUser($user)->any(['view-offshores', 'view-financial-reports']);
    }

    /**
     * Validation for a manual balance adjustment.
     *
     * @return array<string, string>
     */
    public static function adjustmentRules(): array
    {
        return [
            'money' => 'nullable|numeric',
            'coal' => 'nullable|numeric',
            'oil' => 'nullable|numeric',
            'uranium' => 'nullable|numeric',
            'lead' => 'nullable|numeric',
            'iron' => 'nullable|numeric',
            'bauxite' => 'nullable|numeric',
            'gasoline' => 'nullable|numeric',
            'munitions' => 'nullable|numeric',
            'steel' => 'nullable|numeric',
            'aluminum' => 'nullable|numeric',
            'food' => 'nullable|numeric',
            'note' => 'required|string|max:255|required',
        ];
    }

    /**
     * Add to or subtract from an account balance and record who did it.
     *
     * With an idempotency key the adjustment is stored under that key, and a repeated call for
     * the same account and key returns the first adjustment instead of changing the balance again.
     * Check `wasRecentlyCreated` on the result to tell the two apart.
     *
     * @param  array<string, mixed>  $input  one optional amount per resource (negative subtracts) and a `note`
     * @param  string|null  $idempotencyKey  at most 36 characters, for example a UUID
     *
     * @throws AuthorizationException when staff try to edit their own account
     */
    public function adjustBalance(
        Account $account,
        array $input,
        ?int $adminId,
        ?string $ipAddress,
        ?string $idempotencyKey = null,
    ): ManualTransaction {
        $this->selfApprovalGuard->ensureNotSelf(
            requestNationId: $account->nation_id,
            requestUserId: $account->user_id,
            context: 'edit your own account'
        );

        $data = [];

        foreach (PWHelperService::resources() as $resource) {
            $data[$resource] = $input[$resource] ?? null;
        }

        $data['note'] = $input['note'] ?? null;

        $manualTransaction = $idempotencyKey === null
            ? AccountService::adjustAccountBalance($account, $data, $adminId, $ipAddress)
            : $this->adjustOnce($account, $data, $adminId, $ipAddress, $idempotencyKey);

        if (! $manualTransaction->wasRecentlyCreated) {
            return $manualTransaction;
        }

        $this->auditLogger->recordAfterCommit(
            category: 'finance',
            action: 'account_adjusted',
            outcome: 'success',
            severity: 'warning',
            subject: $account,
            context: [
                'related' => [
                    ['type' => 'Nation', 'id' => (string) $account->nation_id, 'role' => 'owner'],
                ],
                'data' => [
                    'adjustment' => $data,
                ],
            ],
            message: 'Account balance adjusted.'
        );

        return $manualTransaction;
    }

    /**
     * Apply the adjustment unless one was already stored for this account under the key. The
     * account row is locked first, so two requests with the same key cannot both apply.
     *
     * @param  array<string, mixed>  $data
     */
    private function adjustOnce(
        Account $account,
        array $data,
        ?int $adminId,
        ?string $ipAddress,
        string $idempotencyKey,
    ): ManualTransaction {
        return DB::transaction(function () use ($account, $data, $adminId, $ipAddress, $idempotencyKey): ManualTransaction {
            Account::query()->lockForUpdate()->findOrFail($account->id);

            $existing = ManualTransaction::query()
                ->where('account_id', $account->id)
                ->where('correlation_id', $idempotencyKey)
                ->first();

            return $existing ?? AccountService::adjustAccountBalance(
                $account,
                $data,
                $adminId,
                $ipAddress,
                ['correlation_id' => $idempotencyKey],
            );
        });
    }

    /**
     * Freeze or unfreeze an account. Returns false when it was already in that state.
     */
    public function setFrozen(Account $account, bool $shouldFreeze): bool
    {
        $updated = AccountService::setFrozen($account, $shouldFreeze);

        if ($updated) {
            $this->auditLogger->success(
                category: 'finance',
                action: $shouldFreeze ? 'account_frozen' : 'account_unfrozen',
                subject: $account,
                context: [
                    'related' => [
                        ['type' => 'Nation', 'id' => (string) $account->nation_id, 'role' => 'owner'],
                    ],
                ],
                message: $shouldFreeze ? 'Account frozen.' : 'Account unfrozen.'
            );
        }

        return $updated;
    }
}
