<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\Payroll\StorePayrollGradeRequest;
use App\Http\Requests\Admin\Payroll\StorePayrollMemberRequest;
use App\Http\Requests\Admin\Payroll\UpdatePayrollGradeRequest;
use App\Http\Requests\Admin\Payroll\UpdatePayrollMemberRequest;
use App\Http\Resources\API\V1\Staff\Finance\PayrollGradeResource;
use App\Http\Resources\API\V1\Staff\Finance\PayrollMemberResource;
use App\Models\PayrollGrade;
use App\Models\PayrollMember;
use App\Services\PayrollService;
use Illuminate\Http\JsonResponse;

class PayrollController extends ApiController
{
    public function __construct(private readonly PayrollService $payrollService) {}

    /**
     * Payroll grades, the nations on payroll and what payroll costs per day and per week.
     */
    public function index(): JsonResponse
    {
        $overview = $this->payrollService->overview();

        return $this->ok([
            'weekly_total' => (float) $overview['weeklyTotal'],
            'daily_total' => (float) $overview['dailyTotal'],
            'grades' => $overview['grades']
                ->map(fn (PayrollGrade $grade): array => $this->grade($grade))
                ->values()
                ->all(),
            'members' => $overview['members']
                ->map(fn (PayrollMember $member): array => (new PayrollMemberResource($member))->resolve())
                ->values()
                ->all(),
        ]);
    }

    public function storeGrade(StorePayrollGradeRequest $request): JsonResponse
    {
        return $this->created($this->grade(
            $this->payrollService->createGrade($request->validated(), $request->user())->refresh()
        ));
    }

    public function updateGrade(UpdatePayrollGradeRequest $request, PayrollGrade $payrollGrade): JsonResponse
    {
        return $this->ok($this->grade(
            $this->payrollService->updateGrade($payrollGrade, $request->validated())->refresh()
        ));
    }

    public function destroyGrade(PayrollGrade $payrollGrade): JsonResponse
    {
        $this->payrollService->deleteGrade($payrollGrade);

        return $this->ok(['deleted' => true, 'id' => $payrollGrade->id]);
    }

    public function storeMember(StorePayrollMemberRequest $request): JsonResponse
    {
        $data = $request->validated();

        return $this->created($this->member(
            $this->payrollService->addMember($data['nation_id'], $data['payroll_grade_id'], $request->user())
        ));
    }

    public function updateMember(UpdatePayrollMemberRequest $request, PayrollMember $payrollMember): JsonResponse
    {
        $data = $request->validated();

        return $this->ok($this->member($this->payrollService->updateMember(
            $payrollMember,
            $data['payroll_grade_id'],
            $request->boolean('is_active'),
        )));
    }

    /**
     * Take a nation off payroll. The row is kept and marked inactive, as on the admin page.
     */
    public function destroyMember(PayrollMember $payrollMember): JsonResponse
    {
        $this->payrollService->removeMember($payrollMember);

        return $this->ok($this->member($payrollMember));
    }

    /**
     * @return array<string, mixed>
     */
    private function grade(PayrollGrade $grade): array
    {
        return (new PayrollGradeResource($grade))
            ->withDailyAmount($this->payrollService->calculateDailyAmount((string) $grade->weekly_amount))
            ->resolve();
    }

    /**
     * @return array<string, mixed>
     */
    private function member(PayrollMember $member): array
    {
        return (new PayrollMemberResource($member->refresh()->load(['grade', 'nation', 'nation.alliance'])))->resolve();
    }
}
