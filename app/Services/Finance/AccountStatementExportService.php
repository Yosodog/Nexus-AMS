<?php

namespace App\Services\Finance;

use App\Jobs\GenerateAccountStatementExport;
use App\Models\Account;
use App\Models\AccountStatementExport;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ownership checks and the queued-export lifecycle for member account statements.
 * The statements page and the public API both go through this class.
 */
class AccountStatementExportService
{
    public function __construct(
        private readonly MemberAccountStatementService $statements,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, Account>
     */
    public function ownedAccounts(User $user): Collection
    {
        return Account::query()
            ->where('nation_id', (int) $user->nation_id)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Account>  $accounts
     */
    public function selectedAccount(Collection $accounts, mixed $accountId): Account
    {
        if ($accountId === null) {
            return $accounts->firstOrFail();
        }

        return $accounts->firstWhere('id', (int) $accountId) ?? abort(404);
    }

    public function ownedAccount(User $user, int $accountId): Account
    {
        return Account::query()
            ->where('nation_id', (int) $user->nation_id)
            ->findOrFail($accountId);
    }

    public function ownedExport(User $user, AccountStatementExport $export): AccountStatementExport
    {
        if ((int) $export->user_id !== (int) $user->getKey()) {
            abort(404);
        }

        $accountOwned = Account::query()
            ->withTrashed()
            ->whereKey($export->account_id)
            ->where('nation_id', (int) $user->nation_id)
            ->exists();

        if (! $accountOwned) {
            abort(404);
        }

        return $export->loadMissing('account');
    }

    /**
     * The member's latest exports for one account, with finished exports past their window marked expired.
     *
     * @return Collection<int, AccountStatementExport>
     */
    public function recentExports(User $user, Account $account, int $limit = 10): Collection
    {
        $exports = AccountStatementExport::query()
            ->ownedBy($user)
            ->where('account_id', $account->getKey())
            ->latest()
            ->limit($limit)
            ->get();

        $exports->each(fn (AccountStatementExport $export) => $this->markExpired($export));

        return $exports;
    }

    /**
     * Queue a statement export, or return the identical one that is still being prepared.
     *
     * @param  array{from: string, to: string, type: ?string, status: ?string}  $filters
     * @return array{0: AccountStatementExport, 1: bool} The export and whether this call created it.
     */
    public function requestQueuedExport(User $user, Account $account, array $filters, int $rowCount): array
    {
        [$export, $created] = $this->findOrCreateExport($user, $account, $filters);

        if ($created) {
            GenerateAccountStatementExport::dispatch($export->getKey());

            $this->auditLogger->record(
                category: 'finance',
                action: 'account_statement_export_requested',
                subject: $export,
                context: [
                    'account_id' => $account->getKey(),
                    'filters' => $filters,
                    'row_count' => $rowCount,
                ],
                message: 'Member requested a queued account statement export.',
            );
        }

        return [$export, $created];
    }

    public function markExpired(AccountStatementExport $export): void
    {
        if ($export->status === AccountStatementExport::STATUS_COMPLETED && $export->hasExpired()) {
            $export->forceFill(['status' => AccountStatementExport::STATUS_EXPIRED])->save();
        }
    }

    /**
     * Stream a finished export to its owner. Aborts with 404, 409 or 410 when it cannot be downloaded.
     */
    public function download(User $user, AccountStatementExport $statementExport): StreamedResponse
    {
        $export = $this->ownedExport($user, $statementExport);
        $this->markExpired($export);

        if ($export->hasExpired()) {
            abort(410, 'This export has expired. Create a new statement export.');
        }

        if (! $export->isAvailable()) {
            abort(409, 'This export is not ready to download.');
        }

        if (! Storage::disk('local')->exists((string) $export->path)) {
            $export->forceFill([
                'status' => AccountStatementExport::STATUS_FAILED,
                'path' => null,
                'failure_message' => 'The export file is no longer available. Create a new export.',
                'failed_at' => now(),
            ])->save();

            abort(410, 'This export file is no longer available. Create a new statement export.');
        }

        $this->auditLogger->record(
            category: 'finance',
            action: 'account_statement_export_downloaded',
            subject: $export,
            context: [
                'account_id' => $export->account_id,
                'row_count' => $export->row_count,
            ],
            message: 'Member downloaded a queued account statement export.',
        );

        return Storage::disk('local')->download(
            (string) $export->path,
            $this->filename($export->account, $export->filters),
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Type' => 'text/csv; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * @param  array{from: string, to: string, type: ?string, status: ?string}  $filters
     */
    public function filename(Account $account, array $filters): string
    {
        return "nexus-account-{$account->getKey()}-{$filters['from']}-to-{$filters['to']}.csv";
    }

    /**
     * @param  array{from: string, to: string, type: ?string, status: ?string}  $filters
     * @return array{0: AccountStatementExport, 1: bool}
     */
    private function findOrCreateExport(User $user, Account $account, array $filters): array
    {
        $fingerprint = $this->statements->fingerprint($filters);

        try {
            return DB::transaction(function () use ($user, $account, $filters, $fingerprint): array {
                $existing = AccountStatementExport::query()
                    ->ownedBy($user)
                    ->where('account_id', $account->getKey())
                    ->where('request_fingerprint', $fingerprint)
                    ->where('active_key', AccountStatementExport::ACTIVE_KEY_VALUE)
                    ->first();

                if ($existing !== null) {
                    return [$existing, false];
                }

                return [AccountStatementExport::query()->create([
                    'user_id' => $user->getKey(),
                    'account_id' => $account->getKey(),
                    'status' => AccountStatementExport::STATUS_PENDING,
                    'request_fingerprint' => $fingerprint,
                    'filters' => $filters,
                ]), true];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = AccountStatementExport::query()
                ->ownedBy($user)
                ->where('account_id', $account->getKey())
                ->where('request_fingerprint', $fingerprint)
                ->where('active_key', AccountStatementExport::ACTIVE_KEY_VALUE)
                ->firstOrFail();

            return [$existing, false];
        }
    }
}
