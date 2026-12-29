<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeleteDirectDepositBracketsRequest;
use App\Http\Requests\Admin\StoreDirectDepositBracketRequest;
use App\Http\Requests\Admin\UpdateDirectDepositBracketsRequest;
use App\Models\Account;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositLog;
use App\Models\DirectDepositTaxBracket;
use App\Models\MMRAssistantPurchase;
use App\Models\Transaction;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\DirectDepositBracketService;
use App\Services\Finance\StaffAccountService;
use App\Services\Finance\StaffWithdrawalService;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use App\Services\SettingService;
use App\Services\WithdrawalLimitService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request as RequestFacade;

class AccountController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private AuditLogger $auditLogger,
        private StaffAccountService $accounts,
        private StaffWithdrawalService $withdrawals,
    ) {}

    /**
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function dashboard(Request $request)
    {
        if (! $request->user()->can('view-accounts')) {
            $this->authorize('manage-accounts');
        }

        $canViewAllianceLiquidity = $this->accounts->canViewAllianceLiquidity($request->user());
        $canViewDirectDeposit = $request->user()->can('view-dd');
        $canViewMmr = $request->user()->can('view-mmr');

        $accounts = $this->accounts->allianceAccountsQuery()->get();

        $brackets = collect();
        $enrollments = collect();
        $ddTaxId = null;
        $fallbackTaxId = null;

        if ($canViewDirectDeposit) {
            $brackets = DirectDepositTaxBracket::orderBy('city_number')->get();
            $enrollments = DirectDepositEnrollment::with(['account.user', 'offshore'])->get();
            $ddTaxId = SettingService::getDirectDepositId();
            $fallbackTaxId = SettingService::getDirectDepositFallbackId();
        }

        $recentTransactionsSample = Transaction::query()
            ->latest('created_at')
            ->take(50)
            ->get(['created_at']);
        $averageTransactionsPerDay = $recentTransactionsSample
            ->groupBy(fn (Transaction $transaction) => $transaction->created_at->format('Y-m-d'))
            ->map->count()
            ->avg() ?? 0;
        $recentTransactions = Transaction::with(['fromAccount', 'toAccount', 'nation'])
            ->latest('created_at')
            ->paginate(15, ['*'], 'tx_page')
            ->withQueryString()
            ->fragment('recent-transactions');
        $directDepositLogs = $canViewDirectDeposit
            ? DirectDepositLog::with(['account.user'])
                ->latest('created_at')
                ->paginate(10, ['*'], 'dd_page')
                ->withQueryString()
                ->fragment('direct-deposit-logs')
            : null;
        $mmrPurchases = $canViewMmr
            ? MMRAssistantPurchase::with('account.nation')
                ->latest('created_at')
                ->paginate(10, ['*'], 'mmr_page')
                ->withQueryString()
                ->fragment('mmr-assistant')
            : null;
        $pendingWithdrawals = $this->withdrawals->pendingApprovalQuery()->get();
        $withdrawalReconciliations = $this->withdrawals->reconciliationQuery()->get();
        $withdrawalLimits = WithdrawalLimitService::limits();
        $maxDailyWithdrawals = SettingService::getWithdrawMaxDailyCount();

        $mainBankSnapshot = null;
        $offshoreSnapshots = collect();

        if ($canViewAllianceLiquidity) {
            $mainBankSnapshot = app(MainBankService::class)->getCachedSnapshot();
            $offshoreService = app(OffshoreService::class);
            $offshoreSnapshots = $offshoreService->all()
                ->mapWithKeys(fn ($offshore) => [
                    $offshore->id => $offshoreService->getCachedSnapshot($offshore),
                ]);
        }

        return view('admin.accounts.dashboard', [
            'accounts' => $accounts,
            'brackets' => $brackets,
            'enrollments' => $enrollments,
            'ddTaxId' => $ddTaxId,
            'fallbackTaxId' => $fallbackTaxId,
            'averageTransactionsPerDay' => $averageTransactionsPerDay,
            'recentTransactions' => $recentTransactions,
            'directDepositLogs' => $directDepositLogs,
            'mmrPurchases' => $mmrPurchases,
            'pendingWithdrawals' => $pendingWithdrawals,
            'withdrawalReconciliations' => $withdrawalReconciliations,
            'withdrawalLimits' => $withdrawalLimits,
            'maxDailyWithdrawals' => $maxDailyWithdrawals,
            'canViewAllianceLiquidity' => $canViewAllianceLiquidity,
            'canViewDirectDeposit' => $canViewDirectDeposit,
            'canViewMmr' => $canViewMmr,
            'mainBankSnapshot' => $mainBankSnapshot,
            'offshoreSnapshots' => $offshoreSnapshots,
        ]);
    }

    /**
     * @return Closure|Container|mixed|object|null
     *
     * @throws AuthorizationException
     */
    public function view(Account $accounts)
    {
        $this->authorize('view-accounts');

        $accounts->load('nation')
            ->load('user');

        $transactions = AccountService::getRelatedTransactions($accounts, 500);
        $manualTransactions = AccountService::getRelatedManualTransactions($accounts, 500);
        $stuckTransactions = $this->accounts->stuckWithdrawalsQuery($accounts)->get();
        $directDepositLogs = DirectDepositLog::query()
            ->where('account_id', $accounts->id)
            ->latest('created_at')
            ->paginate(10, ['*'], 'dd_page')
            ->withQueryString()
            ->fragment('direct-deposit-logs');
        $mmrPurchases = MMRAssistantPurchase::where('account_id', $accounts->id)
            ->latest('created_at')
            ->paginate(10, ['*'], 'mmr_page')
            ->withQueryString()
            ->fragment('mmr-assistant');

        return view('admin.accounts.view', [
            'account' => $accounts,
            'transactions' => $transactions,
            'manualTransactions' => $manualTransactions,
            'stuckTransactions' => $stuckTransactions,
            'directDepositLogs' => $directDepositLogs,
            'mmrPurchases' => $mmrPurchases,
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function freeze(Account $account): RedirectResponse
    {
        $this->authorize('manage-accounts');

        $updated = $this->accounts->setFrozen($account, true);

        return back()->with([
            'alert-message' => $updated ? 'Account frozen successfully.' : 'Account is already frozen.',
            'alert-type' => $updated ? 'success' : 'info',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function unfreeze(Account $account): RedirectResponse
    {
        $this->authorize('manage-accounts');

        $updated = $this->accounts->setFrozen($account, false);

        return back()->with([
            'alert-message' => $updated ? 'Account unfrozen successfully.' : 'Account was not frozen.',
            'alert-type' => $updated ? 'success' : 'info',
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function refundTransaction(Transaction $transaction)
    {
        $this->authorize('manage-accounts');

        return back()->with(
            $this->withdrawals->refund($transaction, auth()->id(), RequestFacade::ip())->toAlert()
        );
    }

    /**
     * @throws AuthorizationException
     */
    public function unstuckAndRefundTransaction(Transaction $transaction)
    {
        $this->authorize('manage-accounts');

        return back()->with(
            $this->withdrawals->unstuckRefund($transaction, auth()->id(), RequestFacade::ip())->toAlert()
        );
    }

    /**
     * @param  Account  $accounts
     * @return mixed
     *
     * @throws AuthorizationException
     */
    public function adjustBalance(Request $request)
    {
        $this->authorize('manage-accounts');

        $request->validate(StaffAccountService::adjustmentRules());

        $account = AccountService::getAccountById($request->input('accountId'));

        $this->accounts->adjustBalance($account, $request->all(), Auth::id(), $request->ip());

        return redirect()
            ->back()
            ->with([
                'alert-message' => 'Account modified successfully.',
                'alert-type' => 'success',
            ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function saveDirectDepositSettings(Request $request)
    {
        $this->authorize('manage-dd');

        $validated = $request->validate([
            'direct_deposit_tax_id' => 'required|integer|min:1',
            'direct_deposit_fallback_tax_id' => 'required|integer|min:1',
        ]);

        $previous = [
            'direct_deposit_tax_id' => SettingService::getDirectDepositId(),
            'direct_deposit_fallback_tax_id' => SettingService::getDirectDepositFallbackId(),
        ];

        SettingService::setDirectDepositId($validated['direct_deposit_tax_id']);
        SettingService::setDirectDepositFallbackId($validated['direct_deposit_fallback_tax_id']);

        $this->auditLogger->success(
            category: 'settings',
            action: 'direct_deposit_settings_updated',
            context: [
                'changes' => [
                    'direct_deposit_tax_id' => [
                        'from' => $previous['direct_deposit_tax_id'],
                        'to' => (int) $validated['direct_deposit_tax_id'],
                    ],
                    'direct_deposit_fallback_tax_id' => [
                        'from' => $previous['direct_deposit_fallback_tax_id'],
                        'to' => (int) $validated['direct_deposit_fallback_tax_id'],
                    ],
                ],
            ],
            message: 'Direct deposit settings updated.'
        );

        return redirect()->route('admin.accounts.dashboard')->with([
            'alert-message' => 'Direct Deposit settings updated successfully.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function createDirectDepositBracket(StoreDirectDepositBracketRequest $request, DirectDepositBracketService $brackets)
    {
        $brackets->create($request->input('city_number'));

        return redirect()->route('admin.accounts.dashboard')->with([
            'alert-message' => 'Tax bracket created with default 10% rates.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function updateDirectDepositBrackets(UpdateDirectDepositBracketsRequest $request, DirectDepositBracketService $brackets)
    {
        $this->authorize('manage-dd');

        if ($brackets->updateRates($request->validated()) === []) {
            return redirect()->route('admin.accounts.dashboard')->with([
                'alert-message' => 'No rates provided to update.',
                'alert-type' => 'warning',
            ]);
        }

        return redirect()->route('admin.accounts.dashboard')->with([
            'alert-message' => 'Selected brackets updated successfully.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function deleteDirectDepositBrackets(DeleteDirectDepositBracketsRequest $request, DirectDepositBracketService $brackets)
    {
        $deleted = $brackets->delete($request->input('selected'));

        return redirect()->route('admin.accounts.dashboard')->with([
            'alert-message' => "$deleted bracket(s) deleted successfully.",
            'alert-type' => 'success',
        ]);
    }
}
