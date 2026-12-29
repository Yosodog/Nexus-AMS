<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Payroll\StorePayrollGradeRequest;
use App\Http\Requests\Admin\Payroll\StorePayrollMemberRequest;
use App\Http\Requests\Admin\Payroll\UpdatePayrollGradeRequest;
use App\Http\Requests\Admin\Payroll\UpdatePayrollMemberRequest;
use App\Models\PayrollGrade;
use App\Models\PayrollMember;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payrollService) {}

    public function index(): View
    {
        Gate::authorize('view_payroll');

        return view('admin.payroll.index', $this->payrollService->overview());
    }

    public function storeGrade(StorePayrollGradeRequest $request): RedirectResponse
    {
        $this->payrollService->createGrade($request->validated(), $request->user());

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll grade created.',
            'alert-type' => 'success',
        ]);
    }

    public function updateGrade(UpdatePayrollGradeRequest $request, PayrollGrade $payrollGrade): RedirectResponse
    {
        $this->payrollService->updateGrade($payrollGrade, $request->validated());

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll grade updated.',
            'alert-type' => 'success',
        ]);
    }

    public function destroyGrade(PayrollGrade $payrollGrade): RedirectResponse
    {
        Gate::authorize('edit_payroll');

        $this->payrollService->deleteGrade($payrollGrade);

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll grade removed.',
            'alert-type' => 'success',
        ]);
    }

    public function storeMember(StorePayrollMemberRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $this->payrollService->addMember($data['nation_id'], $data['payroll_grade_id'], $request->user());

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll member saved.',
            'alert-type' => 'success',
        ]);
    }

    public function updateMember(UpdatePayrollMemberRequest $request, PayrollMember $payrollMember): RedirectResponse
    {
        $data = $request->validated();

        $this->payrollService->updateMember(
            $payrollMember,
            $data['payroll_grade_id'],
            $request->boolean('is_active')
        );

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll member updated.',
            'alert-type' => 'success',
        ]);
    }

    public function destroyMember(PayrollMember $payrollMember): RedirectResponse
    {
        Gate::authorize('edit_payroll');

        $this->payrollService->removeMember($payrollMember);

        return redirect()->route('admin.payroll.index')->with([
            'alert-message' => 'Payroll member removed.',
            'alert-type' => 'success',
        ]);
    }
}
