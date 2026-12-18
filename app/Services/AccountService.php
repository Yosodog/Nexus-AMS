<?php

namespace App\Services;

use App\Enums\LoanStatus;
use App\Exceptions\PWQueryFailedException;
use App\Exceptions\UserErrorException;
use App\GraphQL\Models\BankRecord;
use App\Models\Account;
use App\Models\DepositRequest;
use App\Models\DirectDepositEnrollment;
use App\Models\DiscordActionIntent;
use App\Models\GrantApplication;
use App\Models\LotteryDrawing;
use App\Models\ManualTransaction;
use App\Models\MemberTransfer;
use App\Models\Nation;
use App\Models\RebuildingRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WarAidRequest;
use App\Notifications\DepositCreated;
use Closure;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountService
{
    /**
     * @return mixed
     */
    public static function getAccountsByUser(int|User $user)
    {
        // Get the user so we can get their nation ID
        if ($user instanceof User) {
            return self::getAccountsByNid($user->nation_id);
        }

        $user = User::findOrFail($user);

        return self::getAccountsByNid($user->nation_id);
    }

    /**
     * @return mixed
     */
    public static function getAccountsByNid(int $nation_id)
    {
        return Account::where('nation_id', $nation_id)
            ->get();
    }

    public static function createAccount(int $nation_id, string $name): Account
    {
        $account = new Account;
        $account->name = $name;
        $account->nation_id = $nation_id;
        $account->save();

        return $account;
    }

    /**
     * Ensure that the nation is not under naval blockade status in P&W.
     *
     * @throws UserErrorException
     */
    public static function ensureNotBlockaded(int $nationId): void
    {
        if (in_array($nationId, self::getBlockadedNationIds([$nationId]), true)) {
            throw new UserErrorException('Withdrawals are disabled while your nation is under naval blockade.');
        }
    }

    /**
     * @param  array<int, int>  $nationIds
     * @return array<int, int>
     *
     * @throws UserErrorException
     */
    public static function getBlockadedNationIds(array $nationIds): array
    {
        $nationIds = collect($nationIds)
            ->map(fn (mixed $nationId): int => (int) $nationId)
            ->filter(fn (int $nationId): bool => $nationId > 0)
            ->unique()
            ->values()
            ->all();

        if ($nationIds === []) {
            return [];
        }

        $requestedNationIds = array_fill_keys($nationIds, true);
        $blockadedNationIds = [];

        try {
            foreach (array_chunk($nationIds, 100) as $nationIdChunk) {
                $wars = WarQueryService::getMultipleWars([
                    'active' => true,
                    'or_id' => $nationIdChunk,
                    'first' => 1000,
                ]);

                foreach ($wars as $war) {
                    $navalBlockade = (int) ($war->naval_blockade ?? 0);

                    if ($navalBlockade === (int) $war->def_id && isset($requestedNationIds[(int) $war->att_id])) {
                        $blockadedNationIds[(int) $war->att_id] = true;
                    }

                    if ($navalBlockade === (int) $war->att_id && isset($requestedNationIds[(int) $war->def_id])) {
                        $blockadedNationIds[(int) $war->def_id] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Unable to validate blockade status via P&W API; blocking withdrawal.', [
                'nation_count' => count($nationIds),
                'exception_class' => $e::class,
            ]);

            throw new UserErrorException(
                'We could not verify your blockade status right now. No funds were moved; please try again shortly.'
            );
        }

        return array_map('intval', array_keys($blockadedNationIds));
    }

    /**
     * Deletes an account after performing necessary checks.
     *
     * @throws UserErrorException
     */
    public static function deleteAccount(Account $account, int $ownerNationId): void
    {
        DB::transaction(function () use ($account, $ownerNationId): void {
            $lockedAccount = Account::query()
                ->lockForUpdate()
                ->find($account->getKey());

            if (! $lockedAccount || (int) $lockedAccount->nation_id !== $ownerNationId) {
                throw new UserErrorException("You don't own that account");
            }

            self::assertAccountCanBeDeleted($lockedAccount);
            $lockedAccount->delete();
        }, attempts: 3);
    }

    /**
     * @throws UserErrorException
     */
    private static function assertAccountCanBeDeleted(Account $account): void
    {
        if (DirectDepositEnrollment::query()->where('account_id', $account->id)->exists()) {
            throw new UserErrorException('Disenroll from Direct Deposit before deleting this account.');
        }

        if ($account->cityGrants()->where('status', 'pending')->exists()) {
            throw new UserErrorException('The account has pending city grants.');
        }

        if ($account->loans()->whereIn('status', [
            LoanStatus::Pending->value,
            ...LoanStatus::activeValues(),
        ])->exists()) {
            throw new UserErrorException('The account has pending or active loans.');
        }

        if (GrantApplication::where('account_id', $account->id)->where('status', 'pending')->exists()) {
            throw new UserErrorException('The account has pending grant applications.');
        }

        if (WarAidRequest::where('account_id', $account->id)->where('status', 'pending')->exists()) {
            throw new UserErrorException('The account has pending war aid requests.');
        }

        if (RebuildingRequest::where('account_id', $account->id)->where('status', 'pending')->exists()) {
            throw new UserErrorException('The account has pending rebuilding requests.');
        }

        if (DepositRequest::where('account_id', $account->id)->where('status', 'pending')->exists()) {
            throw new UserErrorException('The account has pending deposit requests.');
        }

        $hasPendingTransactions = Transaction::query()
            ->where('is_pending', true)
            ->where('from_account_id', $account->id)
            ->exists()
            || Transaction::query()
                ->where('is_pending', true)
                ->where('to_account_id', $account->id)
                ->exists();

        if ($hasPendingTransactions) {
            throw new UserErrorException('The account has pending transactions.');
        }

        $hasPendingMemberTransfers = MemberTransfer::query()
            ->where('status', MemberTransfer::STATUS_PENDING)
            ->where(function ($query) use ($account): void {
                $query->where('from_account_id', $account->id)
                    ->orWhere('to_account_id', $account->id);
            })
            ->exists();

        if ($hasPendingMemberTransfers) {
            throw new UserErrorException('The account has pending member transfers.');
        }

        if ($account->lotteryTickets()->whereHas('drawing', function ($query): void {
            $query->where('status', LotteryDrawing::STATUS_OPEN);
        })->exists()) {
            throw new UserErrorException('The account has tickets in an open lottery drawing.');
        }

        if (! $account->isEmpty()) {
            throw new UserErrorException('The account is not empty.');
        }
    }

    /**
     * Transfer resources from one account to another.
     *
     *
     * @throws UserErrorException
     */
    public static function transferToAccount(
        int $fromAccountId,
        int $toAccountId,
        array $resources
    ): void {
        self::transferBetweenOwnAccounts(
            (int) Auth::user()->nation_id,
            $fromAccountId,
            $toAccountId,
            $resources
        );
    }

    /**
     * Move resources between two accounts of the same nation and return the ledger row.
     * Callers must pass the nation of the authenticated member; both accounts are checked against it.
     *
     * @throws UserErrorException
     */
    public static function transferBetweenOwnAccounts(
        int $nationId,
        int $fromAccountId,
        int $toAccountId,
        array $resources
    ): Transaction {
        try {
            return Cache::lock("account-transfer:nation:{$nationId}", 15)
                ->block(5, function () use ($resources, $nationId, $fromAccountId, $toAccountId): Transaction {
                    DB::beginTransaction();

                    try {
                        $fromAccount = self::getAccountById($fromAccountId);
                        $toAccount = self::getAccountById($toAccountId);

                        // Validate the transfer. If there are any errors, it'll throw an exception that is handled below
                        self::validateTransfer(
                            $resources,
                            $nationId,
                            $fromAccount,
                            $toAccount
                        );

                        // Perform the transfer
                        foreach (PWHelperService::resources() as $res) {
                            $fromAccount->$res -= $resources[$res];
                            $toAccount->$res += $resources[$res];
                        }

                        // Save changes
                        $fromAccount->save();
                        $toAccount->save();

                        $transaction = TransactionService::createTransaction(
                            $resources,
                            $nationId,
                            $fromAccountId,
                            'transfer',
                            $toAccountId,
                            false
                        );

                        DB::commit();

                        return $transaction;
                    } catch (Exception $e) {
                        // Rollback in case of error
                        DB::rollBack();
                        throw $e;
                    }
                });
        } catch (LockTimeoutException) {
            throw new UserErrorException(
                'Another transfer is currently being processed for your nation. Please wait a moment and try again.'
            );
        } catch (Exception $e) {
            throw $e;
        }
    }

    public static function getAccountById(int $id): Account
    {
        return Account::where('id', $id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * One function to rule them all. Validates the transfer whether it is
     * going to an account or a nation If it is going to an account, make sure
     * you set the toAccount variable. If it is going to a nation, obviously do
     * not set the toAccount variable.
     *
     *
     * @throws UserErrorException
     */
    protected static function validateTransfer(
        array $resources,
        int $nation_id,
        Account $fromAccount,
        ?Account $toAccount = null
    ): void {
        if ($fromAccount->frozen) {
            throw new UserErrorException('This account is frozen. Withdrawals and transfers are disabled.');
        }

        // Verify that we own the from account
        if ($fromAccount->nation_id != $nation_id) {
            throw new UserErrorException('You do not own the from account');
        }

        // Verify that we don't have a pending transaction
        if (TransactionService::hasPendingTransaction($nation_id)) {
            throw new UserErrorException(
                'You are only allowed one pending transaction at a time. Try again later'
            );
        }

        // If the toAccount is set, then verify that we own it too. It will not be set if we are transferring to a nation
        if (! is_null($toAccount)) {
            if ($toAccount->nation_id != $nation_id) {
                throw new UserErrorException('You do not own the to account');
            }

            if ($toAccount->frozen) {
                throw new UserErrorException('The destination account is frozen. Transfers are disabled.');
            }
        }

        $thereIsSomething = false;
        foreach (PWHelperService::resources() as $res) {
            // Verify that the 'from' account has enough resources
            if (bccomp((string) $resources[$res], (string) $fromAccount->$res, 2) > 0) {
                throw new UserErrorException(
                    "Insufficient {$res} in the source account."
                );
            }

            // Verify that nothing is a negative resource
            if (bccomp((string) $resources[$res], '0.00', 2) < 0) {
                throw new UserErrorException(
                    "$res is set to a negative number"
                );
            }

            if (bccomp((string) $resources[$res], '0.00', 2) > 0) {
                $thereIsSomething =
                    true; // We don't want to do a transaction if there is nothing
            }
        }

        if (! $thereIsSomething) {
            throw new UserErrorException("You can't transfer nothing.");
        }
    }

    /**
     * @throws PWQueryFailedException
     * @throws UserErrorException
     * @throws ConnectionException
     */
    public static function transferToNation(
        int $fromAccountId,
        int $nation_id,
        array $resources
    ): Transaction {
        $actor = Auth::user();

        if (! $actor instanceof User || (int) $actor->nation_id !== $nation_id) {
            throw new UserErrorException('The authenticated actor does not own the destination nation.');
        }

        return self::transferToNationForActor($actor, $fromAccountId, $resources);
    }

    /**
     * Execute a nation withdrawal for an explicitly supplied, trusted actor.
     * Actor authority must be resolved by the calling authentication boundary.
     */
    public static function transferToNationForActor(
        User $actor,
        int $fromAccountId,
        array $resources,
        ?DiscordActionIntent $actionIntent = null,
        ?Closure $prepareLockedAccount = null,
        ?Closure $finalizeLockedTransfer = null,
    ): Transaction {
        try {
            $requestNationId = (int) $actor->nation_id;

            if ($requestNationId <= 0) {
                throw new UserErrorException('The withdrawal actor does not have a nation.');
            }

            self::ensureNotBlockaded($requestNationId);

            return Cache::lock("account-transfer:nation:{$requestNationId}", 15)
                ->block(5, function () use ($fromAccountId, $resources, $requestNationId, $actionIntent, $prepareLockedAccount, $finalizeLockedTransfer): Transaction {
                    DB::beginTransaction();

                    try {
                        if ($actionIntent) {
                            $actionIntent = DiscordActionIntent::query()
                                ->lockForUpdate()
                                ->findOrFail($actionIntent->id);

                            $existing = Transaction::query()
                                ->where('discord_action_intent_id', $actionIntent->id)
                                ->first();

                            if ($existing) {
                                DB::commit();

                                return $existing;
                            }
                        }

                        $fromAccount = self::getAccountById($fromAccountId);

                        if ($prepareLockedAccount !== null) {
                            $prepareLockedAccount($fromAccount, $actionIntent);
                        }

                        // Validate the transfer. If there are any errors, it'll throw an exception that is handled below
                        self::validateTransfer(
                            $resources,
                            $requestNationId,
                            $fromAccount
                        );

                        $evaluation = WithdrawalLimitService::evaluate($requestNationId, $resources);
                        $note = 'Withdraw from '.$fromAccount->name;

                        // Perform the transfer
                        foreach (PWHelperService::resources() as $res) {
                            $fromAccount->$res = bcsub(
                                (string) $fromAccount->$res,
                                (string) $resources[$res],
                                2,
                            );
                        }

                        // Save changes
                        $fromAccount->save();

                        $transaction = TransactionService::createTransaction(
                            $resources,
                            $requestNationId,
                            $fromAccountId,
                            'withdrawal',
                            null,
                            true,
                            $note,
                            $evaluation['requires_approval'],
                            $evaluation['pending_reason']
                        );

                        if ($actionIntent) {
                            $transaction->discord_action_intent_id = $actionIntent->id;
                            $transaction->save();
                        }

                        if ($finalizeLockedTransfer !== null) {
                            $finalizeLockedTransfer($transaction, $actionIntent, $fromAccount);
                        }

                        if (! $evaluation['requires_approval']) {
                            DB::afterCommit(
                                fn () => self::dispatchWithdrawal($transaction, $fromAccount)
                            );
                        }

                        DB::commit();

                        app(AuditLogger::class)->recordAfterCommit(
                            category: 'finance',
                            action: 'withdrawal_requested',
                            outcome: $evaluation['requires_approval'] ? 'pending' : 'success',
                            severity: $evaluation['requires_approval'] ? 'warning' : 'info',
                            subject: $transaction,
                            context: [
                                'related' => [
                                    ['type' => 'Account', 'id' => (string) $fromAccountId, 'role' => 'from_account'],
                                ],
                                'data' => [
                                    'nation_id' => $requestNationId,
                                    'resources' => $resources,
                                    'requires_approval' => $evaluation['requires_approval'],
                                    'pending_reason' => $evaluation['pending_reason'],
                                ],
                            ],
                            message: 'Withdrawal requested.'
                        );

                        return $transaction;
                    } catch (Exception $e) {
                        // Rollback in case of error
                        DB::rollBack();
                        throw $e;
                    }
                });
        } catch (LockTimeoutException) {
            throw new UserErrorException(
                'Another transfer is currently being processed for your nation. Please wait a moment and try again.'
            );
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     * @throws Exception
     */
    public static function dispatchWithdrawal(Transaction $transaction, ?Account $fromAccount = null): void
    {
        $fromAccount ??= $transaction->fromAccount;

        if (is_null($fromAccount)) {
            throw new Exception('Unable to locate the source account for this withdrawal.');
        }

        $bank = app(BankService::class);
        $bank->receiver = $transaction->nation_id;
        $bank->note = $transaction->note ?? ('Withdraw from '.$fromAccount->name);

        foreach (PWHelperService::resources() as $res) {
            $bank->$res = $transaction->$res;
        }

        $bank->send($transaction);
    }

    public static function createDepositRequest(Account $account): DepositRequest
    {
        $deposit = DepositService::createRequest($account);

        // Send notification to the user that owns this account
        $user = User::getByNationId($account->nation_id);

        $user->notify(new DepositCreated($user->nation_id, $deposit));

        return $deposit;
    }

    /**
     * @return void
     */
    public static function updateAccountBalanceFromBankRec(
        Account $account,
        BankRecord $bankRecord
    ) {
        foreach (PWHelperService::resources() as $res) {
            $account->$res += $bankRecord->$res;
        }

        $account->save();
    }

    /**
     * @return mixed
     */
    public static function getRelatedTransactions(Account $account, int $perPage = 50)
    {
        return Transaction::query()
            ->where(function ($query) use ($account) {
                $query->where('to_account_id', $account->id)
                    ->orWhere('from_account_id', $account->id);
            })
            ->with(['nation', 'fromAccount', 'toAccount', 'payrollGrade'])
            ->orderBy('created_at', 'DESC')
            ->paginate($perPage);
    }

    /**
     * @return mixed
     */
    public static function getRelatedManualTransactions(Account $account, int $perPage = 50)
    {
        return ManualTransaction::where('account_id', $account->id)
            ->with('admin')
            ->orderBy('created_at', 'DESC')
            ->paginate($perPage);
    }

    public static function setFrozen(Account $account, bool $shouldFreeze): bool
    {
        if ($account->frozen === $shouldFreeze) {
            return false;
        }

        $account->frozen = $shouldFreeze;
        $account->save();

        return true;
    }

    public static function adjustAccountBalance(
        Account $account,
        array $adjustment,
        ?int $adminId,
        ?string $ipAddress,
        array $context = []
    ): ManualTransaction {
        return DB::transaction(function () use ($account, $adjustment, $adminId, $ipAddress, $context) {
            $lockedAccount = Account::query()
                ->lockForUpdate()
                ->findOrFail($account->id);

            $beforeBalances = [];

            foreach (PWHelperService::resources() as $resource) {
                $beforeBalances[$resource] = (float) $lockedAccount->{$resource};
            }

            // Apply changes to account balance
            foreach (PWHelperService::resources() as $resource) {
                if (isset($adjustment[$resource])) {
                    $lockedAccount->{$resource} += $adjustment[$resource];
                }
            }

            $lockedAccount->save();

            $afterBalances = [];

            foreach (PWHelperService::resources() as $resource) {
                $afterBalances[$resource] = (float) $lockedAccount->{$resource};
            }

            $meta = array_merge($context, [
                'before_balances' => $beforeBalances,
                'after_balances' => $afterBalances,
            ]);

            // Log the manual transaction
            return ManualTransaction::create([
                'account_id' => $lockedAccount->id,
                'admin_id' => $adminId,
                'money' => $adjustment['money'] ?? 0,
                'coal' => $adjustment['coal'] ?? 0,
                'oil' => $adjustment['oil'] ?? 0,
                'uranium' => $adjustment['uranium'] ?? 0,
                'lead' => $adjustment['lead'] ?? 0,
                'iron' => $adjustment['iron'] ?? 0,
                'bauxite' => $adjustment['bauxite'] ?? 0,
                'gasoline' => $adjustment['gasoline'] ?? 0,
                'munitions' => $adjustment['munitions'] ?? 0,
                'steel' => $adjustment['steel'] ?? 0,
                'aluminum' => $adjustment['aluminum'] ?? 0,
                'food' => $adjustment['food'] ?? 0,
                'note' => $adjustment['note'],
                'ip_address' => $ipAddress,
                'grant_application_id' => $context['grant_application_id'] ?? null,
                'city_grant_request_id' => $context['city_grant_request_id'] ?? null,
                'correlation_id' => $context['correlation_id'] ?? null,
                'meta' => $meta,
            ]);
        });
    }

    /**
     * If for some reason (DD) we need an account but they don't have one, we're gonna create one for them
     */
    public function createDefaultForNation(Nation $nation): Account
    {
        $account = new Account;

        $account->nation_id = $nation->id;
        $account->name = 'System Created Account';

        foreach (PWHelperService::resources() as $resource) {
            $account->$resource = 0;
        }

        $account->save();

        return $account;
    }

    /**
     * Get the total amount of a specific resource for a nation.
     *
     *
     * @throws \InvalidArgumentException
     */
    public static function getTotalResourceForNation(int $nationId, string $resource): int
    {
        if (! in_array($resource, PWHelperService::resources(false))) {
            throw new \InvalidArgumentException("Invalid resource: $resource");
        }

        return (int) Account::where('nation_id', $nationId)
            ->sum($resource);
    }
}
