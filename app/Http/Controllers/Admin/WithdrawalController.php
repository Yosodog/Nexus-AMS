<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReconcileWithdrawalRequest;
use App\Models\Transaction;
use App\Models\WithdrawLimit;
use App\Services\AuditLogger;
use App\Services\Finance\StaffWithdrawalService;
use App\Services\PWHelperService;
use App\Services\SettingService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WithdrawalController extends Controller
{
    public function __construct(
        private AuditLogger $auditLogger,
        private StaffWithdrawalService $withdrawals,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function index(): RedirectResponse
    {
        Gate::authorize('manage-accounts');

        return redirect()->route('admin.accounts.dashboard');
    }

    /**
     * @throws AuthorizationException
     */
    public function updateLimits(Request $request): RedirectResponse
    {
        Gate::authorize('manage-accounts');

        $resources = PWHelperService::resources();
        $previousLimits = WithdrawLimit::query()->pluck('daily_limit', 'resource')->toArray();
        $previousMaxDaily = SettingService::getWithdrawMaxDailyCount();
        $rules = [
            'limits' => ['required', 'array'],
            'max_daily_withdrawals' => ['required', 'integer', 'min:0'],
        ];

        foreach ($resources as $resource) {
            $rules["limits.$resource"] = ['nullable', 'numeric', 'min:0'];
        }

        $validated = $request->validate($rules);

        foreach ($resources as $resource) {
            $value = $validated['limits'][$resource] ?? 0;

            WithdrawLimit::updateOrCreate(
                ['resource' => $resource],
                ['daily_limit' => $value ?? 0]
            );
        }

        SettingService::setWithdrawMaxDailyCount($validated['max_daily_withdrawals']);

        $changes = [];
        foreach ($resources as $resource) {
            $before = $previousLimits[$resource] ?? 0;
            $after = $validated['limits'][$resource] ?? 0;

            if ((float) $before !== (float) $after) {
                $changes["limits.{$resource}"] = [
                    'from' => $before,
                    'to' => $after,
                ];
            }
        }

        if ($previousMaxDaily !== (int) $validated['max_daily_withdrawals']) {
            $changes['max_daily_withdrawals'] = [
                'from' => $previousMaxDaily,
                'to' => (int) $validated['max_daily_withdrawals'],
            ];
        }

        $this->auditLogger->success(
            category: 'finance',
            action: 'withdrawal_limits_updated',
            context: [
                'changes' => $changes,
                'data' => [
                    'limits' => $validated['limits'],
                    'max_daily_withdrawals' => (int) $validated['max_daily_withdrawals'],
                ],
            ],
            message: 'Withdrawal limits updated.'
        );

        return redirect()->route('admin.accounts.dashboard')->with([
            'alert-message' => 'Withdrawal limits updated successfully.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function approve(Transaction $transaction): RedirectResponse
    {
        Gate::authorize('manage-accounts');

        return redirect()->route('admin.accounts.dashboard')->with(
            $this->withdrawals->approve($transaction, auth()->id())->toAlert()
        );
    }

    /**
     * @throws AuthorizationException
     * @throws Exception
     */
    public function deny(Request $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('manage-accounts');

        $refusal = $this->withdrawals->guardDenial($transaction);

        if ($refusal) {
            return redirect()->route('admin.accounts.dashboard')->with($refusal->toAlert());
        }

        $validated = $request->validate(StaffWithdrawalService::denialRules());

        return redirect()->route('admin.accounts.dashboard')->with(
            $this->withdrawals->deny($transaction, $validated['reason'], auth()->id())->toAlert()
        );
    }

    /**
     * @throws AuthorizationException
     */
    public function reconcile(ReconcileWithdrawalRequest $request, Transaction $transaction): RedirectResponse
    {
        Gate::authorize('manage-accounts');
        Gate::authorize('view-diagnostic-info');

        return redirect()->route('admin.accounts.dashboard')->with(
            $this->withdrawals->reconcile($transaction, $request->validated(), auth()->id(), $request->ip())->toAlert()
        );
    }
}
