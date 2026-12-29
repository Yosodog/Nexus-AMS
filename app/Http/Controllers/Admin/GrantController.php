<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GrantRepaymentProgram;
use App\Http\Requests\Admin\ApproveGrantApplicationRequest;
use App\Http\Requests\Admin\DenyGrantApplicationRequest;
use App\Http\Requests\Admin\StoreGrantRequest;
use App\Http\Requests\Admin\UpdateGrantRequest;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Services\GrantProgramService;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\GrantRequirementService;
use App\Services\GrantService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class GrantController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly GrantRequirementService $grantRequirementService,
        private readonly GrantStayPolicy $stayPolicy,
        private readonly GrantProgramService $grantPrograms,
    ) {}

    /**
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function grants()
    {
        $this->authorize('view-grants');

        $grants = Grants::orderBy('created_at', 'desc')->get()
            ->each(fn (Grants $grant): Grants => $this->grantPrograms->inspectForStaff($grant));
        $pendingRequests = GrantApplication::with('grant', 'nation', 'account')
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        $canManageGrants = auth()->user()?->can('manage-grants') ?? false;
        $historyColumns = $this->grantPrograms->staffApplicationColumns($canManageGrants);

        $recentApplications = GrantApplication::query()
            ->with([
                'nation:id,leader_name,nation_name',
                'account:id,name',
                'reviewer:id,name',
            ])
            ->latest('created_at')
            ->paginate(50, $historyColumns, 'history_page');

        $totalApproved = GrantApplication::where('status', 'approved')->count();
        $totalDenied = GrantApplication::where('status', 'denied')->count();
        $pendingCount = $pendingRequests->count();
        $totalFundsDistributed = GrantApplication::where('status', 'approved')->sum('money');
        $grantApprovalsEnabled = SettingService::isGrantApprovalsEnabled();

        return view(
            'admin.grants.grants',
            compact(
                'grants',
                'pendingRequests',
                'recentApplications',
                'totalApproved',
                'totalDenied',
                'pendingCount',
                'totalFundsDistributed',
                'grantApprovalsEnabled'
            )
        )->with([
            'grantRequirementBuilderConfig' => $this->grantRequirementService->getBuilderConfig(),
            'repaymentRequired' => $this->stayPolicy->isRequired(GrantRepaymentProgram::Grant),
            'repaymentDays' => $this->stayPolicy->days(GrantRepaymentProgram::Grant),
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function createGrant(StoreGrantRequest $request)
    {
        $this->grantPrograms->create($request->validated());

        return redirect()->route('admin.grants')
            ->with('alert-message', 'Grant created successfully.')
            ->with('alert-type', 'success');
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function updateGrant(Grants $grant, UpdateGrantRequest $request)
    {
        $this->grantPrograms->update($grant, $request->validated());

        return redirect()->route('admin.grants')
            ->with('alert-message', 'Grant updated successfully.')
            ->with('alert-type', 'success');
    }

    /**
     * @throws AuthorizationException
     */
    public function approveApplication(
        ApproveGrantApplicationRequest $request,
        GrantApplication $application,
    ): RedirectResponse {
        if ($application->status !== 'pending') {
            return redirect()->back()->with([
                'alert-message' => 'Grant application is not pending.',
                'alert-type' => 'error',
            ]);
        }

        try {
            GrantService::approveGrant($application, $request->decision());
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            return redirect()->back()->with([
                'alert-message' => $details ?: 'Unable to approve this grant application.',
                'alert-type' => 'error',
            ]);
        }

        return redirect()->back()
            ->with('alert-message', 'Grant approved and funds distributed.')
            ->with('alert-type', 'success');
    }

    /**
     * @throws AuthorizationException
     */
    public function denyApplication(
        DenyGrantApplicationRequest $request,
        GrantApplication $application,
    ): RedirectResponse {
        if ($application->status !== 'pending') {
            return redirect()->back()->with([
                'alert-message' => 'Grant application is not pending.',
                'alert-type' => 'error',
            ]);
        }

        try {
            GrantService::denyGrant($application, $request->decision());
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            return redirect()->back()->with([
                'alert-message' => $details ?: 'Unable to deny this grant application.',
                'alert-type' => 'error',
            ]);
        }

        return redirect()->back()
            ->with('alert-message', 'Grant application denied.')
            ->with('alert-type', 'success');
    }
}
