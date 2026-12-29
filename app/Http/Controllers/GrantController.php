<?php

namespace App\Http\Controllers;

use App\Enums\GrantRepaymentProgram;
use App\Http\Requests\ApplyGrantRequest;
use App\Models\Grants;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\GrantService;
use App\Services\MemberGrantService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Throwable;

class GrantController extends Controller
{
    public function __construct(
        private readonly MemberGrantService $memberGrantService,
        private readonly GrantStayPolicy $stayPolicy,
    ) {}

    public function history(): View
    {
        $nation = Auth::user()?->nation;

        abort_if($nation === null, 403);

        $applications = $this->memberGrantService->historyQuery($nation)->paginate(25);

        return view('grants.history', compact('applications'));
    }

    /**
     * @return Factory|View|Application|object
     */
    public function show(Grants $grant)
    {
        if (! $grant->is_enabled) {
            abort(404);
        }

        $nation = Auth::user()->nation;
        $accounts = $nation->accounts ?? [];

        $alreadyApplied = $this->memberGrantService->hasApprovedApplication($grant, $nation);
        $eligibilityReport = $this->memberGrantService->eligibilityReport($grant, $nation);

        $repaymentDays = $this->stayPolicy->noticeDays(GrantRepaymentProgram::Grant);

        return view('grants.show_grant', compact('grant', 'accounts', 'alreadyApplied', 'eligibilityReport', 'repaymentDays'));
    }

    /**
     * @return RedirectResponse
     */
    public function apply(ApplyGrantRequest $request, Grants $grant)
    {
        if (! $grant->is_enabled) {
            return back()->with([
                'alert-message' => MemberGrantService::GRANT_DISABLED_MESSAGE,
                'alert-type' => 'error',
            ]);
        }

        $user = Auth::user();
        $nation = $user->nation;

        // Ensure the account belongs to the user's nation
        $accountId = (int) $request->validated('account_id');

        if (! $this->memberGrantService->ownsAccount($nation, $accountId)) {
            return back()->with([
                'alert-message' => MemberGrantService::ACCOUNT_NOT_OWNED_MESSAGE,
                'alert-type' => 'error',
            ]);
        }

        try {
            GrantService::applyToGrant($grant, $nation, $accountId);
        } catch (Throwable $e) {
            return back()->with([
                'alert-message' => $e->getMessage(),
                'alert-type' => 'error',
            ]);
        }

        return back()->with([
            'alert-message' => 'Your grant application has been submitted!',
            'alert-type' => 'success',
        ]);
    }
}
