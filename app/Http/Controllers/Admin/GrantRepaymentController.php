<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveGrantRepaymentsRequest;
use App\Http\Requests\Admin\UpdateGrantRepaymentPolicyRequest;
use App\Models\GrantRepayment;
use App\Services\AuditLogger;
use App\Services\GrantRepayments\FormerMemberDebtReport;
use App\Services\GrantRepayments\GrantRepaymentResolver;
use App\Services\GrantRepayments\GrantStayPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GrantRepaymentController extends Controller
{
    public function __construct(
        private readonly FormerMemberDebtReport $debtReport,
        private readonly GrantRepaymentResolver $resolver,
        private readonly GrantStayPolicy $stayPolicy,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Who still owes the alliance after leaving, and how earlier repayments were settled.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $programs = $this->debtReport->viewablePrograms($user);

        abort_unless($programs !== [] || $user->can('view-loans'), 403);

        return view('admin.grants.repayments', [
            'formerMemberDebts' => $this->debtReport->forStaff($user),
            'canViewHistory' => $programs !== [],
            'resolvedRepayments' => GrantRepayment::query()
                ->with(['nation:id,leader_name,nation_name,deleted_at', 'resolver:id,name'])
                ->whereIn('program', $programs)
                ->where('status', '!=', GrantRepaymentStatus::Outstanding->value)
                ->latest('resolved_at')
                ->latest('id')
                ->paginate(25),
        ]);
    }

    public function resolve(ResolveGrantRepaymentsRequest $request): RedirectResponse
    {
        $resolution = $request->resolution();

        try {
            $resolved = $this->resolver->resolve(
                $request->repaymentIds(),
                $resolution,
                $request->user(),
            );
        } catch (ValidationException $exception) {
            return back()->with([
                'alert-message' => collect($exception->errors())->flatten()->implode(' '),
                'alert-type' => 'error',
            ]);
        }

        $count = $resolved->count();

        return back()->with([
            'alert-message' => $count.' '.str('grant')->plural($count).' marked as '.strtolower($resolution->label()).'.',
            'alert-type' => 'success',
        ]);
    }

    public function updatePolicy(UpdateGrantRepaymentPolicyRequest $request, GrantRepaymentProgram $program): RedirectResponse
    {
        $before = ['required' => $this->stayPolicy->isRequired($program), 'days' => $this->stayPolicy->days($program)];
        $after = ['required' => $request->boolean('repayment_required'), 'days' => (int) $request->validated('repayment_days')];

        $covered = $this->stayPolicy->update(
            $program,
            $after['required'],
            $after['days'],
            $request->boolean('cover_existing'),
        );

        $this->auditLogger->success(
            category: 'settings',
            action: 'grant_repayment_policy_updated',
            context: [
                'changes' => [
                    "{$program->value}_repayment_enabled" => ['from' => $before['required'], 'to' => $after['required']],
                    "{$program->value}_repayment_days" => ['from' => $before['days'], 'to' => $after['days']],
                ],
                'data' => ['existing_grants_covered' => $covered],
            ],
            message: $program->label().' repayment rule updated.',
        );

        $message = $after['required']
            ? "{$program->label()} approved from now on must be paid back if the member leaves within {$after['days']} ".str('day')->plural($after['days']).'.'
            : "{$program->label()} no longer have to be paid back when a member leaves.";

        if ($covered > 0) {
            $message .= ' '.number_format($covered).' existing '.str('grant')->plural($covered).' now covered.';
        }

        return redirect()->route($program->adminRoute())->with([
            'alert-message' => $message,
            'alert-type' => 'success',
        ]);
    }
}
