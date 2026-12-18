<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountStatementRequest;
use App\Http\Requests\StoreAccountStatementExportRequest;
use App\Models\AccountStatementExport;
use App\Services\AuditLogger;
use App\Services\Finance\AccountStatementExportService;
use App\Services\Finance\MemberAccountStatementService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountStatementController extends Controller
{
    public function __construct(
        private readonly MemberAccountStatementService $statements,
        private readonly AccountStatementExportService $exports,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(AccountStatementRequest $request): View|RedirectResponse
    {
        $accounts = $this->exports->ownedAccounts($request->user());

        if ($accounts->isEmpty()) {
            return redirect()->route('accounts.create');
        }

        $account = $this->exports->selectedAccount($accounts, $request->validated('account_id'));
        $filters = $this->statements->normalizeFilters($request->validated());
        $exports = $this->exports->recentExports($request->user(), $account);

        return view('accounts.statement', [
            'account' => $account,
            'accounts' => $accounts,
            'filters' => $filters,
            'rows' => $this->statements->paginate($account, $filters),
            'exports' => $exports,
            'resourceColumns' => MemberAccountStatementService::resourceColumns(),
            'typeOptions' => MemberAccountStatementService::typeOptions(),
            'statusOptions' => MemberAccountStatementService::statusOptions(),
        ]);
    }

    public function print(AccountStatementRequest $request): View|RedirectResponse
    {
        $accounts = $this->exports->ownedAccounts($request->user());

        if ($accounts->isEmpty()) {
            return redirect()->route('accounts.create');
        }

        $account = $this->exports->selectedAccount($accounts, $request->validated('account_id'));
        $filters = $this->statements->normalizeFilters($request->validated());
        $limit = max(1, (int) config('finance.account_statements.print_row_limit', 2000));
        $rows = $this->statements->collect($account, $filters, $limit + 1);
        $truncated = $rows->count() > $limit;

        return view('accounts.statement-print', [
            'account' => $account,
            'filters' => $filters,
            'rows' => $rows->take($limit),
            'truncated' => $truncated,
            'resourceColumns' => MemberAccountStatementService::resourceColumns(),
        ]);
    }

    public function store(StoreAccountStatementExportRequest $request): StreamedResponse|RedirectResponse
    {
        $account = $this->exports->ownedAccount($request->user(), $request->integer('account_id'));
        $filters = $this->statements->normalizeFilters($request->validated());
        $rowCount = $this->statements->count($account, $filters);
        $syncLimit = max(0, (int) config('finance.account_statements.sync_row_limit', 1000));

        if ($rowCount <= $syncLimit) {
            $this->auditLogger->record(
                category: 'finance',
                action: 'account_statement_downloaded',
                subject: $account,
                context: [
                    'account_id' => $account->getKey(),
                    'filters' => $filters,
                    'row_count' => $rowCount,
                    'delivery' => 'synchronous',
                ],
                message: 'Member downloaded an account statement.',
            );

            return response()->streamDownload(function () use ($account, $filters): void {
                $handle = fopen('php://output', 'wb');

                if ($handle === false) {
                    return;
                }

                try {
                    $this->statements->writeCsv($handle, $account, $filters);
                } finally {
                    fclose($handle);
                }
            }, $this->exports->filename($account, $filters), [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Type' => 'text/csv; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        [$export, $created] = $this->exports->requestQueuedExport($request->user(), $account, $filters, $rowCount);

        return redirect()
            ->route('accounts.statements.exports.show', $export)
            ->with(
                'alert-message',
                $created
                    ? 'Your export is being prepared. This page shows its current status.'
                    : 'An identical export is already being prepared.'
            )
            ->with('alert-type', 'info');
    }

    public function show(Request $request, AccountStatementExport $statementExport): View
    {
        $export = $this->exports->ownedExport($request->user(), $statementExport);
        $this->exports->markExpired($export);

        return view('accounts.statement-export', [
            'export' => $export,
            'account' => $export->account,
        ]);
    }

    public function download(Request $request, AccountStatementExport $statementExport): StreamedResponse
    {
        return $this->exports->download($request->user(), $statementExport);
    }
}
